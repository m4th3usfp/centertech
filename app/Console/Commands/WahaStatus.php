<?php

namespace App\Console\Commands;

use App\Services\Whatsapp\WahaClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:waha:status {store : center ou genius}')]
#[Description('Imprime só o status da sessão do WAHA de uma loja (para scripts do servidor)')]
class WahaStatus extends Command
{
    public function handle(WahaClient $waha): int
    {
        $store = strtolower((string) $this->argument('store'));
        $account = config("whatsapp.waha.accounts.{$store}");

        if (! is_array($account)) {
            $this->error("Loja desconhecida: {$store}");

            return self::FAILURE;
        }

        $this->line($waha->sessionStatus($account));

        return self::SUCCESS;
    }
}
