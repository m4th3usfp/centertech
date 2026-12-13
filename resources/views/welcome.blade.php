@extends('layouts.app')

@section('title', 'Bem-vindo')

@section('content')
<div class="animate-rise grid items-center gap-12 py-4 lg:grid-cols-[1.05fr_0.95fr] lg:py-14">
    <div>
        <span class="eyebrow">
            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M12 2.5 21.5 12 12 21.5 2.5 12 12 2.5Z" stroke="currentColor" stroke-width="1.6" />
                <path d="M12 7.2 16.8 12 12 16.8 7.2 12 12 7.2Z" fill="currentColor" opacity=".55" />
            </svg>
            CRM WhatsApp
        </span>

        <h1 class="display-title mt-4 text-5xl leading-[1.02] sm:text-6xl">
            Cada lead<br>no tempo certo.
        </h1>

        <p class="mt-6 max-w-md text-base leading-relaxed text-muted">
            O painel da Center Tech para acompanhar conversas, priorizar quem está perto de comprar
            e fechar negócio sem deixar ninguém para trás.
        </p>

        <div class="hairline-accent mt-7"></div>

        <div class="mt-8 flex flex-wrap items-center gap-3">
            @auth
                <a href="{{ route('painel.index') }}" class="btn btn-accent px-5 py-2.5">Ir para o painel</a>
            @else
                <a href="{{ route('login') }}" class="btn btn-accent px-5 py-2.5">Entrar no CRM</a>
            @endauth
        </div>
    </div>

    <div class="relative mx-auto w-full max-w-sm">
        <div class="pointer-events-none absolute -inset-6 rounded-[2rem] border border-accent/25" aria-hidden="true"></div>
        <div class="pointer-events-none absolute -inset-12 rounded-[2.5rem] border border-accent/10" aria-hidden="true"></div>

        <div class="surface relative overflow-hidden p-5">
            <div class="flex items-center justify-between gap-3">
                <div>
                    <p class="text-[0.65rem] font-semibold uppercase tracking-[0.18em] text-accent-strong">Painel</p>
                    <p class="font-display text-xl font-semibold text-fg">Leads do dia</p>
                </div>
                <span class="badge badge-go">ao vivo</span>
            </div>

            <div class="mt-4 space-y-2.5">
                <div class="surface-soft flex items-center justify-between gap-3 p-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-fg">Ana Souza</p>
                        <p class="truncate text-xs text-muted">iPhone 13 · orçamento enviado</p>
                    </div>
                    <span class="badge badge-hot">🔥 Alta</span>
                </div>
                <div class="surface-soft flex items-center justify-between gap-3 p-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-fg">Bruno Lima</p>
                        <p class="truncate text-xs text-muted">Peça · tela trincada</p>
                    </div>
                    <span class="badge badge-warm">🟡 Média</span>
                </div>
                <div class="surface-soft flex items-center justify-between gap-3 p-3">
                    <div class="min-w-0">
                        <p class="truncate text-sm font-semibold text-fg">Carla Dias</p>
                        <p class="truncate text-xs text-muted">Só perguntou o horário</p>
                    </div>
                    <span class="badge badge-cool">⚪ Baixa</span>
                </div>
            </div>

            <div class="mt-4 flex items-center gap-2">
                <span class="h-1.5 flex-1 rounded-full bg-accent"></span>
                <span class="h-1.5 flex-1 rounded-full bg-accent/40"></span>
                <span class="h-1.5 flex-1 rounded-full bg-line"></span>
            </div>
        </div>
    </div>
</div>
@endsection
