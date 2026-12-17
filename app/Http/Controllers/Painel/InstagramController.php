<?php

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Jobs\Instagram\SyncInstagramStore;
use App\Models\InstagramInterest;
use App\Models\Store;
use App\Models\StoreOffer;
use App\Services\Instagram\InstagramGraphClient;
use App\Services\Instagram\InstagramReplyDrafter;
use App\Services\Instagram\LinkCodeService;
use App\Services\Instagram\OfferService;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Fila de quem comentou ou curtiu no Instagram. Nada aqui envia mensagem: o texto é só sugerido,
 * a pessoa copia e envia pelo próprio Instagram, depois marca como enviado.
 */
class InstagramController extends Controller
{
    public function index(Request $request, LinkCodeService $codes, InstagramGraphClient $graph): View
    {
        $stores = $this->stores($request);

        $interests = InstagramInterest::query()
            ->with(['store', 'offer', 'post', 'codes.store', 'lead'])
            ->whereIn('store_id', $stores->pluck('id'))
            ->whereNotIn('status', ['dismissed'])
            ->latest()
            ->limit(200)
            ->get();

        return view('painel.instagram', [
            'stores' => $stores,
            'interests' => $interests,
            'offers' => StoreOffer::query()->with('store')->whereIn('store_id', $stores->pluck('id'))->where('status', 'active')->get()->filter->isUsable()->values(),
            'canDecide' => $request->user()->canDecide(),
            'codes' => $codes,
            'syncStores' => $stores->filter(fn (Store $store) => $graph->enabled($store)),
        ]);
    }

    /**
     * Dispara a leitura da Graph API em segundo plano para as lojas com credenciais.
     * O sync só grava posts/comentários/curtidas/métricas; nada é enviado ou respondido.
     */
    public function sync(Request $request, InstagramGraphClient $graph): RedirectResponse
    {
        $ready = $this->stores($request)->filter(fn (Store $store) => $graph->enabled($store));

        if ($ready->isEmpty()) {
            return back()->with('error', 'Instagram Graph API não configurado para nenhuma loja. Preencha INSTAGRAM_CENTER_IG_USER_ID/ACCESS_TOKEN (e o da GENIUS) no .env.');
        }

        foreach ($ready as $store) {
            SyncInstagramStore::dispatch($store->id);
        }

        return back()->with('status', 'Sincronização do Instagram enfileirada para: '.$ready->pluck('code')->implode(', ').'. Em alguns instantes os interessados aparecem aqui.');
    }

    /** Salva a oferta escolhida e/ou a observação pública usada para personalizar a sugestão. */
    public function update(Request $request, InstagramInterest $interest): RedirectResponse
    {
        $this->authorizeInterest($request, $interest);

        $data = $request->validate([
            'store_offer_id' => ['nullable', 'integer', 'exists:store_offers,id'],
            'profile_note' => ['nullable', 'string', 'max:300'],
        ]);

        if (! empty($data['store_offer_id']) && StoreOffer::whereKey($data['store_offer_id'])->where('store_id', $interest->store_id)->doesntExist()) {
            return back()->withInput()->with('error', 'Essa oferta não é da loja desse interessado.');
        }

        $interest->update([
            'store_offer_id' => $data['store_offer_id'] ?? null,
            'profile_note' => filled($data['profile_note'] ?? null) ? trim((string) $data['profile_note']) : null,
        ]);

        return back()->with('status', 'Interessado atualizado.');
    }

    public function store(Request $request): RedirectResponse
    {
        $data = $request->validate([
            'store_id' => ['required', 'integer', 'in:'.$this->stores($request)->pluck('id')->implode(',')],
            'store_offer_id' => ['nullable', 'integer', 'exists:store_offers,id'],
            'username' => ['required', 'string', 'max:64'],
            'comment_text' => ['nullable', 'string', 'max:1000'],
            'post_url' => ['nullable', 'url', 'max:500'],
        ]);

        if (! empty($data['store_offer_id']) && StoreOffer::whereKey($data['store_offer_id'])->where('store_id', $data['store_id'])->doesntExist()) {
            return back()->withInput()->with('error', 'Essa oferta não é da loja escolhida.');
        }

        InstagramInterest::create([...$data, 'username' => ltrim(trim($data['username']), '@'), 'created_by' => $request->user()->id]);

        return back()->with('status', 'Interessado adicionado. Gere a sugestão de resposta.');
    }

