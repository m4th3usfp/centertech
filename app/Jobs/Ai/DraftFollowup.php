<?php

namespace App\Jobs\Ai;

use App\Models\LeadFollowup;
use App\Services\Ai\FollowupDraftService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/**
 * Gera o rascunho de IA de um followup "candidate". Se a IA falhar, o followup fica como está.
 */
class DraftFollowup implements ShouldBeUnique, ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    // Falha da IA não é exceção (vira "sem rascunho"), então retry do job não faria nada; o controle é por tempo no service.
    public int $tries = 1;

    // Não empilha jobs do mesmo followup enquanto um já está na fila ou rodando.
    public int $uniqueFor = 300;

    public function __construct(public readonly int $followupId) {}

    public function uniqueId(): string
    {
        return (string) $this->followupId;
    }

    public function handle(FollowupDraftService $service): void
    {
        $followup = LeadFollowup::query()->find($this->followupId);

        if ($followup === null) {
            return;
        }

        $service->draftAndStore($followup);
    }
}
