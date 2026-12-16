<?php

namespace App\Services\Ai;

use App\Models\InstagramInterest;
use App\Models\Lead;
use App\Models\LeadFollowup;
use App\Models\StoreOffer;
use App\Models\User;

/**
 * Ferramentas do assistente do painel. Todas só LEEM dados, escopadas à loja de quem pergunta
 * (vendedor só vê a própria loja). A única escrita é propose_message, que cria um rascunho
 * de sugestão ("draft_ready") para uma pessoa aprovar: o assistente nunca envia nada.
 * Telefone e sobrenome nunca saem; e-mails e números longos são mascarados.
 */
class AssistantTools
{
    public const PENDING_STATUSES = ['candidate', 'draft_ready', 'approved'];

    public function __construct(private readonly FollowupPrompt $masker) {}

    /** @return list<array<string, mixed>> */
    public function definitions(): array
    {
        return [
            [
                'name' => 'search_leads',
                'description' => 'Procura leads (contatos de venda) por nome, produto ou situação. Devolve id, primeiro nome, loja, situação, produto, valor orçado e último contato. Sem telefone.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'query' => ['type' => 'string', 'description' => 'Trecho do nome ou do produto (opcional).'],
                        'status' => ['type' => 'string', 'enum' => ['open', 'won', 'lost'], 'description' => 'Situação do lead (opcional).'],
                        'limit' => ['type' => 'integer', 'description' => 'Quantos devolver, de 1 a 20 (padrão 10).'],
                    ],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'get_lead_conversation',
                'description' => 'Devolve as últimas mensagens da conversa de um lead (mais antigas primeiro), com dados pessoais mascarados.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'lead_id' => ['type' => 'integer'],
                        'limit' => ['type' => 'integer', 'description' => 'Quantas mensagens, de 1 a 30 (padrão 15).'],
                    ],
                    'required' => ['lead_id'],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'list_offers',
                'description' => 'Lista as ofertas ATIVAS e confirmadas (única fonte de preço). Nunca cite preço que não esteja aqui ou nas mensagens do vendedor.',
                'input_schema' => ['type' => 'object', 'properties' => new \stdClass, 'additionalProperties' => false],
            ],
            [
                'name' => 'list_instagram_interests',
                'description' => 'Lista quem comentou nos posts do Instagram das lojas e em que fase está cada um.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => ['status' => ['type' => 'string', 'enum' => ['new', 'draft_ready', 'approved', 'sent_manual', 'contacted']]],
                    'additionalProperties' => false,
                ],
            ],
            [
                'name' => 'propose_message',
                'description' => 'Propõe o rascunho de uma mensagem de WhatsApp para um lead. NÃO envia: o rascunho fica esperando a aprovação de uma pessoa no painel. Máximo 3 frases, sem inventar preço, prazo ou desconto.',
                'input_schema' => [
                    'type' => 'object',
                    'properties' => [
                        'lead_id' => ['type' => 'integer'],
                        'message' => ['type' => 'string', 'description' => 'Texto do rascunho.'],
                    ],
                    'required' => ['lead_id', 'message'],
                    'additionalProperties' => false,
                ],
            ],
        ];
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> com a chave "error" quando algo não pôde ser feito
     */
    public function run(string $name, array $input, User $user): array
    {
        return match ($name) {
            'search_leads' => $this->searchLeads($input, $user),
            'get_lead_conversation' => $this->conversation($input, $user),
            'list_offers' => $this->offers($user),
            'list_instagram_interests' => $this->interests($input, $user),
            'propose_message' => $this->propose($input, $user),
            default => ['error' => "Ferramenta desconhecida: {$name}"],
        };
    }

    private function scopedLeads(User $user)
    {
        return Lead::query()->when($user->isSeller(), fn ($q) => $q->where('store_id', $user->store_id));
    }

    private function searchLeads(array $input, User $user): array
    {
        $limit = max(1, min(20, (int) ($input['limit'] ?? 10)));
        $term = trim((string) ($input['query'] ?? ''));
        $status = in_array($input['status'] ?? null, ['open', 'won', 'lost'], true) ? $input['status'] : null;

        $leads = $this->scopedLeads($user)
            ->with(['customer', 'store'])
            ->when($status, fn ($q) => $q->where('status', $status))
            ->when($term !== '', fn ($q) => $q->where(fn ($w) => $w
                ->whereLike('product_interest', "%{$term}%")
                ->orWhereHas('customer', fn ($c) => $c->whereLike('name', "%{$term}%"))))
            ->orderByDesc('last_contact_at')
            ->limit($limit)
            ->get();

        return ['leads' => $leads->map(fn (Lead $l) => [
            'id' => $l->id,
            'first_name' => $this->masker->firstName((string) ($l->customer?->name ?? '')) ?: null,
            'store' => $l->store?->code,
            'status' => $l->status,
            'product' => $l->product_interest,
            'quoted_amount' => $l->quoted_amount !== null ? (float) $l->quoted_amount : null,
            'last_contact_at' => $l->last_contact_at?->format('Y-m-d H:i'),
        ])->all()];
    }

    private function conversation(array $input, User $user): array
    {
        $lead = $this->scopedLeads($user)->with('chat')->find((int) ($input['lead_id'] ?? 0));

        if ($lead === null || $lead->chat === null) {
            return ['error' => 'Lead não encontrado ou sem conversa.'];
        }

        $limit = max(1, min(30, (int) ($input['limit'] ?? 15)));

        $messages = $lead->chat->messages()->orderByDesc('sent_at')->orderByDesc('id')->limit($limit)->get()->reverse()->values();

        return ['messages' => $messages->map(fn ($m) => [
            'at' => $m->sent_at?->format('d/m H:i'),
            'who' => $m->direction === 'in' ? 'Cliente' : 'Loja',
            'text' => $this->masker->mask(trim((string) $m->body)) ?: '('.($m->type ?: 'mídia').', sem texto)',
        ])->all()];
    }

    private function offers(User $user): array
    {
        $offers = StoreOffer::query()->with('store')
            ->when($user->isSeller(), fn ($q) => $q->where('store_id', $user->store_id))
            ->where('status', 'active')->get()->filter->isUsable();

        return ['offers' => $offers->map(fn (StoreOffer $o) => [
            'id' => $o->id,
            'store' => $o->store->code,
            'product' => $o->title(),
            'price' => StoreOffer::money($o->price_cents),
            'compare_at' => $o->compare_at_cents ? StoreOffer::money($o->compare_at_cents) : null,
            'installments' => $o->installment_count && $o->installment_cents ? "{$o->installment_count}x de ".StoreOffer::money($o->installment_cents) : null,
            'stock' => $o->stock_status,
            'valid_until' => $o->ends_at?->format('d/m/Y H:i'),
        ])->values()->all()];
    }

    private function interests(array $input, User $user): array
    {
        $status = $input['status'] ?? null;

        $rows = InstagramInterest::query()->with(['store', 'offer'])
            ->when($user->isSeller(), fn ($q) => $q->where('store_id', $user->store_id))
            ->when(is_string($status), fn ($q) => $q->where('status', $status))
            ->where('status', '!=', 'dismissed')
            ->latest()->limit(30)->get();

        return ['interests' => $rows->map(fn (InstagramInterest $i) => [
            'id' => $i->id,
            'store' => $i->store->code,
            'username' => $i->username,
            'comment' => $this->masker->mask((string) $i->comment_text),
            'status' => $i->status,
            'offer' => $i->offer?->title(),
        ])->all()];
    }

    private function propose(array $input, User $user): array
    {
        $message = trim((string) ($input['message'] ?? ''));

        if ($message === '' || mb_strlen($message) > 600) {
            return ['error' => 'A mensagem precisa ter de 1 a 600 caracteres.'];
        }

        $lead = $this->scopedLeads($user)->find((int) ($input['lead_id'] ?? 0));

        if ($lead === null || $lead->status !== 'open') {
            return ['error' => 'Lead não encontrado ou já fechado.'];
        }

        if ($lead->followups()->whereIn('status', self::PENDING_STATUSES)->exists()) {
            return ['error' => 'Esse lead já tem uma sugestão pendente. Não vou sobrescrever.'];
        }

        LeadFollowup::create([
            'lead_id' => $lead->id,
            'type' => 'recover',
            'reason' => 'assistant',
            'status' => 'draft_ready',
            'suggested_message' => $message,
            'suggested_by' => 'ai',
        ]);

        return ['ok' => true, 'note' => 'Rascunho criado na aba Reconectar, aguardando aprovação de uma pessoa. Nada foi enviado.'];
    }
}
