@php
    $name = $chat->display_name ?: ($chat->isGroup() ? 'Grupo sem nome' : ($chat->phone ?: 'Contato sem nome'));
@endphp

<header class="inbox-chat-header">
    <button type="button" data-inbox-back class="btn btn-ghost h-9 w-9 shrink-0 p-0 lg:hidden"
        title="Voltar para as conversas" aria-label="Voltar para as conversas">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="m15 18-6-6 6-6" />
        </svg>
    </button>

    <button type="button" data-inbox-details-toggle class="inbox-header-toggle"
        title="Ver detalhes do contato" aria-label="Ver detalhes do contato"
        aria-controls="detailsPane" aria-expanded="false">
        <x-whatsapp-avatar :name="$name" :chat="$chat" size="sm" />
    </button>

    <div class="min-w-0 flex-1">
        <div class="flex items-center gap-2">
            <h2 class="truncate text-sm font-semibold text-fg">{{ $name }}</h2>
            <span class="badge badge-cool">{{ strtoupper($chat->account->store->code) }}</span>
            @if ($chat->isGroup())
                <span class="badge badge-info">Grupo</span>
            @endif
            <span class="badge badge-accent hidden sm:inline-flex">Envio manual</span>
        </div>
        <p class="mt-0.5 truncate text-xs text-muted">
            {{ $chat->isGroup() ? 'Grupo do WhatsApp' : ($chat->phone ? '+'.$chat->phone : $chat->jid) }}
        </p>
    </div>

    <a href="{{ route('painel.index', ['search' => $chat->phone ?: $name]) }}" class="btn btn-ghost btn-sm hidden shrink-0 sm:inline-flex">
        Ver no painel
    </a>
</header>
