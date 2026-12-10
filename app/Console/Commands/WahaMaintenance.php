<?php

namespace App\Console\Commands;

use App\Services\Whatsapp\WahaClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

#[Signature('whatsapp:waha:maintenance {store : center ou genius} {--minutes=10 : Prazo da pausa, de 1 a 30} {--clear : Encerra a pausa}')]
#[Description('Pausa por pouco tempo o health-check de uma loja durante um reinício programado')]
class WahaMaintenance extends Command
{
    public function handle(): int
    {
        $store = strtolower((string) $this->argument('store'));

        if (! is_array(config("whatsapp.waha.accounts.{$store}"))) {
            $this->error("Loja desconhecida: {$store}");

            return self::FAILURE;
        }

        if ($this->option('clear')) {
            Cache::forget(WahaClient::maintenanceKey($store));
            $this->line('Manutenção encerrada.');

            return self::SUCCESS;
        }

        // O prazo é sempre curto: se o script morrer no meio, o alerta volta sozinho.
        $minutes = max(1, min(30, (int) $this->option('minutes')));
        Cache::put(WahaClient::maintenanceKey($store), true, now()->addMinutes($minutes));
        $this->line("Manutenção por {$minutes} min.");

        return self::SUCCESS;
    }
}
