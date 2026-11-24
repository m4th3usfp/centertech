<?php

namespace App\Console\Commands;

use App\Models\LeadFollowup;
use App\Services\Ai\FollowupDraftService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('whatsapp:followups:draft {--limit= : Máximo de rascunhos nesta rodada (padrão: config ai.max_drafts_per_run)} {--dry-run : Mostra os rascunhos sem gravar}')]
#[Description('Pede à IA o rascunho dos followups em "candidate" (só escreve o texto; nunca envia nada)')]
class WhatsappFollowupsDraft extends Command
{
    public function handle(FollowupDraftService $service): int
    {
        if (! $service->enabled()) {
            $this->components->warn('IA desligada (AI_DRIVER=off). Nada a fazer.');

            return self::SUCCESS;
        }

        $limit = (int) ($this->option('limit') ?: config('ai.max_drafts_per_run'));
        $dry = (bool) $this->option('dry-run');

        $followups = LeadFollowup::query()
            ->where('status', 'candidate')
            ->whereNull('suggested_message')
            ->oldest('id')
            ->limit($limit)
            ->get();

        if ($followups->isEmpty()) {
            $this->components->info('Nenhum followup candidato sem rascunho.');

            return self::SUCCESS;
        }

        $done = 0;
        $failed = 0;

        foreach ($followups as $followup) {
            if ($dry) {
                $result = $service->generate($followup);

                if ($result === null) {
                    $failed++;
                    $this->line("#{$followup->id}: a IA não gerou rascunho.");

                    continue;
                }

                $done++;
                $this->line("#{$followup->id} (confiança ".($result->confidence ?? '?')."): {$result->message}");

                continue;
            }

            $service->draftAndStore($followup) ? $done++ : $failed++;
        }

        $this->components->info(($dry ? 'Simulação: ' : '')."{$done} rascunho(s), {$failed} sem resultado.");

        return self::SUCCESS;
    }
}
