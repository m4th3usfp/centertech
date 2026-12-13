<?php

namespace App\Jobs\Whatsapp;

use App\Models\WhatsappChat;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Throwable;

/**
 * Baixa a foto de perfil (contato individual ou grupo) pela API do WAHA e guarda no disco
 * configurado. A inbox não usa a URL do WhatsApp direto porque ela expira e porque o navegador
 * não deve falar com o CDN de fora.
 */
class SyncWahaChatAvatar implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    public function __construct(
        private readonly int $whatsappChatId,
        private readonly bool $force = false,
    ) {}

    public function handle(): void
    {
        $chat = WhatsappChat::with('account.store')->find($this->whatsappChatId);

        if ($chat === null) {
            return;
        }

        if (! $this->force && $chat->avatar_updated_at !== null && $chat->avatar_updated_at->gt(now()->subHours(6))) {
            return;
        }

        $config = $this->wahaConfigFor($chat);

        if ($config === null) {
            return;
        }

        [$apiKey, $baseUrl, $session] = $config;

        try {
            $response = Http::withHeaders(['X-Api-Key' => $apiKey])
                ->timeout(15)
                ->get(rtrim($baseUrl, '/')."/api/{$session}/chats/{$chat->jid}/picture");

            if (! $response->successful()) {
                // 404 é normal quando o contato/grupo não tem foto; não precisa tentar de novo agora.
                $chat->update(['avatar_updated_at' => now()]);

                return;
            }

            $url = $response->json('url');

            if (! is_string($url) || $url === '') {
                $chat->update(['avatar_updated_at' => now()]);

                return;
            }

            $image = Http::timeout(20)->get($url);

            if (! $image->successful() || $image->body() === '') {
                Log::info("SyncWahaChatAvatar: não consegui baixar a foto do chat {$chat->id} (status {$image->status()}).");
                $chat->update(['avatar_updated_at' => now()]);

                return;
            }

            $disk = config('filesystems.default');
            $extension = $this->extensionFor((string) $image->header('Content-Type'), $url);
            $path = "whatsapp-avatars/{$chat->id}.{$extension}";

            Storage::disk($disk)->put($path, $image->body());

            if ($chat->avatar_path !== null && $chat->avatar_path !== $path) {
                Storage::disk($chat->avatar_disk ?: $disk)->delete($chat->avatar_path);
            }

            $chat->update([
                'avatar_disk' => $disk,
                'avatar_path' => $path,
                'avatar_updated_at' => now(),
            ]);
        } catch (Throwable $e) {
            Log::warning("SyncWahaChatAvatar: erro sincronizando a foto do chat {$chat->id}: {$e->getMessage()}");
        }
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

    private function extensionFor(string $contentType, string $url): string
    {
        $fromUrl = pathinfo(parse_url($url, PHP_URL_PATH) ?? '', PATHINFO_EXTENSION);

        if (in_array($fromUrl, ['jpg', 'jpeg', 'png', 'webp'], true)) {
            return $fromUrl === 'jpeg' ? 'jpg' : $fromUrl;
        }

        return match (strtolower(trim(explode(';', $contentType)[0]))) {
            'image/png' => 'png',
            'image/webp' => 'webp',
            default => 'jpg',
        };
    }
}
