<?php

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Models\Lead;
use App\Models\LeadFollowup;
use App\Models\Store;
use App\Services\Leads\LeadDecisionService;
use App\Services\Leads\LeadPriorityScorer;
use App\Services\Market\SupplierPartsService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class PainelController extends Controller
{
    /** Sugestão ainda esperando decisão: o lead fica em "Reconectar". Aprovada vai pra "Em andamento"; separada, pra "Separado". */
    private const PENDING_FOLLOWUP_STATUSES = ['candidate', 'draft_ready'];

    private const TABS = ['reconnect', 'won', 'lost', 'ongoing', 'separated'];

    /** Valor do filtro ?priority= => rótulo que LeadPriorityScorer::label() devolve. */
    private const PRIORITY_LABELS = ['alta' => 'Alta', 'media' => 'Média', 'baixa' => 'Baixa'];

    /** Valor do filtro ?category= => rótulo mostrado no select. */
    private const CATEGORY_LABELS = ['celular' => 'Celular', 'peca' => 'Peças'];

    public function index(Request $request, LeadPriorityScorer $scorer): View|JsonResponse
    {
        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->query('tab') : 'reconnect';
        $user = $request->user();

        $storeId = $user->isSeller() ? $user->store_id : $request->query('store');
        // Vem da URL — pode ser lixo (edição manual, link quebrado). Sem isso, "store=abc" quebra a query no banco.
        $storeId = is_numeric($storeId) ? (int) $storeId : null;
        $search = trim((string) $request->query('search'));
        $priority = (string) $request->query('priority', '');
        $category = (string) $request->query('category', '');

        if (! isset(self::PRIORITY_LABELS[$priority])) {
            $priority = '';
        }

        if (! isset(self::CATEGORY_LABELS[$category])) {
            $category = '';
        }

        $leads = $this->scopeTab(Lead::query(), $tab)
            ->with(['customer', 'store', 'chat', 'followups' => fn ($q) => $q->latest()])
            ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
            ->when($search !== '', fn ($q) => $this->scopeSearch($q, $search))
            ->when($category !== '', fn ($q) => $q->where('product_category', $category))
            ->orderByDesc('last_contact_at')
            ->orderByDesc('id')
            ->get();

        // Busca as mensagens recentes de todos os leads numa consulta só (senão a nota de cada
        // lead faz uma consulta própria — a aba Reconectar chegava a mais de mil consultas).
        $scorer->preload($leads);

        // Filtro de prioridade (Alta/Média/Baixa) é calculado por regra, não dá pra fazer
        // em SQL — filtra em cima da coleção já carregada.
        if ($priority !== '') {
            $leads = $leads->filter(fn (Lead $lead) => $lead->status === 'open'
                && $scorer->label($scorer->score($lead)) === self::PRIORITY_LABELS[$priority])->values();
        }

        // Em qualquer aba, quem tem mais sinal de interesse real (pergunta de fechamento,
        // orçamento já dado, engajamento) vem primeiro, não só o contato mais recente —
        // já carrega ordenado do maior pro menor, sem precisar de nenhuma ação extra.
        $leads = $leads->sortByDesc(fn (Lead $lead) => $scorer->score($lead))->values();

        $counts = collect(self::TABS)->mapWithKeys(fn ($t) => [
            $t => $this->scopeTab(Lead::query(), $t)
                ->when($storeId, fn ($q) => $q->where('store_id', $storeId))
                ->when($search !== '', fn ($q) => $this->scopeSearch($q, $search))
                ->when($category !== '', fn ($q) => $q->where('product_category', $category))
                ->count(),
        ]);

        $canDecide = $user->canDecide();

        // Busca ao vivo (JS em index.blade.php): só troca a área de resultados, sem navegar
        // a página — mesmo padrão já usado em respond() pras ações de linha.
        if ($request->wantsJson()) {
            return response()->json([
                'html' => view('painel.partials.leads-results', ['leads' => $leads, 'canDecide' => $canDecide])->render(),
            ]);
        }

        return view('painel.index', [
            'leads' => $leads,
            'tab' => $tab,
            'tabs' => self::TABS,
            'counts' => $counts,
            'stores' => $user->isSeller() ? collect() : Store::where('code', '!=', 'MIXCELL')->orderBy('name')->get(),
            'selectedStore' => $storeId,
            'search' => $search,
            'priority' => $priority,
            'category' => $category,
            'canDecide' => $canDecide,
        ]);
    }

    public function parts(SupplierPartsService $parts): View
    {
        return view('painel.parts', ['partsByCategory' => $parts->summaryByCategory()]);
    }

    public function partsSearch(Request $request, SupplierPartsService $parts): JsonResponse
    {
        $term = trim((string) $request->query('q'));

        return response()->json(['results' => $parts->search($term)->values()]);
    }

    /** @param  Builder<Lead>  $query */
    private function scopeTab($query, string $tab)
    {
        return match ($tab) {
            // Só o botão Aprovar leva pra "Em andamento"; só o Separar leva pra "Separado".
            'ongoing' => $query->where('status', 'open')
                ->whereHas('followups', fn ($q) => $q->where('status', 'approved')),
            'separated' => $query->where('status', 'open')
                ->whereDoesntHave('followups', fn ($q) => $q->whereIn('status', [...self::PENDING_FOLLOWUP_STATUSES, 'approved']))
                ->whereHas('followups', fn ($q) => $q->where('status', 'dismissed')),
            // O resto dos abertos: sugestão pendente ou ainda sem nenhuma decisão sua.
            'reconnect' => $query->reconnect(),
            'won', 'lost' => $query->where('status', $tab),
            default => $query,
        };
    }

    /** @param  Builder<Lead>  $query */
    private function scopeSearch($query, string $term)
    {
        // whereLike (case-insensitive): vira ILIKE no Postgres e LIKE (collation _ci) no MariaDB.
        return $query->where(fn (Builder $q) => $q
            ->whereHas('customer', fn ($c) => $c->whereLike('name', "%{$term}%")
                ->orWhereLike('phone', "%{$term}%"))
            ->orWhereLike('product_interest', "%{$term}%")
            // Também acha pelo que foi dito na conversa (ex.: "boleto"), de qualquer um dos lados.
            ->orWhereHas('chat.messages', fn ($m) => $m->whereLike('body', "%{$term}%")));
    }

    public function approveFollowup(Request $request, LeadFollowup $followup, LeadDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorizeLead($request, $followup->lead);

        $decisions->approveFollowup($followup, $request->user());

        $storeCode = $followup->lead->store->code;

        return $this->respond($request, $followup->lead, "Sugestão aprovada. O contato foi para a aba \"Em andamento\": lá ele aparece com os botões de sempre, mais \"Copiar link\" (cole na janela do Chrome da loja {$storeCode}) e \"Desfazer aprovação\" (se desfazer, ele volta para \"Reconectar\").");
    }

    public function dismissFollowup(Request $request, LeadFollowup $followup, LeadDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorizeLead($request, $followup->lead);

        $decisions->dismissFollowup($followup);

        return $this->respond($request, $followup->lead, 'Lead separado — foi pra aba "Separado".');
    }

    public function unapproveFollowup(Request $request, LeadFollowup $followup, LeadDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorizeLead($request, $followup->lead);

        $decisions->unapproveFollowup($followup);

        return $this->respond($request, $followup->lead, 'Aprovação desfeita. O contato voltou para a aba "Reconectar".');
    }

    public function markWon(Request $request, Lead $lead, LeadDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorizeLead($request, $lead);

        $decisions->closeLeadWon($lead);

        return $this->respond($request, $lead, 'Lead marcado como vendido.');
    }

    public function markLost(Request $request, Lead $lead, LeadDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorizeLead($request, $lead);

        $decisions->closeLeadLost($lead, $request->string('reason')->trim()->value() ?: null);

        return $this->respond($request, $lead, 'Lead marcado como perdido.');
    }

    public function destroy(Request $request, Lead $lead, LeadDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorizeLead($request, $lead);

        $leadId = $lead->id;
        $decisions->deletePermanently($lead);

        $message = 'Contato removido — marcado pra nunca mais virar lead.';

        if ($request->wantsJson()) {
            return response()->json(['deleted' => true, 'message' => $message, 'leadId' => $leadId]);
        }

        return back()->with('status', $message)->with('status_undo', [
            'label' => 'Desfazer',
            'url' => route('painel.leads.restore', $leadId),
        ]);
    }

    /**
     * Desfaz o botão "Deletar": o soft-delete do Lead e a flag "ignored" do chat não apagam
     * nada de verdade, então restaurar é só reverter os dois (App\Services\Leads\LeadDecisionService).
     */
    public function restore(Request $request, Lead $lead, LeadDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorizeLead($request, $lead);

        $decisions->restore($lead);

        return $this->respond($request, $lead, 'Contato restaurado.');
    }

    /**
     * Correção manual do filtro "Celular x Peças" (select na linha do lead), pra quando a
     * regra automática (LeadInfoExtractor::productCategory) classifica errado.
     */
    public function setCategory(Request $request, Lead $lead, LeadDecisionService $decisions): RedirectResponse|JsonResponse
    {
        $this->authorizeLead($request, $lead);

        $category = (string) $request->string('category')->trim()->value();
        $category = isset(self::CATEGORY_LABELS[$category]) ? $category : null;

        $decisions->setProductCategory($lead, $category);

        return $this->respond($request, $lead, 'Categoria do produto atualizada.');
    }

    private function respond(Request $request, Lead $lead, string $message): RedirectResponse|JsonResponse
    {
        if ($request->wantsJson()) {
            $fresh = $lead->fresh(['customer', 'store', 'chat', 'followups' => fn ($q) => $q->latest()]);

            return response()->json([
                'message' => $message,
                'tab' => $this->tabFor($fresh),
                'row' => view('painel.partials.lead-row', [
                    'lead' => $fresh,
                    'canDecide' => $request->user()->canDecide(),
                ])->render(),
            ]);
        }

        return back()->with('status', $message);
    }

    /** Aba em que o lead aparece agora (mesmo critério de scopeTab). */
    private function tabFor(Lead $lead): string
    {
        if ($lead->status !== 'open') {
            return $lead->status;
        }

        $statuses = $lead->followups->pluck('status');

        if ($statuses->contains('approved')) {
            return 'ongoing';
        }

        $pending = $statuses->intersect(self::PENDING_FOLLOWUP_STATUSES)->isNotEmpty();

        return ! $pending && $statuses->contains('dismissed') ? 'separated' : 'reconnect';
    }

    private function authorizeLead(Request $request, Lead $lead): void
    {
        $user = $request->user();

        if (! $user->canDecide()) {
            abort(Response::HTTP_FORBIDDEN, 'Você não tem permissão para decidir sobre leads.');
        }

        if ($user->isSeller() && $lead->store_id !== $user->store_id) {
            abort(Response::HTTP_FORBIDDEN, 'Esse lead não é da sua loja.');
        }
    }
}
