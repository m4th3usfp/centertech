<?php

namespace App\Services\Whatsapp;

use App\Jobs\Whatsapp\ResolveWahaChatPhone;
use App\Jobs\Whatsapp\SyncWahaChatAvatar;
use App\Models\Store;
use App\Models\WhatsappAccount;
use App\Models\WhatsappChat;
use Carbon\CarbonImmutable;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Importa do WAHA o que o webhook não manda sozinho: a lista de conversas (individuais e
 * grupos), os nomes que o celular já tem, a última atividade e um pedaço do histórico de cada
 * conversa. Tudo passa pelo MessageRecorder, então o histórico do sync e as mensagens ao vivo
 * caem nas mesmas tabelas e são deduplicados pelo external_id.
 */
class WahaChatSync
{
    /**
     * @return array{chats: int, groups: int, messages: int, skipped: int, merged: int}
     */
    public function sync(string $storeCode, int $messageLimit = 200, bool $withMedia = false, bool $withAvatars = true): array
    {
        $store = Store::query()->where('code', strtoupper($storeCode))->first();

        if ($store === null) {
            throw new RuntimeException("Loja {$storeCode} não encontrada.");
        }

        $account = WhatsappAccount::query()
            ->where('store_id', $store->id)
            ->where('active', true)
            ->orderByRaw("CASE WHEN provider = 'waha' THEN 0 ELSE 1 END")
            ->first();

        if ($account === null) {
            throw new RuntimeException("Nenhuma conta de WhatsApp ativa para a loja {$store->code}.");
        }

        [$apiKey, $baseUrl, $session] = $this->wahaConfig($store);

        $chats = $this->chats($baseUrl, $apiKey, $session);

        $limits = ['chats' => 0, 'groups' => 0, 'messages' => 0, 'skipped' => 0, 'merged' => 0];

        foreach ($chats as $data) {
            $jid = $this->jidOf($data);

            if ($jid === null) {
                $limits['skipped']++;

                continue;
            }

            $chatKey = MessageStore::contactKey($jid);

            if ($chatKey === null) {
                $limits['skipped']++;

                continue;
            }

            $isGroup = (bool) ($data['isGroup'] ?? str_ends_with($jid, '@g.us'));
            $chat = $this->upsertChat($account, $jid, $chatKey, $isGroup, $data);

            if ($chat === null) {
                $limits['skipped']++;

                continue;
            }

            $limits[$isGroup ? 'groups' : 'chats']++;
            $limits['messages'] += $this->importMessages($account, $chat, $jid, $baseUrl, $apiKey, $session, $messageLimit, $withMedia);

            $lidWithoutPhone = $chat->phone === null && str_ends_with($jid, '@lid');
            $needsName = $chat->display_name === null || trim($chat->display_name) === '';

            if (! $isGroup && ($lidWithoutPhone || $needsName)) {
                // Resolve na hora para o merge de duplicados (mesmo contato em @lid e @c.us)
                // conseguir enxergar o telefone; se falhar, a fila tenta de novo.
                $limits['merged'] += (new ResolveWahaChatPhone($chat->id))->handle();
                $chat->refresh();

                if ($lidWithoutPhone && $chat->phone === null) {
                    ResolveWahaChatPhone::dispatch($chat->id);
                }
            }

            if ($withAvatars) {
                SyncWahaChatAvatar::dispatch($chat->id, true);
            }
        }

        $limits['merged'] += $this->mergeDuplicateIndividuals($account);

        return $limits;
    }

