@extends('layouts.app')

@section('title', 'Clientes de boleto')

@section('content')
<x-page-header eyebrow="Clientes" title="Boletos"
    subtitle="{{ $clients->count() }} {{ $clients->count() === 1 ? 'cliente falou' : 'clientes falaram' }} de boleto — o histórico fica sempre aqui."
    class="mb-7">
    <x-slot name="actions">
        {{-- Volta para onde a pessoa estava (sem recarregar) se veio de outra página do CRM; senão vai pro Painel. --}}
        <a href="{{ route('painel.index') }}" id="boletoBack"
            onclick="try { if (history.length > 1 && document.referrer && new URL(document.referrer).origin === location.origin) { event.preventDefault(); history.back(); } } catch (e) {}"
            class="btn btn-ghost btn-sm">&larr; Voltar</a>
    </x-slot>
</x-page-header>

@if ($clients->isEmpty())
    <div class="surface flex flex-col items-center justify-center gap-3 border-dashed px-6 py-14 text-center">
        <span class="flex h-12 w-12 items-center justify-center rounded-2xl border border-line bg-surface-2 text-muted">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M9 14.25h6m-6-3h6m-8.25 7.5h10.5A2.25 2.25 0 0 0 19.5 16.5V6.75A2.25 2.25 0 0 0 17.25 4.5H6.75A2.25 2.25 0 0 0 4.5 6.75v9.75a2.25 2.25 0 0 0 2.25 2.25Z" />
            </svg>
        </span>
        <p class="text-sm text-muted">Nenhum cliente falou de boleto ainda.</p>
    </div>
@else
    <div class="space-y-3" id="boletoList" data-latest-id="{{ $latestId }}">
        @foreach ($clients as $client)
            @php
                $chat = $client['chat'];
                $last = $client['last_message'];
                $name = $chat->display_name ?: ($chat->phone ?: 'Sem nome');
                $search = $chat->phone ?: $chat->display_name;
            @endphp
            <div class="boleto-card surface p-4 transition-transform duration-200 hover:-translate-y-0.5"
                data-max-id="{{ $client['max_id'] }}">
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <div class="flex flex-wrap items-center gap-2">
                        <span class="font-display text-lg font-semibold text-fg">{{ $name }}</span>
                        <span class="boleto-new hidden badge badge-warm">novo</span>
                        <span class="badge badge-accent">{{ $client['store']->code }}</span>
                        @if ($chat->phone)
                            <span class="text-xs text-muted">{{ $chat->phone }}</span>
                        @endif
                    </div>
                    <span class="text-xs text-muted">
                        {{ $client['mentions'] }} {{ $client['mentions'] === 1 ? 'mensagem' : 'mensagens' }} · última em {{ $last->sent_at->format('d/m/Y H:i') }}
                    </span>
                </div>
                <p class="mt-3 break-words rounded-xl border border-line bg-surface-2 px-3 py-2.5 text-sm text-fg/90">“{{ \Illuminate\Support\Str::limit($last->body, 220) }}”</p>
                @if ($search)
                    <a href="{{ route('painel.report', ['search' => $search]) }}" class="btn btn-ghost btn-sm mt-3">
                        Ver conversa
                    </a>
                @endif
            </div>
        @endforeach
    </div>
@endif

<script>
    (function () {
        const list = document.getElementById('boletoList');
        const latest = list ? parseInt(list.dataset.latestId, 10) || 0 : 0;
        let seen = 0;

        try { seen = parseInt(localStorage.getItem('boleto_seen_id'), 10) || 0; } catch (e) {}

        // Destaca o que chegou depois da última vez que este navegador viu o aviso.
        document.querySelectorAll('.boleto-card').forEach(function (card) {
            if (seen > 0 && parseInt(card.dataset.maxId, 10) > seen) {
                card.querySelector('.boleto-new')?.classList.remove('hidden');
            }
        });

        // Abrir esta página conta como "visto".
        try { if (latest > seen) localStorage.setItem('boleto_seen_id', String(latest)); } catch (e) {}
    })();
</script>
@endsection
