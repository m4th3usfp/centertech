<?php

namespace App\Services\Instagram;

use App\Models\Customer;
use App\Models\InstagramInterest;
use App\Models\Lead;
use App\Models\LeadLinkCode;
use App\Models\Store;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use App\Services\Whatsapp\PhoneNormalizer;
use Carbon\CarbonImmutable;

/**
 * Código curto (ex.: GN-8K4P2) que vai dentro do link wa.me. Quando chega no WhatsApp da loja certa,
 * liga a conversa ao interessado do Instagram e à oferta. Não carrega dado pessoal.
 */
class LinkCodeService
{
    // Sem 0, O, 1, I (confundem quando digitados).
    private const ALPHABET = '23456789ABCDEFGHJKLMNPQRSTUVWXYZ';

    private const PATTERN = '/\b([A-Z]{2})-([23456789A-HJ-NP-Z]{5})\b/i';

    public function generate(Store $store, ?InstagramInterest $interest = null): LeadLinkCode
    {
        $prefix = config("instagram.code_prefixes.{$store->code}") ?? strtoupper(substr($store->code, 0, 2));

        do {
            $suffix = '';
            for ($i = 0; $i < 5; $i++) {
                $suffix .= self::ALPHABET[random_int(0, strlen(self::ALPHABET) - 1)];
            }
            $code = "{$prefix}-{$suffix}";
        } while (LeadLinkCode::where('code', $code)->exists());

        return LeadLinkCode::create([
            'code' => $code,
            'store_id' => $store->id,
            'store_offer_id' => $interest?->store_offer_id,
            'instagram_interest_id' => $interest?->id,
            'expires_at' => CarbonImmutable::now()->addDays(config('instagram.code_ttl_days')),
        ]);
    }

    /** Link do WhatsApp da loja com a mensagem pronta (null se o número da loja não foi configurado). */
    public function whatsappLink(LeadLinkCode $code, string $productTitle): ?string
    {
        $number = preg_replace('/\D/', '', (string) config("instagram.whatsapp_numbers.{$code->store->code}"));

        if ($number === '') {
            return null;
        }

        $storeName = config("instagram.store_names.{$code->store->code}", $code->store->code);
        $text = "Oi! Vi o {$productTitle} no Instagram da {$storeName} e quero saber mais. Código {$code->code}";

        return "https://wa.me/{$number}?text=".rawurlencode($text);
    }

    public function extract(?string $text): ?string
    {
        if ($text === null || preg_match(self::PATTERN, $text, $m) !== 1) {
            return null;
        }

        return strtoupper($m[1].'-'.$m[2]);
    }

    /**
     * Mensagem recebida: se tem código válido DESTA loja, vincula a conversa. Nunca envia nada.
     * Código de outra loja, vencido, já usado ou inexistente: ignora em silêncio.
     */
    public function linkFromMessage(WhatsappAccount $account, WhatsappChat $chat, ?string $body): ?LeadLinkCode
    {
        $value = $this->extract($body);

        if ($value === null || $chat->kind !== 'individual') {
            return null;
        }

        $code = LeadLinkCode::query()->where('code', $value)->first();

        if ($code === null
            || $code->store_id !== $account->store_id
            || $code->used_at !== null
            || $code->expires_at->isPast()) {
            return null;
        }

        $code->update(['used_at' => CarbonImmutable::now(), 'whatsapp_chat_id' => $chat->id]);

        $lead = $this->openLead($code, $chat);

        if ($code->interest !== null) {
            $code->interest->update([
                'whatsapp_chat_id' => $chat->id,
                'lead_id' => $lead?->id,
                'status' => $code->interest->status === 'dismissed' ? 'dismissed' : 'contacted',
            ]);
        }

        return $code;
    }

    /** Cria (ou reaproveita) o lead quando o telefone já é conhecido; com "@lid" sem telefone, fica só o vínculo da conversa. */
    private function openLead(LeadLinkCode $code, WhatsappChat $chat): ?Lead
    {
        $phone = PhoneNormalizer::normalize((string) ($chat->phone ?? ''));

        if ($phone === null || in_array($phone, config('whatsapp.followup.excluded_phones', []), true)) {
            return null;
        }

        $customer = Customer::withTrashed()->firstOrCreate(['phone' => $phone], ['name' => $chat->display_name]);

        if ($customer->trashed()) {
            $customer->restore();
        }

        $lead = Lead::query()
            ->where('customer_id', $customer->id)
            ->where('store_id', $code->store_id)
            ->where('status', 'open')
            ->first();

        if ($lead === null) {
            return Lead::create([
                'customer_id' => $customer->id,
                'store_id' => $code->store_id,
                'store_offer_id' => $code->store_offer_id,
                'whatsapp_chat_id' => $chat->id,
                'source' => 'instagram_comment',
                'status' => 'open',
                'last_contact_at' => CarbonImmutable::now(),
            ]);
        }

        $lead->update(array_filter([
            'store_offer_id' => $lead->store_offer_id ?? $code->store_offer_id,
            'whatsapp_chat_id' => $lead->whatsapp_chat_id ?? $chat->id,
        ]));

        return $lead;
    }
}