    private function mergeDuplicateIndividuals(WhatsappAccount $account): int
    {
        // Qual conversa fica (a "@lid", que é a que continua recebendo mensagem) e como
        // mensagens/leads são movidos é decisão do ChatMerger — o mesmo que o fluxo ao vivo usa.
        // Duas políticas de merge diferentes recriavam a conversa duplicada que o merge evitou.
        $phones = WhatsappChat::query()
            ->where('whatsapp_account_id', $account->id)
            ->where('kind', 'individual')
            ->whereNotNull('phone')
            ->where('phone', '!=', '')
            ->groupBy('phone')
            ->havingRaw('count(*) > 1')
            ->pluck('phone');

        $merged = 0;

        foreach ($phones as $phone) {
            $chat = WhatsappChat::query()
                ->where('whatsapp_account_id', $account->id)
                ->where('kind', 'individual')
                ->where('phone', $phone)
                ->orderBy('id')
                ->first();

            if ($chat !== null) {
                $merged += app(ChatMerger::class)->mergeDuplicatesOf($chat);
            }
        }

        return $merged;
    }

    private function upsertChat(WhatsappAccount $account, string $jid, string $chatKey, bool $isGroup, array $data): ?WhatsappChat
    {
        $chat = WhatsappChat::query()->firstOrNew([
            'whatsapp_account_id' => $account->id,
            'chat_key' => $chatKey,
        ]);

        $contact = is_array($data['contact'] ?? null) ? $data['contact'] : [];
        $isMe = (bool) ($contact['isMe'] ?? false);
        $rawName = $this->stringOrNull($data['name'] ?? $data['subject'] ?? null)
            ?? $this->stringOrNull($contact['name'] ?? null)
            ?? $this->stringOrNull($contact['pushname'] ?? null);
        $name = $isMe ? 'Você' : $rawName;

        $phone = $isGroup ? null : $this->phoneOf($jid, $contact, $rawName);
        $lastMessageAt = $this->timestampOf($data['timestamp'] ?? null)
            ?? $this->timestampOf($data['lastMessage']['timestamp'] ?? null);

        if (! $chat->exists) {
            $chat->jid = $jid;
            $chat->kind = $isGroup ? 'group' : 'individual';
            $chat->ignored = false;
        }

        $chat->jid = $jid;
        $chat->kind = $isGroup ? 'group' : 'individual';

        if ($name !== null) {
            $chat->display_name = $name;
        }

        if ($phone !== null) {
            $chat->phone = $phone;
        }

        if ($lastMessageAt !== null && ($chat->last_message_at === null || $lastMessageAt->greaterThan($chat->last_message_at))) {
            $chat->last_message_at = $lastMessageAt;
        }

        $chat->save();

        return $chat;
    }

    private function importMessages(
        WhatsappAccount $account,
        WhatsappChat $chat,
        string $jid,
        string $baseUrl,
        string $apiKey,
        string $session,
        int $messageLimit,
        bool $withMedia,
    ): int {
        $response = $this->request(
            fn () => Http::withHeaders(['X-Api-Key' => $apiKey])
                ->timeout(30)
                ->get(rtrim($baseUrl, '/')."/api/{$session}/chats/{$jid}/messages", [
                    'limit' => max(1, $messageLimit),
                    'downloadMedia' => $withMedia ? 'true' : 'false',
                ]),
            "listar mensagens de {$chat->display_name} ({$jid})",
        );

        $messages = $this->messageList($response);
        $recorder = app(MessageRecorder::class);
        $stored = 0;

        usort($messages, function (array $a, array $b): int {
            return ((int) ($a['timestamp'] ?? 0)) <=> ((int) ($b['timestamp'] ?? 0));
        });

        foreach ($messages as $payload) {
            if (! is_array($payload)) {
                continue;
            }

            $message = app(WahaAdapter::class)->messageFrom([
                'event' => 'message.any',
                'session' => $session,
                'payload' => $payload,
            ]);

            if ($message === null) {
                continue;
            }

            $status = $recorder->record($account, $message, 'waha-sync', $payload);

            if ($status === MessageRecorder::STORED) {
                $stored++;
            }
        }

        return $stored;
    }

