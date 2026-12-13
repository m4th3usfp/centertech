@extends('layouts.app')

@section('title', 'Atendimento')

@push('scripts')
    @vite('resources/js/atendimento.js')
@endpush

@section('content')
    @php
        $selectedChatId = $selectedChat?->id;
        $lastDay = $messages->last()?->sent_at?->toDateString() ?? '';
    @endphp

    <div class="mb-4 flex flex-wrap items-end justify-between gap-3">
        <div>
            <span class="eyebrow">Atendimento</span>
            <h1 class="display-title mt-1 text-3xl sm:text-4xl">Conversas</h1>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <span class="badge badge-accent">Envio manual</span>
            <span class="hidden text-xs text-muted sm:inline">Mensagens recebidas via WAHA</span>
        </div>
    </div>

    <div id="inboxApp"
        class="inbox-shell {{ $chatIsExplicit ? 'is-chat-open' : '' }}"
        data-selected-chat="{{ $selectedChatId }}"
        data-latest-message-id="{{ $latestMessageId }}"
        data-list-url="{{ route('atendimento.list') }}"
        data-messages-url-template="{{ route('atendimento.messages', ['chat' => '__CHAT__']) }}"
        data-poll-ms="5000">
        <aside class="inbox-list-pane" aria-label="Lista de conversas">
            <div class="inbox-list-header">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 class="text-sm font-semibold text-fg">Conversas</h2>
                        <p class="text-xs text-muted">
                            <span id="chatCount">{{ $chats->count() }}</span>
                            {{ $chats->count() === 1 ? 'conversa' : 'conversas' }}
                        </p>
                    </div>

                    <button type="button" id="inboxRefresh" class="btn btn-ghost h-8 w-8 p-0" title="Atualizar agora"
                        aria-label="Atualizar conversas">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M20 11a8 8 0 1 0-2.34 5.66M20 5v6h-6" />
                        </svg>
                    </button>
                </div>

                <div class="relative mt-3">
                    <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted"
                        viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" />
                    </svg>
                    <input type="search" id="inboxSearch" value="{{ $search }}" placeholder="Buscar conversa"
                        class="input py-2 pl-9 text-sm" autocomplete="off" aria-label="Buscar conversa">
                </div>

                @if ($stores->isNotEmpty())
                    <form method="GET" action="{{ route('atendimento.index') }}" class="mt-2">
                        @if ($search !== '')
                            <input type="hidden" name="q" value="{{ $search }}">
                        @endif
                        <select name="store" onchange="this.form.submit()" class="select py-1.5 text-xs"
                            aria-label="Filtrar por loja">
                            <option value="">Todas as lojas</option>
                            @foreach ($stores as $store)
                                <option value="{{ $store->id }}" @selected((string) $selectedStore === (string) $store->id)>
                                    {{ $store->code }}
                                </option>
                            @endforeach
                        </select>
                    </form>
                @endif

                <p class="mt-2 text-[0.68rem] leading-relaxed text-muted">
                    Recebendo payloads e exibindo o histórico. Nada é enviado automaticamente.
                </p>
            </div>

            <div id="chatList" class="inbox-scroll">
                @include('atendimento.partials.chat-list', ['chats' => $chats, 'selectedId' => $selectedChatId])
            </div>
        </aside>

        <section class="inbox-thread-pane" aria-label="Conversa">
            <div id="chatHeader">
                @if ($selectedChat)
                    @include('atendimento.partials.chat-header', ['chat' => $selectedChat])
                @endif
            </div>

            <div id="threadBody" class="inbox-thread-body">
                @if ($selectedChat)
                    @include('atendimento.partials.chat-thread', ['chat' => $selectedChat, 'messages' => $messages])
                @else
                    <div class="inbox-no-chat">
                        <span class="inbox-no-chat-icon">
                            <svg class="h-7 w-7" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 19.5 4 21l1.4-4.4A8.4 8.4 0 1 1 8.5 19.5Z" />
                            </svg>
                        </span>
                        <h2 class="display-title text-2xl">Escolha uma conversa</h2>
                        <p class="mt-2 max-w-sm text-sm leading-relaxed text-muted">
                            As mensagens que chegam pelo payload do WhatsApp aparecem aqui. Selecione um contato
                            na lista para ler o histórico completo.
                        </p>
                    </div>
                @endif
            </div>

            <button type="button" id="newMessagesButton" class="inbox-new-messages hidden" aria-label="Ir para as novas mensagens">
                Novas mensagens
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="m6 9 6 6 6-6" />
                </svg>
            </button>

            <div id="inboxComposer" class="inbox-composer {{ $selectedChat ? '' : 'hidden' }}">
                <form id="inboxSendForm" method="post" action="{{ $selectedChat ? route('atendimento.messages.store', $selectedChat) : '#' }}" enctype="multipart/form-data">
                    @csrf
                    <div class="flex items-end gap-2">
                        <label for="inboxMediaInput" class="btn shrink-0 p-0 h-10 w-10" title="Anexar arquivo" aria-label="Anexar arquivo">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m18.375 12.739-7.693 7.693a4.5 4.5 0 0 1-6.364-6.364l10.94-10.94A3 3 0 1 1 19.5 7.372L8.552 18.32m.009-.01-.01.01m5.699-9.941-7.81 7.81a1.5 1.5 0 0 0 2.122 2.122l7.81-7.81a1.5 1.5 0 0 0-2.122-2.122Z" />
                            </svg>
                        </label>
                        <input id="inboxMediaInput" type="file" name="media" class="hidden">
                        <textarea id="inboxMessageText" name="text" rows="2" maxlength="4096" class="input flex-1 resize-none py-2.5 text-sm" placeholder="Digite uma mensagem..." aria-label="Digite uma mensagem"></textarea>
                        <button id="inboxSendButton" type="submit" class="btn btn-accent h-10 w-10 shrink-0 p-0" disabled aria-label="Enviar mensagem">
                            <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                                <path stroke-linecap="round" stroke-linejoin="round" d="m4 4 16 8-16 8 3.5-8L4 4Z" />
                            </svg>
                        </button>
                    </div>
                    <div id="inboxAttachmentRow" class="mt-2 hidden items-center justify-between gap-2">
                        <span id="inboxAttachmentName" class="min-w-0 truncate text-xs text-muted"></span>
                        <button id="inboxAttachmentClear" type="button" class="shrink-0 text-xs font-semibold" style="color: var(--c-danger)">Remover anexo</button>
                    </div>
                    <p id="inboxSendError" class="mt-2 hidden text-xs font-medium" style="color: var(--c-danger)" role="alert"></p>
                    <p class="mt-1 text-[0.68rem] text-muted">Enter envia · Shift+Enter quebra a linha · anexo até 16 MB</p>
                </form>
            </div>
        </section>

        <aside id="detailsPane" class="inbox-details-pane" aria-label="Detalhes do contato">
            @if ($selectedChat)
                @include('atendimento.partials.chat-details', ['chat' => $selectedChat])
            @else
                <div class="inbox-details-empty">
                    <p class="text-sm text-muted">Selecione uma conversa para ver os detalhes.</p>
                </div>
            @endif
        </aside>
    </div>
@endsection
