<?php

namespace App\Jobs\Ai;

use App\Models\AgentRun;
use App\Services\Ai\AssistantService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\Log;
use Throwable;

/** Responde uma pergunta do assistente do painel, na fila própria "agent". */
class RunAssistant implements ShouldQueue
{
    use Dispatchable;
    use InteractsWithQueue;
    use Queueable;
    use SerializesModels;

    public int $tries = 1;

    public int $timeout = 150;

    public function __construct(public readonly int $runId)
    {
        $this->onQueue(config('ai.agent.queue'));
    }

    public function handle(AssistantService $service): void
    {
        $run = AgentRun::query()->with('user')->find($this->runId);

        if ($run === null || $run->status !== 'pending') {
            return;
        }

        $run->update(['status' => 'running']);

        try {
            $service->run($run);
        } catch (Throwable $e) {
            Log::error('assistant: erro inesperado', ['run' => $run->id, 'error' => $e->getMessage()]);
            $run->update(['status' => 'failed', 'error' => 'Erro inesperado ao responder.']);
        }
    }
}