    private function chats(string $baseUrl, string $apiKey, string $session): array
    {
        // Sem `limit` o WAHA devolve só as 20 conversas mais recentes; o sync precisa de
        // todas (o comando promete "todas as conversas"). 1000 cobre o histórico normal.
        $response = $this->request(
            fn () => Http::withHeaders(['X-Api-Key' => $apiKey])
                ->timeout(30)
                ->get(rtrim($baseUrl, '/')."/api/{$session}/chats", [
                    'limit' => 1000,
                ]),
            'listar conversas',
        );

        $json = $response->json();

        if (is_array($json) && isset($json['chats']) && is_array($json['chats'])) {
            return array_values(array_filter($json['chats'], 'is_array'));
        }

        return is_array($json) ? array_values(array_filter($json, 'is_array')) : [];
    }

    /** @return array<int, array<string, mixed>> */
    private function messageList(Response $response): array
    {
        $json = $response->json();

        if (is_array($json) && isset($json['messages']) && is_array($json['messages'])) {
            return array_values(array_filter($json['messages'], 'is_array'));
        }

        return is_array($json) ? array_values(array_filter($json, 'is_array')) : [];
    }

    private function request(callable $callback, string $action): Response
    {
        try {
            $response = $callback();
        } catch (\Throwable $e) {
            throw new RuntimeException("Falha ao {$action} no WAHA: {$e->getMessage()}", 0, $e);
        }

        if (! $response->successful()) {
            Log::warning("WahaChatSync: falha ao {$action} (status {$response->status()}): ".$response->body());

            throw new RuntimeException("Falha ao {$action} no WAHA (status {$response->status()}).");
        }

        return $response;
    }

    /** @return array{0: string, 1: string, 2: string} */
    private function wahaConfig(Store $store): array
    {
        $account = config('whatsapp.waha.accounts.'.strtolower($store->code));
        $apiKey = $account['api_key'] ?? null;
        $baseUrl = $account['base_url'] ?? null;
        $session = $account['session'] ?? null;

        if (! is_string($apiKey) || $apiKey === '' || ! is_string($baseUrl) || $baseUrl === '' || ! is_string($session) || $session === '') {
            throw new RuntimeException(
                "WAHA não configurado para {$store->code}. Defina WAHA_".strtoupper($store->code).'_BASE_URL, _API_KEY e _SESSION no .env.'
            );
        }

        return [$apiKey, $baseUrl, $session];
    }

    /** @param  array<string, mixed>  $data */
    private function jidOf(array $data): ?string
    {
        $id = $data['id'] ?? null;

        if (is_string($id) && $id !== '') {
            return $id;
        }

        if (is_array($id) && is_string($id['_serialized'] ?? null) && $id['_serialized'] !== '') {
            return $id['_serialized'];
        }

        return null;
    }

    /** @param  array<string, mixed>  $contact */
    private function phoneOf(string $jid, array $contact, ?string $name): ?string
    {
        if (preg_match('/^(\d+)(?::\d+)?@(c\.us|s\.whatsapp\.net)$/', $jid, $m) === 1) {
            return $m[1];
        }

        $number = $contact['number'] ?? null;

        if (is_string($number) && preg_match('/^\d{10,15}$/', $number) === 1 && $number !== MessageStore::contactKey($jid)) {
            return $number;
        }

        if ($name !== null && preg_match('/(?:55)?\s*\(?\d{2}\)?\s*9?\d{4}[-\s]?\d{4}/', $name, $m) === 1) {
            $digits = preg_replace('/\D+/', '', $m[0]) ?? '';

            if (strlen($digits) >= 10 && strlen($digits) <= 13) {
                return str_starts_with($digits, '55') ? $digits : '55'.$digits;
            }
        }

        return null;
    }

    private function timestampOf(mixed $value): ?CarbonImmutable
    {
        if (is_int($value) && $value > 0) {
            return CarbonImmutable::createFromTimestamp($value, config('app.timezone'));
        }

        if (is_string($value) && ctype_digit($value) && $value !== '0') {
            return CarbonImmutable::createFromTimestamp((int) $value, config('app.timezone'));
        }

        return null;
    }

    private function stringOrNull(mixed $value): ?string
    {
        return is_string($value) && trim($value) !== '' ? trim($value) : null;
    }
}
