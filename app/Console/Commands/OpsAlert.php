<?php

namespace App\Console\Commands;

use App\Services\Whatsapp\WahaClient;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:ops:alert {message : Texto do aviso}')]
#[Description('Manda um aviso do servidor (ex.: backup falhou) para os telefones de alerta')]
class OpsAlert extends Command
{
    public function handle(WahaClient $waha): int
    {
        $working = collect(config('whatsapp.waha.accounts', []))
            ->filter(fn ($account) => $waha->sessionStatus($account) === 'WORKING')
            ->keys();

        $sentTo = $waha->sendAlert('⚠️ '.$this->argument('message'), $working);

        if ($sentTo === null) {
            $this->error('Aviso não enviado: nenhuma loja no ar, sem telefones de alerta ou envio recusado.');

            return self::FAILURE;
        }

        $this->line("Aviso enviado via {$sentTo}.");

        return self::SUCCESS;
    }
}
