@php
    $selectedId = $selectedId ?? null;
@endphp

@forelse ($chats as $chat)
    @php
        $last = $chat->latestMessage;
        $name = $chat->display_name ?: ($chat->isGroup() ? 'Grupo sem nome' : ($chat->phone ?: 'Contato sem nome'));
        $preview = trim(preg_replace('/\s+/u', ' ', (string) $last?->body) ?? '');

        if ($preview === '') {
            $preview = \App\Support\WhatsappText::typeLabel($last?->type);
        }

        if ($chat->isGroup() && $last?->direction === 'in' && filled($last->sender_name)) {
            $preview = $last->sender_name.': '.$preview;
        }

        if ($last?->direction === 'out') {
            $preview = 'Você: '.$preview;
        }

        $time = $chat->last_message_at;
        $timeLabel = $time === null
            ? ''
            : ($time->isToday() ? $time->format('H:i') : ($time->isYesterday() ? 'Ontem' : $time->format('d/m')));

        $isSelected = $selectedId !== null && (int) $selectedId === $chat->id;

        $chatUrl = route('atendimento.index', array_filter([
            'chat' => $chat->id,
            'q' => request('q'),
            'store' => request('store'),
        ], fn ($value) => $value !== null && $value !== ''));
    @endphp

    <a href="{{ $chatUrl }}"
        class="inbox-chat-item {{ $isSelected ? 'is-active' : '' }}"
        data-chat-id="{{ $chat->id }}"
        data-chat-url="{{ route('atendimento.chat', $chat) }}"
        data-chat-name="{{ $name }}"
        aria-current="{{ $isSelected ? 'true' : 'false' }}">
        <x-whatsapp-avatar :name="$name" :chat="$chat" size="sm" />

        <span class="min-w-0 flex-1">
            <span class="flex items-baseline justify-between gap-2">
                <span class="truncate text-sm font-semibold text-fg" title="{{ $name }}">{{ $name }}</span>
                <span class="shrink-0 text-[0.64rem] tabular-nums text-muted">{{ $timeLabel }}</span>
            </span>

            <span class="mt-0.5 flex items-center gap-1.5">
                <span class="truncate text-xs leading-snug text-muted" title="{{ $preview }}">{{ $preview }}</span>
            </span>

            <span class="mt-1 flex items-center gap-1.5">
                <span class="badge badge-cool">{{ strtoupper($chat->account->store->code) }}</span>
                @if ($chat->isGroup())
                    <span class="badge badge-info">Grupo</span>
                @elseif ($chat->phone)
                    <span class="truncate text-[0.65rem] text-muted">{{ $chat->phone }}</span>
                @endif
            </span>
        </span>
    </a>
@empty
    <div class="inbox-list-empty">
        <span class="inbox-list-empty-icon">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 19.5 4 21l1.4-4.4A8.4 8.4 0 1 1 8.5 19.5Z" />
            </svg>
        </span>
        <p class="text-sm font-medium text-fg">Nenhuma conversa encontrada</p>
        <p class="mt-1 text-xs leading-relaxed text-muted">
            Assim que o WAHA enviar uma conversa, ela aparece aqui.
        </p>
    </div>
@endforelse
