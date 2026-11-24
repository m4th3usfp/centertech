<?php

namespace App\Services\Ai;

use App\Models\Lead;
use App\Models\LeadFollowup;
use App\Models\WhatsappMessage;
use Illuminate\Support\Collection;

/**
 * Motor de IA que escreve o rascunho de uma reabordagem. Devolve null quando não consegue
 * (erro, timeout, recusa, resposta inválida): nesse caso o followup continua "candidate".
 */
interface FollowupDrafter
{
    /**
     * @param  Collection<int, WhatsappMessage>  $messages  mais antigas primeiro
     */
    public function draft(Lead $lead, LeadFollowup $followup, Collection $messages): ?DraftResult;
}
