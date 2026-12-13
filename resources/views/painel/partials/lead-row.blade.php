@php
    $statusBadge = [
        'open' => 'badge-warm',
        'won' => 'badge-go',
        'lost' => 'badge-cool',
    ];
    $statusLabel = [
        'open' => 'Em aberto',
        'won' => 'Vendido',
        'lost' => 'Perdido',
    ];
    $reasonLabel = [
        'customer_unanswered' => 'Cliente sem resposta',
        'customer_silent' => 'Cliente sumiu',
        'purchase' => 'Pós-venda',
    ];
    $followup = $lead->followups->first();

    $priorityScorer = app(\App\Services\Leads\LeadPriorityScorer::class);
    $priorityScore = $lead->status === 'open' ? $priorityScorer->score($lead) : null;
    $priorityLabel = $priorityScore === null ? null : $priorityScorer->label($priorityScore);
    $priorityReason = $priorityScore === null ? null : $priorityScorer->reason($lead);
    $priorityBadge = [
        'Alta' => 'badge-hot',
        'Média' => 'badge-warm',
        'Baixa' => 'badge-cool',
    ];
    $priorityIcon = ['Alta' => '🔥', 'Média' => '🟡', 'Baixa' => '⚪'];

    $categoryLabel = ['celular' => '📱 Celular', 'peca' => '🔧 Peça'];
@endphp
<tr class="align-top lead-row" data-lead-row="{{ $lead->id }}">
    <td class="px-4 py-3.5">
        <div class="font-semibold text-fg">{{ $lead->customer->name ?: '(sem nome)' }}</div>
        <div class="mt-0.5 text-xs text-muted">{{ $lead->customer->phone }}</div>
    </td>
    <td class="px-4 py-3.5">
        <div class="font-semibold text-fg">{{ $lead->store->code }}</div>
        <span class="badge mt-1 {{ $statusBadge[$lead->status] }}">
            {{ $statusLabel[$lead->status] ?? $lead->status }}
        </span>
    </td>
    <td class="px-4 py-3.5" data-label="Produto / Orçamento">
        <div class="text-fg">{{ $lead->product_interest ?: '—' }}</div>
        @if ($lead->quoted_amount)
            <div class="text-xs text-muted">R$ {{ number_format($lead->quoted_amount, 2, ',', '.') }}</div>
        @endif
        @if ($canDecide)
            <form method="POST" action="{{ route('painel.leads.category', $lead) }}" class="js-row-action mt-1.5">
                @csrf
                <select name="category" onchange="this.form.requestSubmit()"
                    data-tooltip="Corrige manualmente o filtro Celular/Peças, caso a classificação automática tenha errado."
                    class="select w-auto rounded-full px-2.5 py-0.5 text-xs">
                    <option value="" @selected(! $lead->product_category)>— sem categoria</option>
                    <option value="celular" @selected($lead->product_category === 'celular')>📱 Celular</option>
                    <option value="peca" @selected($lead->product_category === 'peca')>🔧 Peça</option>
                </select>
            </form>
        @elseif ($lead->product_category)
            <span class="mt-1 inline-block text-xs text-muted">{{ $categoryLabel[$lead->product_category] }}</span>
        @endif
    </td>
    <td class="whitespace-nowrap px-4 py-3.5 text-muted" data-label="Data">
        {{ $lead->last_contact_at?->format('d/m H:i') ?? '—' }}
    </td>
    <td class="px-4 py-3.5" data-label="Sugestão de reabordagem">
        <div class="mb-1.5 flex flex-wrap items-center gap-1.5">
            @if ($priorityLabel)
                <span class="badge {{ $priorityBadge[$priorityLabel] }}"
                    @if ($priorityReason) data-tooltip="{{ $priorityReason }}" @endif>
                    {{ $priorityIcon[$priorityLabel] }} {{ $priorityLabel }}
                </span>
            @endif
            @if ($lead->chat)
                <a href="{{ route('painel.report', ['date' => optional($lead->last_contact_at)->format('Y-m-d'), 'store' => $lead->store_id, 'search' => $lead->chat->phone ?? $lead->customer->phone]) }}"
                    data-tooltip="Abre essa conversa no Relatório do dia, na data do último contato."
                    class="badge badge-info transition-colors hover:bg-info/20">
                    Visualizar
                </a>
            @endif
        </div>
        @if ($followup)
            <div class="mb-1 text-xs font-semibold text-muted">
                {{ $reasonLabel[$followup->reason] ?? $followup->reason }} · {{ $followup->status }}
                @if ($followup->suggested_by === 'ai' && $followup->suggested_message)
                    <span class="ml-1 rounded-full bg-violet-100 px-1.5 py-0.5 text-[10px] font-semibold text-violet-700 dark:bg-violet-900/40 dark:text-violet-300"
                        data-tooltip="Rascunho escrito por IA. Revise antes de enviar.">IA</span>
                @endif
            </div>
            @if ($followup->suggested_message)
                <p class="max-w-xs text-sm text-fg/90 max-md:max-w-none">{{ $followup->suggested_message }}</p>
            @else
                @php /* Com a lista pré-carregada (PainelController) a última mensagem do cliente já está na memória; senão busca. */ $lastCustomerMessage = $lead->relationLoaded('recentInbound') ? $lead->getRelation('recentInbound')->first() : $lead->chat?->messages()->where('direction', 'in')->latest('sent_at')->first(); @endphp
                @if ($lastCustomerMessage)
                    <p class="max-w-xs text-sm text-fg/90 max-md:max-w-none">
                        <span class="text-muted">{{ $lastCustomerMessage->sent_at->format('d/m H:i') }} ·</span>
                        {{ $lastCustomerMessage->body !== '' ? $lastCustomerMessage->body : '('.$lastCustomerMessage->type.', sem texto)' }}
                    </p>
                @else
                    <p class="max-w-xs text-sm italic text-muted max-md:max-w-none">Sem mensagem do cliente ainda.</p>
                @endif
            @endif
        @else
            <span class="text-muted">—</span>
        @endif
    </td>
    <td class="px-4 py-3.5">
        @include('painel.partials.lead-actions', ['lead' => $lead, 'canDecide' => $canDecide, 'ajax' => true])
    </td>
</tr>
