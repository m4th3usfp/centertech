<?php

namespace App\Http\Controllers\Painel;

use App\Http\Controllers\Controller;
use App\Jobs\Ai\RunAssistant;
use App\Models\AgentConversation;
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

    /**
     * Conversa ativa do drawer (a mais recente do usuário). Carregada sob demanda na primeira
     * abertura do painel, para não rodar consulta em toda página do CRM.
     */
    public function conversation(Request $request): JsonResponse
    {
        $conversation = AgentConversation::query()
            ->where('user_id', $request->user()->id)
            ->orderByDesc('id')
            ->first();

        $runs = $conversation === null
            ? collect()
            : AgentRun::query()
                ->where('conversation_id', $conversation->id)
                ->where('user_id', $request->user()->id)
                ->orderBy('id')
                ->limit(200)
                ->get();

        return response()->json([
            'conversation_id' => $conversation?->id,
            'messages' => $runs->map(fn (AgentRun $run) => [
                'id' => $run->id,
                'question' => $run->question,
                'answer' => $run->answer,
                'error' => $run->error,
                'status' => $run->status,
                'created_at' => $run->created_at?->toIso8601String(),
                'url' => route('painel.assistente.show', $run),
            ])->values(),
        ]);
    }

    /** Pergunta enviada pelo drawer: devolve JSON para a tela acompanhar o andamento. */
    public function askDrawer(Request $request, AssistantService $assistant): JsonResponse
    {
        if (! $assistant->enabled()) {
            return response()->json(['message' => 'O assistente está desligado neste servidor (falta configurar o provedor e a chave da API).'], 409);
        }

        $data = $request->validate([
            'question' => ['required', 'string', 'min:3', 'max:2000'],
            'conversation_id' => ['nullable', 'integer'],
        ]);

        $recent = AgentRun::query()->where('user_id', $request->user()->id)->where('created_at', '>', now()->subHour())->count();

        if ($recent >= config('ai.agent.runs_per_hour')) {
            return response()->json(['message' => 'Limite de perguntas por hora atingido. Tente mais tarde.'], 429);
        }

        $conversation = null;

        if (! empty($data['conversation_id'])) {
            $conversation = AgentConversation::query()
                ->where('user_id', $request->user()->id)
                ->find($data['conversation_id']);
        }

        if ($conversation === null) {
            $conversation = AgentConversation::create([
                'user_id' => $request->user()->id,
                'title' => mb_substr($data['question'], 0, 80),
            ]);
        } else {
            $conversation->touch();
        }

        $run = AgentRun::create([
            'user_id' => $request->user()->id,
            'conversation_id' => $conversation->id,
            'question' => $data['question'],
            'status' => 'pending',
        ]);

        RunAssistant::dispatch($run->id);

        return response()->json([
            'conversation_id' => $conversation->id,
            'run' => [
                'id' => $run->id,
                'status' => $run->status,
                'url' => route('painel.assistente.show', $run),
            ],
        ], 201);
    }

    /** "Nova conversa" no drawer: descarta as conversas vazias e começa outra. */
    public function newConversation(Request $request): JsonResponse
    {
        AgentConversation::query()
            ->where('user_id', $request->user()->id)
            ->whereDoesntHave('runs')
            ->delete();

        $conversation = AgentConversation::create(['user_id' => $request->user()->id]);

        return response()->json(['conversation_id' => $conversation->id, 'messages' => []]);
    }
}
