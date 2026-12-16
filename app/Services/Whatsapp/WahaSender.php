<?php

namespace App\Services\Whatsapp;

use App\Models\WhatsappChat;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Envio manual pela inbox, via WAHA. O payload segue a API pública do WAHA:
 * file.data em base64 + mimetype + filename, com caption quando há.
 */
class WahaSender
{
    /**
     * @return array{ok: bool, external_id: ?string, payload: ?array}
     */
    public function sendText(WhatsappChat $chat, string $text): array
    {
        return $this->post($chat, '/api/sendText', [
            'chatId' => $chat->jid,
            'text' => $text,
        ]);
    }

    /**
     * @return array{ok: bool, external_id: ?string, payload: ?array}
     */
    public function sendMedia(WhatsappChat $chat, string $mimeType, string $filename, string $base64, ?string $caption): array
    {
        $endpoint = $this->endpointFor($mimeType);

        $payload = [
            'chatId' => $chat->jid,
            'file' => [
                'mimetype' => $mimeType,
                'filename' => $filename,
                'data' => $base64,
            ],
        ];

        if ($caption !== null && trim($caption) !== '') {
            $payload['caption'] = $caption;
        }

        return $this->post($chat, $endpoint, $payload);
    }

    /**
     * @return array{ok: bool, external_id: ?string, payload: ?array}
     */
    public function sendSticker(WhatsappChat $chat, string $base64Webp, string $filename = 'figurinha.webp'): array
    {
        return $this->post($chat, '/api/sendSticker', [
            'chatId' => $chat->jid,
            'file' => [
                'mimetype' => 'image/webp',
                'filename' => $filename,
                'data' => $base64Webp,
            ],
        ]);
    }

    public function endpointFor(string $mimeType): string
    {
        $mimeType = strtolower(trim(explode(';', $mimeType)[0]));

        if (str_starts_with($mimeType, 'image/')) {
            return '/api/sendImage';
        }

        if (str_starts_with($mimeType, 'video/')) {
            return '/api/sendVideo';
        }

        if (str_starts_with($mimeType, 'audio/')) {
            return '/api/sendVoice';
        }

        return '/api/sendFile';
    }

    /**
     * @param  array<string, mixed>  $body
     * @return array{ok: bool, external_id: ?string, payload: ?array}
     */
    private function post(WhatsappChat $chat, string $endpoint, array $body): array
    {
        $config = $this->wahaConfigFor($chat);

        if ($config === null) {
            return ['ok' => false, 'external_id' => null, 'payload' => null];
        }

        [$apiKey, $baseUrl, $session] = $config;

        try {
            $response = Http::withHeaders(array_filter(['X-Api-Key' => $apiKey]))
                ->timeout(30)
                ->post(rtrim($baseUrl, '/').$endpoint, array_merge(['session' => $session], $body));
        } catch (Throwable $e) {
            Log::warning("WahaSender: erro de rede enviando para o chat {$chat->id}: {$e->getMessage()}");

            return ['ok' => false, 'external_id' => null, 'payload' => null];
        }

        if (! $response->successful()) {
            Log::warning("WahaSender: WAHA recusou o envio para o chat {$chat->id} ({$endpoint}, status {$response->status()}).");

            return ['ok' => false, 'external_id' => null, 'payload' => null];
        }

        return [
            'ok' => true,
            'external_id' => $this->externalIdFrom($response),
            'payload' => $response->json(),
        ];
    }

    private function externalIdFrom(Response $response): ?string
    {
        $json = $response->json();

        if (! is_array($json)) {
            return null;
        }

        $id = $json['id'] ?? $json['key']['id'] ?? null;

        if (is_array($id)) {
            $id = $id['_serialized'] ?? $id['id'] ?? null;
        }

        return is_string($id) && $id !== '' ? $id : null;
    }

    /** @return array{0: string, 1: string, 2: string}|null [api_key, base_url, session] */
    private function wahaConfigFor(WhatsappChat $chat): ?array
    {
        $storeCode = $chat->account?->store?->code;

        if (! is_string($storeCode)) {
            return null;
        }

        $account = config('whatsapp.waha.accounts.'.strtolower($storeCode));
        $apiKey = $account['api_key'] ?? null;
        $baseUrl = $account['base_url'] ?? null;
        $session = $account['session'] ?? null;

        if (! is_string($apiKey) || $apiKey === '' || ! is_string($baseUrl) || $baseUrl === '' || ! is_string($session) || $session === '') {
            return null;
        }

        return [$apiKey, $baseUrl, $session];
    }
}
