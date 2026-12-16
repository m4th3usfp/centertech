@extends('layouts.app')

@section('title', 'Assistente')

@section('header-actions')
    <a href="{{ route('painel.index') }}" class="btn btn-ghost btn-sm">&larr; Leads</a>
@endsection

@section('content')
<x-page-header eyebrow="IA" title="Assistente"
    subtitle="Pergunte sobre leads, conversas, ofertas e o Instagram das lojas. Ele só lê os dados e pode propor um rascunho de mensagem, que fica esperando a sua aprovação na aba Reconectar. Nunca envia nada a clientes."
    class="mb-7" />

@if (! $enabled)
    <div class="surface mb-4 border-warm/40 px-4 py-3 text-sm">O assistente está desligado neste servidor (falta configurar o provedor e a chave da API).</div>
@endif
@if (session('status')) <div class="surface mb-4 border-success/40 px-4 py-3 text-sm">{{ session('status') }}</div> @endif
@if (session('error') || $errors->any())
    <div class="surface mb-4 border-danger/40 px-4 py-3 text-sm">{{ session('error') ?? $errors->first() }}</div>
@endif

<form method="POST" action="{{ route('painel.assistente.ask') }}" class="surface mb-6 flex flex-col gap-3 p-4 sm:flex-row">
    @csrf
    <input name="question" class="input flex-1" maxlength="500" required value="{{ old('question') }}"
        placeholder='Ex.: quem perguntou do iPhone 16 Pro Max e ainda não foi respondido?'>
    <button class="btn btn-accent" @disabled(! $enabled)>Perguntar</button>
</form>

<div class="space-y-3">
    @forelse ($runs as $run)
        <div class="surface p-4 assistant-run" data-url="{{ route('painel.assistente.show', $run) }}" data-status="{{ $run->status }}">
            <p class="text-xs text-muted">{{ $run->created_at->format('d/m H:i') }}</p>
            <p class="mt-1 font-semibold">{{ $run->question }}</p>
            <p class="answer mt-2 whitespace-pre-wrap break-words text-sm">
                @if ($run->status === 'done') {{ $run->answer }}
                @elseif ($run->status === 'failed') <span class="text-danger">{{ $run->error }}</span>
                @else <span class="text-muted">Pensando…</span> @endif
            </p>
        </div>
    @empty
        <div class="surface border-dashed px-6 py-12 text-center text-sm text-muted">Nenhuma pergunta ainda.</div>
    @endforelse
</div>

<script>
    // Consulta o andamento das perguntas que ainda estão rodando.
    (function () {
        const pending = [...document.querySelectorAll('.assistant-run')].filter(el => ['pending', 'running'].includes(el.dataset.status));
        if (!pending.length) return;
        const timer = setInterval(async () => {
            let open = 0;
            for (const el of pending) {
                if (!['pending', 'running'].includes(el.dataset.status)) continue;
                try {
                    const data = await (await fetch(el.dataset.url, { headers: { 'Accept': 'application/json' } })).json();
                    el.dataset.status = data.status;
                    if (data.status === 'done') el.querySelector('.answer').textContent = data.answer;
                    if (data.status === 'failed') el.querySelector('.answer').textContent = data.error || 'Falhou.';
                } catch (e) {}
                if (['pending', 'running'].includes(el.dataset.status)) open++;
            }
            if (!open) clearInterval(timer);
        }, 3000);
    })();
</script>
@endsection
