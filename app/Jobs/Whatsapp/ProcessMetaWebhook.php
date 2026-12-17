<?php

namespace App\Jobs\Whatsapp;

use App\Models\WhatsappAccount;
use App\Services\Whatsapp\MessageRecorder;
use App\Services\Whatsapp\MetaCloudApiAdapter;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Processa fora do ciclo da requisição uma mudança recebida do webhook da Meta WhatsApp Cloud API.
 * O controller só valida a assinatura e enfileira — a Meta reenvia se a resposta demorar.
 */
class ProcessMetaWebhook implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 3;

    public int $backoff = 10;

    /**
     * @param  array<string, mixed>  $value
     */
    public function __construct(
        private readonly array $value,
    ) {}

    public function handle(MetaCloudApiAdapter $adapter, MessageRecorder $recorder): void
    {
        $phoneNumberId = $this->value['metadata']['phone_number_id'] ?? null;

        if (! is_string($phoneNumberId)) {
            return;
        }

        $account = WhatsappAccount::query()
            ->where('provider', 'cloud_api')
            ->where('provider_account_ref', $phoneNumberId)
            ->where('active', true)
            ->first();

        if ($account === null) {
            return;
        }

        foreach ($adapter->messagesFrom($this->value) as $message) {
            $recorder->record($account, $message, 'cloud_api', $this->value);
        }
    }
}
