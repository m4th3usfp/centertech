@php
    $name = $chat->display_name ?: ($chat->isGroup() ? 'Grupo sem nome' : ($chat->phone ?: 'Contato sem nome'));
    $lead = $chat->lead;

    $leadTab = 'reconnect';

    if ($lead !== null) {
        if ($lead->status === 'won') {
            $leadTab = 'won';
        } elseif ($lead->status === 'lost') {
            $leadTab = 'lost';
        } elseif ($lead->followups->contains('status', 'approved')) {
            $leadTab = 'ongoing';
        } elseif ($lead->followups->contains('status', 'dismissed')) {
            $leadTab = 'separated';
        }
    }

    $statusLabel = match ($lead?->status) {
        'won' => 'Comprou',
        'lost' => 'Perdeu',
        'open' => 'Em aberto',
        default => null,
    };

    $statusClass = match ($lead?->status) {
        'won' => 'badge-go',
        'lost' => 'badge-hot',
        default => 'badge-info',
    };
@endphp

<div class="inbox-details">
    <div class="flex flex-col items-center text-center">
        <x-whatsapp-avatar :name="$name" :chat="$chat" size="lg" />
        <h2 class="mt-3 max-w-full truncate text-base font-semibold text-fg">{{ $name }}</h2>
        <p class="mt-1 text-xs text-muted">{{ $chat->isGroup() ? 'Grupo do WhatsApp' : ($chat->phone ? '+'.$chat->phone : $chat->jid) }}</p>
        <div class="mt-2 flex flex-wrap items-center justify-center gap-1.5">
            <span class="badge badge-cool">{{ strtoupper($chat->account->store->code) }}</span>
            @if ($chat->isGroup())
                <span class="badge badge-info">Grupo</span>
            @endif
            <span class="badge badge-accent">Envio manual</span>
        </div>
    </div>

    <div class="mt-5 space-y-2.5 text-sm">
        <div class="inbox-detail-row">
            <span>Loja</span>
            <strong>{{ $chat->account->store->name }}</strong>
        </div>
        <div class="inbox-detail-row">
            <span>Tipo</span>
            <strong>{{ $chat->kind === 'group' ? 'Grupo' : 'Conversa individual' }}</strong>
        </div>
        <div class="inbox-detail-row">
            <span>Última mensagem</span>
            <strong>{{ $chat->last_message_at?->format('d/m/Y H:i') ?? '—' }}</strong>
        </div>
        <div class="inbox-detail-row">
            <span>Conta</span>
            <strong class="truncate">{{ $chat->account->label }}</strong>
        </div>
    </div>

    @if ($lead !== null)
        <div class="surface-soft mt-5 p-3">
            <div class="flex items-center justify-between gap-2">
                <span class="eyebrow">Lead vinculado</span>
                <span class="badge {{ $statusClass }}">{{ $statusLabel }}</span>
            </div>

            <div class="mt-3 space-y-2 text-xs">
                <div class="inbox-detail-row">
                    <span>Cliente</span>
                    <strong class="truncate">{{ $lead->customer?->name ?? $name }}</strong>
                </div>
                <div class="inbox-detail-row">
                    <span>Produto</span>
                    <strong class="truncate">{{ $lead->product_interest ?: '—' }}</strong>
                </div>
                <div class="inbox-detail-row">
                    <span>Orçamento</span>
                    <strong>{{ $lead->quoted_amount !== null ? 'R$ '.number_format((float) $lead->quoted_amount, 2, ',', '.') : '—' }}</strong>
                </div>
                <div class="inbox-detail-row">
                    <span>Categoria</span>
                    <strong>{{ $lead->product_category === 'celular' ? 'Celular' : ($lead->product_category === 'peca' ? 'Peças' : '—') }}</strong>
                </div>
            </div>
        </div>
    @else
        <div class="surface-soft mt-5 p-3">
            <p class="text-xs leading-relaxed text-muted">
                Esta conversa ainda não tem um lead vinculado. As mensagens continuam disponíveis no histórico.
            </p>
        </div>
    @endif

    <a href="{{ route('painel.index', ['tab' => $leadTab, 'search' => $chat->phone ?: $name]) }}"
        class="btn btn-ghost mt-4 w-full">
        Abrir no painel
    </a>
</div>