    /** Gera (ou troca) a sugestão. Sem oferta ativa e confirmada, não gera. */
    public function suggest(Request $request, InstagramInterest $interest, InstagramReplyDrafter $drafter, OfferService $offers, LinkCodeService $codes): RedirectResponse
    {
        $this->authorizeInterest($request, $interest);

        if (in_array($interest->status, ['approved', 'sent_manual', 'contacted', 'dismissed'], true)) {
            return back()->with('error', 'Esse interessado já passou da fase de sugestão.');
        }

        $offer = $offers->usable($interest->offer);

        if ($offer === null) {
            return back()->with('error', 'Escolha uma oferta ativa e confirmada para esse interessado antes de gerar a sugestão.');
        }

        // "Trocar sugestão" alterna entre os três modelos por regra (rules0 -> rules1 -> rules2 -> rules0).
        $last = (string) $interest->suggested_by;
        $variant = str_starts_with($last, 'rules') ? (((int) substr($last, 5) + 1) % 3) : 0;
        $draft = $drafter->draft($interest, $offer, $variant);

        $code = $interest->codes()->whereNull('used_at')->where('expires_at', '>', now())->latest()->first() ?? $codes->generate($interest->store, $interest);
        $link = $codes->whatsappLink($code, $offer->title());

        $message = $draft['text'].($link !== null
            ? "\n\nChama a gente no WhatsApp da loja: {$link}"
            : "\n\nChama a gente no WhatsApp da loja e cita o código {$code->code}.");

        $interest->update(['suggested_message' => $message, 'suggested_by' => $draft['by'], 'status' => 'draft_ready']);

        return back()->with('status', $link === null
            ? 'Sugestão pronta, mas o número de WhatsApp da loja ainda não foi configurado (STORE_WHATSAPP_*): o link não foi montado.'
            : 'Sugestão pronta. Revise, aprove e copie.');
    }

    public function approve(Request $request, InstagramInterest $interest): RedirectResponse
    {
        $this->authorizeInterest($request, $interest, decide: true);

        if ($interest->status !== 'draft_ready' || $interest->suggested_message === null) {
            return back()->with('error', 'Só dá para aprovar uma sugestão pronta.');
        }

        $interest->update(['status' => 'approved', 'approved_by' => $request->user()->id, 'approved_at' => CarbonImmutable::now()]);

        return back()->with('status', 'Aprovada. Copie o texto e envie pelo Instagram da loja.');
    }

    public function sent(Request $request, InstagramInterest $interest): RedirectResponse
    {
        $this->authorizeInterest($request, $interest);

        if ($interest->status !== 'approved') {
            return back()->with('error', 'Só marca como enviada uma sugestão aprovada.');
        }

        $interest->update(['status' => 'sent_manual', 'sent_at' => CarbonImmutable::now()]);

        return back()->with('status', 'Marcada como enviada. Quando a pessoa chamar no WhatsApp com o código, ela aparece como lead.');
    }

    public function dismiss(Request $request, InstagramInterest $interest): RedirectResponse
    {
        $this->authorizeInterest($request, $interest);
        $interest->update(['status' => 'dismissed', 'dismissed_at' => CarbonImmutable::now()]);

        return back()->with('status', 'Descartado.');
    }

    private function stores(Request $request)
    {
        $user = $request->user();

        return Store::query()
            ->where('code', '!=', 'MIXCELL')
            ->when($user->isSeller(), fn ($q) => $q->where('id', $user->store_id))
            ->orderBy('name')
            ->get();
    }

    private function authorizeInterest(Request $request, InstagramInterest $interest, bool $decide = false): void
    {
        $user = $request->user();

        if (($user->isSeller() && $interest->store_id !== $user->store_id) || ($decide && ! $user->canDecide())) {
            abort(403, 'Você não pode fazer isso com esse interessado.');
        }
    }
}
