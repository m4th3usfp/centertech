<?php

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Jobs\Ai\RunAssistant;
use App\Models\AgentRun;
use App\Services\Ai\AssistantService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AssistantController extends Controller
{
    public function index(Request $request, AssistantService $assistant): View
    {
        return view('painel.assistente', [
            'enabled' => $assistant->enabled(),
            'runs' => AgentRun::query()->where('user_id', $request->user()->id)->latest()->limit(20)->get(),
        ]);
    }

    public function ask(Request $request, AssistantService $assistant): RedirectResponse
    {
        if (! $assistant->enabled()) {
            return back()->with('error', 'O assistente está desligado (falta configurar o provedor e a chave da API).');
        }

        $data = $request->validate(['question' => ['required', 'string', 'min:3', 'max:500']]);

        $recent = AgentRun::query()->where('user_id', $request->user()->id)->where('created_at', '>', now()->subHour())->count();

        if ($recent >= config('ai.agent.runs_per_hour')) {
            return back()->with('error', 'Limite de perguntas por hora atingido. Tente mais tarde.')->withInput();
        }

        $run = AgentRun::create(['user_id' => $request->user()->id, 'question' => $data['question']]);
        RunAssistant::dispatch($run->id);

        return back()->with('status', 'Pergunta enviada. A resposta aparece abaixo em instantes.');
    }

    public function show(Request $request, AgentRun $run): JsonResponse
    {
        abort_unless($run->user_id === $request->user()->id, 403);

        return response()->json(['status' => $run->status, 'answer' => $run->answer, 'error' => $run->error]);
    }
}
