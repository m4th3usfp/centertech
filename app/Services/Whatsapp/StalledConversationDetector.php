<?php

namespace App\Services\Whatsapp;

use App\Models\Customer;
use App\Models\Lead;
use App\Models\WhatsappChat;
use App\Models\WhatsappMessage;
use App\Services\Leads\FollowupGate;
use App\Services\Leads\LeadInfoExtractor;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * Transforma conversas de WhatsApp paradas em leads a reabordar (App\Models\Lead +
 * LeadFollowup), sem enviar nem gravar nada além do próprio registro do lead: quem
 * aprova a reabordagem é sempre uma pessoa, pelo painel.
 */
class StalledConversationDetector
{
    // O cliente escreveu por último e ainda não foi respondido.
    public const REASON_CUSTOMER_UNANSWERED = 'customer_unanswered';

    // Nós (ou o bot) respondemos por último e o cliente não voltou a escrever.
    public const REASON_CUSTOMER_SILENT = 'customer_silent';

    private const MAX_MESSAGES_CONSIDERED = 10;

    public function __construct(private readonly FollowupGate $gate, private readonly LeadInfoExtractor $extractor) {}

    /** @return array{leads_created: int, followups_created: int, chats_skipped: int} */
    public function detect(?int $storeId = null): array
    {
        $config = config('whatsapp.followup');
        $now = CarbonImmutable::now();
        $idleBefore = $now->subHours($config['min_idle_hours']);
        $notOlderThan = $now->subDays($config['max_age_days']);

        $chats = WhatsappChat::query()
            ->where('kind', 'individual')
            ->where('ignored', false)
            ->whereNotNull('last_message_at')
            ->whereBetween('last_message_at', [$notOlderThan, $idleBefore])
            ->when($storeId !== null, fn ($q) => $q->whereHas('account', fn ($a) => $a->where('store_id', $storeId)))
            ->with('account')
            ->get();

        $recent = $this->recentMessagesByChat($chats);

        $leadsCreated = 0;
        $followupsCreated = 0;
        $skipped = 0;

        foreach ($chats as $chat) {
            $result = $this->processChat($chat, $config, $recent->get($chat->id, collect()));

            $leadsCreated += $result['lead_created'] ? 1 : 0;
            $followupsCreated += $result['followup_created'] ? 1 : 0;
            $skipped += $result['followup_created'] ? 0 : 1;
        }

        $leadsCreated += $this->detectByKeyword($storeId, $idleBefore, $config);

        return ['leads_created' => $leadsCreated, 'followups_created' => $followupsCreated, 'chats_skipped' => $skipped];
    }

    /**
     * Conversas ainda ativas (não "paradas") em que o cliente escreveu uma palavra de interesse
     * (config whatsapp.followup.lead_keywords, ex.: "quero"). Viram lead na hora, mas sem sugestão
     * de reabordagem: o cliente acabou de falar, quem decide o próximo passo é a equipe.
     *
     * @param  array<string, mixed>  $config
     */
    private function detectByKeyword(?int $storeId, CarbonImmutable $idleBefore, array $config): int
    {
        $keywords = array_values(array_filter((array) ($config['lead_keywords'] ?? [])));

        if ($keywords === []) {
            return 0;
        }

        $pattern = '/\b(?:'.implode('|', array_map(fn ($k) => preg_quote(mb_strtolower($k), '/'), $keywords)).')\b/iu';

        $chats = WhatsappChat::query()
            ->where('kind', 'individual')
            ->where('ignored', false)
            ->whereNotNull('last_message_at')
            ->where('last_message_at', '>', $idleBefore)
            ->when($storeId !== null, fn ($q) => $q->whereHas('account', fn ($a) => $a->where('store_id', $storeId)))
            ->whereHas('messages', function ($m) use ($keywords) {
                $m->where('direction', 'in')->where(function ($w) use ($keywords) {
                    foreach ($keywords as $keyword) {
                        $w->orWhereLike('body', '%'.$keyword.'%');
                    }
                });
            })
            ->with('account')
            ->get();

        if ($chats->isEmpty()) {
            return 0;
        }

        // As mensagens que batem no LIKE (sem regex) vêm todas numa consulta; o regex de
        // palavra inteira é conferido em memória, como antes.
        $matching = WhatsappMessage::query()
            ->whereIn('whatsapp_chat_id', $chats->pluck('id'))
            ->where('direction', 'in')
            ->where(function ($w) use ($keywords) {
                foreach ($keywords as $keyword) {
                    $w->orWhereLike('body', '%'.$keyword.'%');
                }
            })
            ->get(['whatsapp_chat_id', 'body'])
            ->groupBy('whatsapp_chat_id');

        $matched = $chats->filter(fn (WhatsappChat $chat) => $matching->get($chat->id, collect())
            ->contains(fn (WhatsappMessage $message) => preg_match($pattern, (string) $message->body) === 1))
            ->values();

        if ($matched->isEmpty()) {
            return 0;
        }

        $recent = $this->recentMessagesByChat($matched);
        $created = 0;

        foreach ($matched as $chat) {
            $customer = $this->findOrCreateCustomer($chat);

            if ($customer === null) {
                continue;
            }

            [$lead, $leadCreated] = $this->findOrCreateLead($chat, $customer);
            $messages = $recent->get($chat->id, collect());

            $lead->last_contact_at = $chat->last_message_at;
            $lead->whatsapp_chat_id = $chat->id;
            $this->fillExtractedInfo(
                $lead,
                $messages->where('direction', 'in')->values(),
                $messages->where('direction', 'out')->values(),
            );
            $lead->save();

            $created += $leadCreated ? 1 : 0;
        }

        return $created;
    }

