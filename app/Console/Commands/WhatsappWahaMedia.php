<?php

namespace App\Console\Commands;

use App\Jobs\Whatsapp\DownloadWahaMedia;
use App\Models\Store;
use App\Models\WhatsappMedia;
use App\Models\WhatsappMessage;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;

#[Signature('whatsapp:waha:media {store : Código da loja (CENTER, GENIUS, MIXCELL ou MATHEUS)} {--kind=sticker : Tipo de mídia (sticker, image, audio, video, document; vazio = todas)} {--limit=200 : Máximo de mídias por execução}')]
#[Description('Reenfileira o download das mídias pendentes/falhadas, pedindo a URL de novo ao WAHA')]
class WhatsappWahaMedia extends Command
{
    public function handle(): int
    {
        $storeCode = strtoupper((string) $this->argument('store'));
        $store = Store::query()->where('code', $storeCode)->first();

        if ($store === null) {
            $this->components->error("Loja {$storeCode} não encontrada.");

            return self::FAILURE;
        }

        $account = config('whatsapp.waha.accounts.'.strtolower($storeCode));
        $apiKey = $account['api_key'] ?? null;
        $baseUrl = rtrim((string) ($account['base_url'] ?? ''), '/');
        $session = (string) ($account['session'] ?? $storeCode);

        if (! is_string($apiKey) || $apiKey === '' || $baseUrl === '') {
            $this->components->error("WAHA não configurado para {$storeCode}.");

            return self::FAILURE;
        }

        $kind = trim((string) $this->option('kind'));
        $limit = max(1, (int) $this->option('limit'));

        $mediaItems = WhatsappMedia::query()
            ->with(['message.chat'])
            ->whereHas('message.account', fn ($query) => $query
                ->where('store_id', $store->id)
                ->where('active', true))
            ->where('download_status', '!=', 'done')
            ->when($kind !== '', fn ($query) => $query->where('kind', $kind))
            ->orderBy('id')
            ->limit($limit)
            ->get();

        if ($mediaItems->isEmpty()) {
            $this->components->info('Nenhuma mídia pendente para '.$storeCode.'.');

            return self::SUCCESS;
        }

        $queued = 0;
        $expired = 0;

        foreach ($mediaItems as $media) {
            $message = $media->message;
            $externalId = $message?->external_id;
            $chatJid = $message?->chat?->jid;

            if (! is_string($externalId) || $externalId === '' || ! is_string($chatJid) || $chatJid === '') {
                $expired++;

                continue;
            }

            $url = sprintf(
                '%s/api/%s/chats/%s/messages/%s?downloadMedia=true',
                $baseUrl,
                rawurlencode($session),
                rawurlencode($chatJid),
                rawurlencode($externalId),
            );

            try {
                $response = Http::withHeaders(['X-Api-Key' => $apiKey])->timeout(20)->get($url);
            } catch (\Throwable) {
                $expired++;

                continue;
            }

            $mediaUrl = $response->successful() ? data_get($response->json(), 'media.url') : null;

            if (! is_string($mediaUrl) || $mediaUrl === '') {
                $media->update(['download_status' => 'failed']);
                $expired++;

                continue;
            }

            $media->update([
                'source_url' => $mediaUrl,
                'download_status' => 'pending',
            ]);

            DownloadWahaMedia::dispatch($media->id);
            $queued++;
        }

        $this->components->info("{$queued} mídias reenfileiradas para {$storeCode}; {$expired} sem arquivo disponível no WAHA.");

        return self::SUCCESS;
    }
}
