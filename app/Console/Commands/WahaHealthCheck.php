<?php

namespace App\Console\Commands;

use App\Services\Whatsapp\WahaClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Roda a cada 5 min (routes/console.php). Por loja: se caiu, tenta reconectar sozinho uma vez
 * (igual já fizemos na mão várias vezes); se na checagem seguinte continuar caída, manda UM
 * alerta de WhatsApp por queda pro Caio usando a API de outra loja que esteja no ar. Guarda em
 * cache quais lojas estão caídas agora — o painel (layouts/app.blade.php) lê isso e mostra um
 * aviso, o que cobre o caso das duas lojas caírem ao mesmo tempo (aí não tem como mandar
 * WhatsApp nenhum).
 */
#[Signature('whatsapp:waha:health-check')]
#[Description('Confere se as sessões do WAHA (CENTER, GENIUS) estão WORKING; tenta reconectar sozinho e alerta se continuar caído')]
class WahaHealthCheck extends Command
{
    private const DOWN_STORES_CACHE_KEY = 'waha_down_stores';

    private const RESTART_ATTEMPTED_TTL_MINUTES = 15;

    public function handle(WahaClient $waha): int
    {
        $accounts = config('whatsapp.waha.accounts', []);

        $statuses = collect($accounts)->mapWithKeys(fn ($account, $store) => [
            $store => $waha->sessionStatus($account),
        ]);

        $workingStores = $statuses->filter(fn ($status) => $status === 'WORKING')->keys();
        $downStores = $statuses->reject(fn ($status) => $status === 'WORKING')->keys();

        foreach ($workingStores as $store) {
            $this->components->info(strtoupper($store).' ok (WORKING).');
            Cache::forget("waha_restart_attempted:{$store}");
            Cache::forget("waha_alerted:{$store}");
        }

        foreach ($downStores as $store) {
            $status = $statuses[$store];
            $this->components->error(strtoupper($store)." com problema: status=\"{$status}\".");
            // Reinício programado em andamento (scripts/vps/waha-restart-if-needed.sh): não mexer nem avisar.
            if (Cache::has(WahaClient::maintenanceKey($store))) {
                $this->components->warn(strtoupper($store).': em manutenção programada.');

                continue;
            }

            Log::channel('single')->critical("WAHA {$store}: sessão fora do ar (status={$status}).", [
                'store' => $store, 'status' => $status,
            ]);

            $this->handleDownStore($waha, $store, $status, $accounts[$store], $workingStores);
        }

        // Pro painel avisar mesmo se não der pra mandar WhatsApp (ex.: as duas lojas caídas).
        Cache::forever(self::DOWN_STORES_CACHE_KEY, $downStores->values()->all());

        return $downStores->isEmpty() ? self::SUCCESS : self::FAILURE;
    }

    /**
     * @param  array{base_url?: string, api_key?: string, session?: string}  $account
     * @param  Collection<int, string>  $workingStores
     */
    private function handleDownStore(WahaClient $waha, string $store, string $status, array $account, $workingStores): void
    {
        $restartKey = "waha_restart_attempted:{$store}";

        if (! Cache::has($restartKey)) {
            // Primeira vez que vemos essa loja caída — tenta reconectar sozinho antes de
            // incomodar alguém (vimos isso resolver sozinho várias vezes nessa conversa).
            // Pedindo QR code, reiniciar não resolve (só alguém com o celular resolve) e ainda reabre o navegador do WAHA.
            if ($status === 'SCAN_QR_CODE') {
                $this->components->warn(strtoupper($store).': esperando o QR code; não adianta reiniciar.');
            } else {
                $this->restartSession($account);
                $this->components->warn(strtoupper($store).': tentando reconectar sozinho.');
            }

            Cache::put($restartKey, true, now()->addMinutes(self::RESTART_ATTEMPTED_TTL_MINUTES));

            return;
        }

        // Já passou uma checagem e continua caída — alerta de verdade, UMA vez por queda. A marca não
        // vence com o tempo: só é apagada quando a loja volta a WORKING (ver handle()).
        $alertedKey = "waha_alerted:{$store}";

        if (Cache::has($alertedKey)) {
            return;
        }

        $text = '⚠️ WAHA '.strtoupper($store).' caiu e não reconectou sozinho — precisa escanear o QR de novo.';
        $sentTo = $waha->sendAlert($text, $workingStores);

        if ($sentTo !== null) {
            Cache::forever($alertedKey, true);
            $this->components->warn(strtoupper($store).": alerta mandado via {$sentTo}.");
        } else {
            $this->components->warn(strtoupper($store).': nenhuma loja no ar pra mandar o alerta — só log mesmo.');
        }
    }

    /** @param  array{base_url?: string, api_key?: string, session?: string}  $account */
    private function restartSession(array $account): void
    {
        $baseUrl = $account['base_url'] ?? null;
        $session = $account['session'] ?? null;

        if (! is_string($baseUrl) || ! is_string($session)) {
            return;
        }

        try {
            Http::withHeaders(array_filter(['X-Api-Key' => $account['api_key'] ?? null]))
                ->timeout(10)
                ->post(rtrim($baseUrl, '/')."/api/sessions/{$session}/restart");
        } catch (Throwable) {
            // Se nem o restart respondeu, a próxima checagem continua tentando normalmente.
        }
    }
}
