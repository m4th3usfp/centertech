@php
    $lastDay = null;
    $lastMessageDay = $messages->last()?->sent_at?->toDateString() ?? '';
@endphp

<div id="threadScroll" class="inbox-thread-scroll inbox-scroll" data-last-day="{{ $lastMessageDay }}">
    @if ($messages->isEmpty())
        <div class="inbox-thread-empty">
            <span class="inbox-no-chat-icon">
                <svg class="h-6 w-6" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.5" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 19.5 4 21l1.4-4.4A8.4 8.4 0 1 1 8.5 19.5Z" />
                </svg>
            </span>
            <p class="mt-3 text-sm font-medium text-fg">Nenhuma mensagem recebida ainda</p>
            <p class="mt-1 max-w-xs text-center text-xs leading-relaxed text-muted">
                Quando o WAHA enviar um payload para esta conversa, a mensagem aparece aqui automaticamente.
            </p>
        </div>
    @else
        @foreach ($messages as $message)
            @php
                $day = $message->sent_at->toDateString();
            @endphp

            @if ($day !== $lastDay)
                <div class="inbox-day-divider" data-day="{{ $day }}">
                    <span>{{ \App\Support\WhatsappText::dayLabel($message->sent_at) }}</span>
                </div>
                @php $lastDay = $day; @endphp
            @endif

            @include('atendimento.partials.message', ['message' => $message, 'chat' => $chat])
        @endforeach
    @endif
</div>
