@php
    $priorityBadge = [
        'Alta' => 'badge-hot',
        'Média' => 'badge-warm',
        'Baixa' => 'badge-cool',
    ];
    $priorityIcon = ['Alta' => '🔥', 'Média' => '🟡', 'Baixa' => '⚪'];
@endphp

@if ($search !== '')
    <p class="mb-3 text-xs text-muted">(buscando em todos os dias, não só {{ $date->format('d/m') }})</p>
@endif

<div class="mb-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
    @forelse ($summary as $loja => $counts)
        <div class="surface flex flex-col gap-1 p-4">
            <div class="text-[0.68rem] font-semibold uppercase tracking-[0.16em] text-accent-strong">{{ $loja }}</div>
            <div class="mt-1 flex items-baseline gap-2 text-sm text-muted">
                <span class="font-display text-2xl font-semibold text-fg">{{ $counts['recebidas'] }}</span> recebidas
                <span class="text-line-strong">·</span>
                <span class="font-display text-2xl font-semibold text-fg">{{ $counts['enviadas'] }}</span> enviadas
            </div>
        </div>
    @empty
        <p class="text-sm text-muted">Nenhuma mensagem individual nesse dia.</p>
    @endforelse
</div>

@if ($messages->isEmpty())
    <div class="surface flex flex-col items-center justify-center gap-3 border-dashed px-6 py-14 text-center">
        <span class="flex h-12 w-12 items-center justify-center rounded-2xl border border-line bg-surface-2 text-muted">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h.01M12 12h.01M16 12h.01M21 12c0 4.418-4.03 8-9 8a9.86 9.86 0 0 1-4-.84L3 20l1.3-3.9A7.9 7.9 0 0 1 3 12c0-4.418 4.03-8 9-8s9 3.582 9 8Z" />
            </svg>
        </span>
        <p class="text-sm text-muted">Nenhuma mensagem nesse dia.</p>
    </div>
@else
    <div class="rtable-wrap overflow-x-auto">
        <table class="rtable min-w-full">
            <thead>
                <tr>
                    <th>Hora</th>
                    <th>Loja</th>
                    <th>Contato</th>
                    <th>Direção</th>
                    <th>Mensagem</th>
                    @if ($canDecide)
                        <th><div class="ml-auto text-center" style="width: 7rem">Ações</div></th>
                    @endif
                </tr>
            </thead>
            <tbody>
                @foreach ($conversations as $i => $conversation)
                    @php
                        $chat = $conversation['chat'];
                        $last = $conversation['messages']->last();
                    @endphp
                    <tr>
                        <td class="whitespace-nowrap text-muted">{{ $conversation['last_sent_at']->format('H:i') }}</td>
                        <td class="whitespace-nowrap font-semibold text-fg">{{ $conversation['store']->code }}</td>
                        <td class="whitespace-nowrap" data-label="Contato">
                            <div class="text-fg">{{ $chat->display_name ?: '(sem nome)' }}</div>
                            <div class="text-xs text-muted">{{ $chat->phone ?? $chat->chat_key }}</div>
                            @if ($chat->phone)
                                <button type="button" data-copy-link="https://web.whatsapp.com/send?phone={{ $chat->phone }}" data-store="{{ $conversation['store']->code }}"
                                    data-tooltip="Copia o link do WhatsApp — cole na janela do Chrome da loja {{ $conversation['store']->code }}."
                                    class="badge badge-go mt-1.5 transition-colors hover:bg-success/20">
                                    💬 Copiar link ({{ $conversation['store']->code }})
                                </button>
                            @else
                                <span data-tooltip="O WhatsApp não mandou o telefone real desse contato (ID de privacidade)." class="mt-1 inline-block text-xs text-muted">
                                    Sem telefone
                                </span>
                            @endif
                            <div class="mt-1.5">
                                <span class="badge {{ $priorityBadge[$conversation['priority_label']] }}"
                                    @if ($conversation['priority_reason']) data-tooltip="{{ $conversation['priority_reason'] }}" @endif>
                                    #{{ $i + 1 }} {{ $priorityIcon[$conversation['priority_label']] }} {{ $conversation['priority_label'] }} · {{ $conversation['score'] }}
                                </span>
                            </div>
                        </td>
                        <td class="whitespace-nowrap" data-label="Direção">
                            <span class="badge badge-warm">{{ $conversation['recebidas'] }} recebidas</span>
                            <span class="badge badge-go mt-1 block w-fit">{{ $conversation['enviadas'] }} enviadas</span>
                        </td>
                        <td class="max-w-md text-fg/90" data-label="Mensagem">
                            <details>
                                <summary class="cursor-pointer select-none">
                                    <span class="text-muted">({{ $conversation['messages']->count() }})</span>
                                    {{ $last->body !== '' ? $last->body : '(' . $last->type . ', sem texto)' }}
                                </summary>
                                <ul class="mt-2 space-y-3.5 border-l-2 border-line pl-3">
                                    @foreach ($conversation['messages'] as $message)
                                        <li>
                                            <span class="text-xs text-muted">{{ $message->sent_at->format('H:i') }}</span>
                                            @if ($message->direction === 'in')
                                                <span class="badge badge-warm px-1.5 py-0 text-[10px]">Recebida</span>
                                            @else
                                                <span class="badge badge-go px-1.5 py-0 text-[10px]">Enviada</span>
                                            @endif
                                            {{ $message->body !== '' ? $message->body : '(' . $message->type . ', sem texto)' }}
                                        </li>
                                    @endforeach
                                </ul>
                            </details>
                        </td>
                        @if ($canDecide)
                            <td>
                                @if ($conversation['lead'])
                                    @include('painel.partials.lead-actions', ['lead' => $conversation['lead'], 'canDecide' => $canDecide, 'ajax' => false])
                                @else
                                    <form method="POST" action="{{ route('painel.chats.ignore', $chat) }}" class="js-confirm-delete">
                                        @csrf
                                        <button data-tooltip="Marca esse contato pra nunca mais virar lead e some do relatório." class="btn btn-sm btn-danger w-full">Deletar</button>
                                    </form>
                                @endif
                            </td>
                        @endif
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