    /**
     * Últimas mensagens (até MAX_MESSAGES_CONSIDERED de cada direção) de todos os chats numa
     * consulta só, em vez de duas consultas por chat no laço da detecção.
     *
     * @param  Collection<int, WhatsappChat>  $chats
     * @return Collection<int, Collection<int, WhatsappMessage>>
     */
    private function recentMessagesByChat(Collection $chats): Collection
    {
        $chatIds = $chats->pluck('id')->unique()->values();

        if ($chatIds->isEmpty()) {
            return collect();
        }

        $ranked = WhatsappMessage::query()
            ->select(['id', 'whatsapp_chat_id', 'direction', 'body', 'sent_at'])
            ->selectRaw('ROW_NUMBER() OVER (PARTITION BY whatsapp_chat_id, direction ORDER BY sent_at DESC, id DESC) as rn')
            ->whereIn('whatsapp_chat_id', $chatIds);

        return WhatsappMessage::query()
            ->fromSub($ranked, 'whatsapp_messages')
            ->where('rn', '<=', self::MAX_MESSAGES_CONSIDERED)
            ->orderBy('whatsapp_chat_id')
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->get()
            ->groupBy('whatsapp_chat_id');
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  Collection<int, WhatsappMessage>  $recent
     */
    private function processChat(WhatsappChat $chat, array $config, Collection $recent): array
    {
        $lastMessage = $recent->first();
        $lastCustomerMessage = $recent->firstWhere('direction', 'in');

        if (! $lastMessage instanceof WhatsappMessage || ! $lastCustomerMessage instanceof WhatsappMessage) {
            return ['lead_created' => false, 'followup_created' => false];
        }

        $reason = $lastMessage->direction === 'in'
            ? self::REASON_CUSTOMER_UNANSWERED
            : self::REASON_CUSTOMER_SILENT;

        $customer = $this->findOrCreateCustomer($chat);

        if ($customer === null) {
            return ['lead_created' => false, 'followup_created' => false];
        }

        [$lead, $leadCreated] = $this->findOrCreateLead($chat, $customer);

        $lead->last_contact_at = $chat->last_message_at;
        $lead->next_contact_at ??= CarbonImmutable::now();
        $lead->whatsapp_chat_id = $chat->id;
        $this->fillExtractedInfo(
            $lead,
            $recent->where('direction', 'in')->values(),
            $recent->where('direction', 'out')->values(),
        );
        $lead->save();

        $followupCreated = $this->maybeCreateFollowup($lead, $reason, $lastCustomerMessage->body, $config);

        return ['lead_created' => $leadCreated, 'followup_created' => $followupCreated];
    }

    /**
     * Preenche product_interest/quoted_amount por regra (App\Services\Leads\LeadInfoExtractor)
     * — só sobrescreve se achar um valor novo, pra não apagar um orçamento já dado só porque a
     * conversa seguiu falando de outra coisa depois.
     *
     * @param  Collection<int, WhatsappMessage>  $customerMessages  mais recentes primeiro
     * @param  Collection<int, WhatsappMessage>  $sellerMessages  mais recentes primeiro
     */
    private function fillExtractedInfo(Lead $lead, Collection $customerMessages, Collection $sellerMessages): void
    {
        $productInterest = $this->extractor->productInterest($customerMessages);
        if ($productInterest !== null) {
            $lead->product_interest = $productInterest;
        }

        $quotedAmount = $this->extractor->quotedAmount($sellerMessages);
        if ($quotedAmount !== null) {
            $lead->quoted_amount = $quotedAmount;
        }

        // Travado = alguém corrigiu na mão (painel.leads.category) — não deixa o próximo
        // ciclo do whatsapp:leads:detect reclassificar por cima da correção.
        if (! $lead->product_category_locked) {
            $productCategory = $this->extractor->productCategory($customerMessages);
            if ($productCategory !== null) {
                $lead->product_category = $productCategory;
            }
        }
    }

    private function findOrCreateCustomer(WhatsappChat $chat): ?Customer
    {
        $phone = PhoneNormalizer::normalize($chat->phone ?? $chat->chat_key);

        if ($phone === null || in_array($phone, config('whatsapp.followup.excluded_phones', []), true)) {
            return null;
        }

        $customer = Customer::withTrashed()->firstOrCreate(
            ['phone' => $phone],
            ['name' => $chat->display_name],
        );

        if ($customer->trashed()) {
            $customer->restore();
        }

        if ($customer->name === null && $chat->display_name !== null) {
            $customer->update(['name' => $chat->display_name]);
        }

        return $customer;
    }

    /** @return array{0: Lead, 1: bool} */
    private function findOrCreateLead(WhatsappChat $chat, Customer $customer): array
    {
        $storeId = $chat->account->store_id;

        $lead = Lead::query()
            ->where('customer_id', $customer->id)
            ->where('store_id', $storeId)
            ->where('status', 'open')
            ->first();

        if ($lead !== null) {
            return [$lead, false];
        }

        $lead = Lead::create([
            'customer_id' => $customer->id,
            'store_id' => $storeId,
            'whatsapp_chat_id' => $chat->id,
            'source' => 'whatsapp',
            'status' => 'open',
        ]);

        return [$lead, true];
    }

    /** @param  array<string, mixed>  $config */
    private function maybeCreateFollowup(Lead $lead, string $reason, string $lastCustomerMessageBody, array $config): bool
    {
        // O cliente só se despediu ("obrigado", "valeu"); a conversa terminou bem,
        // não precisa de reabordagem — mas o contato acima já atualizou o lead.
        if (ClosingPhraseMatcher::isClosing($lastCustomerMessageBody, $config['closing_phrases'])) {
            return false;
        }

        return $this->gate->createIfAllowed($lead, 'recover', $reason, $config['cooldown_days'], $config['max_attempts']);
    }
}
