<?php

namespace App\Services\Ai;

use App\Models\LeadFollowup;
use Illuminate\Support\Facades\Cache;

/**
 * Escolhe o motor (config ai.driver), monta o contexto e grava o rascunho.
 * Nunca envia mensagem: só preenche suggested_message e passa candidate -> draft_ready.
 */
class FollowupDraftService
{
    public function enabled(): bool
    {
        return $this->driver() !== null;
    }

    /**
     * @return DraftResult|null null = sem driver, sem contexto ou a IA não conseguiu
     */
    public function generate(LeadFollowup $followup): ?DraftResult
    {
        $drafter = $this->driver();

        if ($drafter === null) {
            return null;
        }

        $lead = $followup->lead()->with(['customer', 'store', 'chat'])->first();

        if ($lead === null || $lead->chat === null) {
            return null;
        }

        $messages = $lead->chat->messages()
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->limit((int) config('ai.max_messages'))
            ->get()
            ->reverse()
            ->values();

        if ($messages->isEmpty()) {
            return null;
        }

        return $drafter->draft($lead, $followup, $messages);
    }

    /** Gera e grava. Idempotente: não mexe em sugestão que já tem texto ou já saiu de "candidate". */
    public function draftAndStore(LeadFollowup $followup, bool $force = false): bool
    {
        $followup->refresh();

        // Com $force dá para refazer um rascunho já pronto; followup decidido (aprovado, descartado, enviado) nunca.
        $editable = $force ? ['candidate', 'draft_ready'] : ['candidate'];

        if (! in_array($followup->status, $editable, true) || (! $force && filled($followup->suggested_message))) {
            return false;
        }

        // Quem falhou (erro, recusa, JSON inválido) não é tentado de novo por um tempo: evita gastar API
        // a cada rodada de detecção com o mesmo followup.
        if (! $force && ! Cache::add("ai-draft:tried:{$followup->id}", 1, now()->addMinutes((int) config('ai.retry_after_minutes')))) {
            return false;
        }

        $result = $this->generate($followup);

        if ($result === null) {
            return false;
        }

        // Update condicional: a chamada à IA demora, e se alguém aprovou/descartou nesse meio-tempo
        // o status dessa pessoa vale mais que o rascunho.
        $query = LeadFollowup::query()->whereKey($followup->id)->whereIn('status', $editable);

        if (! $force) {
            $query->whereNull('suggested_message');
        }

        return $query->update([
            'suggested_message' => $result->message,
            'suggested_by' => 'ai',
            'confidence' => $result->confidence,
            'status' => 'draft_ready',
        ]) > 0;
    }

    private function driver(): ?FollowupDrafter
    {
        return match (config('ai.driver')) {
            'claude' => app(ClaudeDrafter::class),
            default => null,
        };
    }
}
