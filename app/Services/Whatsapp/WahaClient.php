<?php

namespace App\Services\Whatsapp;

use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Consultas ao WAHA usadas pelo health-check e pelos comandos de operação do servidor. */
class WahaClient
{
    public static function maintenanceKey(string $store): string
    {
        return "waha_maintenance:{$store}";
    }

    /** @param  array{base_url?: string, api_key?: string, session?: string}  $account */
    public function sessionStatus(array $account): string
    {
        $baseUrl = $account['base_url'] ?? null;
        $apiKey = $account['api_key'] ?? null;
        $session = $account['session'] ?? null;

        if (! is_string($baseUrl) || ! is_string($session)) {
            return 'NAO_CONFIGURADO';
        }

        try {
            $response = Http::withHeaders(array_filter(['X-Api-Key' => $apiKey]))
                ->timeout(5)
                ->get(rtrim($baseUrl, '/')."/api/sessions/{$session}");

            if (! $response->successful()) {
                return 'HTTP_'.$response->status();
            }

            return (string) ($response->json('status') ?? 'DESCONHECIDO');
        } catch (Throwable) {
            return 'INACESSIVEL';
        }
    }

    /**
     * Manda o texto para os telefones de alerta pela primeira loja da lista (que precisa estar no ar).
     *
     * @param  iterable<int, string>  $workingStores
     * @return string|null a loja usada, ou null se nada foi enviado
     */
    public function sendAlert(string $text, iterable $workingStores): ?string
    {
        $senderStore = collect($workingStores)->first();

        if ($senderStore === null) {
            return null;
        }

        $sender = config("whatsapp.waha.accounts.{$senderStore}");
        $phones = config('whatsapp.waha.alert_phones', []);

        if (! is_array($sender) || $phones === []) {
            return null;
        }

        $sentToAny = false;

        foreach ($phones as $phone) {
            try {
                $response = Http::withHeaders(array_filter(['X-Api-Key' => $sender['api_key'] ?? null]))
                    ->timeout(10)
                    ->post(rtrim((string) ($sender['base_url'] ?? ''), '/').'/api/sendText', [
                        'session' => $sender['session'] ?? '',
                        'chatId' => "{$phone}@c.us",
                        'text' => $text,
                    ]);

                $sentToAny = $sentToAny || $response->successful();
            } catch (Throwable $e) {
                Log::channel('single')->warning("WahaClient: falha ao mandar alerta via {$senderStore}: {$e->getMessage()}");
            }
        }

        return $sentToAny ? $senderStore : null;
    }
}
