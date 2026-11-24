@php
    $statusBadge = [
        'open' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
        'won' => 'bg-emerald-100 text-emerald-800 dark:bg-emerald-950 dark:text-emerald-300',
        'lost' => 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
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
        'Alta' => 'bg-red-100 text-red-800 dark:bg-red-950 dark:text-red-300',
        'Média' => 'bg-amber-100 text-amber-800 dark:bg-amber-950 dark:text-amber-300',
        'Baixa' => 'bg-slate-200 text-slate-600 dark:bg-slate-800 dark:text-slate-400',
    ];
    $priorityIcon = ['Alta' => '🔥', 'Média' => '🟡', 'Baixa' => '⚪'];

    $categoryLabel = ['celular' => '📱 Celular', 'peca' => '🔧 Peça'];
@endphp
<tr class="align-top lead-row" data-lead-row="{{ $lead->id }}">
    <td class="px-4 py-3">
        <div class="font-medium text-slate-900 dark:text-slate-100">{{ $lead->customer->name ?: '(sem nome)' }}</div>
        <div class="text-slate-500 dark:text-slate-400">{{ $lead->customer->phone }}</div>
    </td>
    <td class="px-4 py-3">
        <div class="font-medium text-slate-900 dark:text-slate-100">{{ $lead->store->code }}</div>
        <span class="mt-1 inline-block whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium {{ $statusBadge[$lead->status] }}">
            {{ $statusLabel[$lead->status] ?? $lead->status }}
        </span>
    </td>
    <td class="px-4 py-3" data-label="Produto / Orçamento">
        <div class="dark:text-slate-100">{{ $lead->product_interest ?: '—' }}</div>
        @if ($lead->quoted_amount)
            <div class="text-slate-500 dark:text-slate-400">R$ {{ number_format($lead->quoted_amount, 2, ',', '.') }}</div>
        @endif
        @if ($canDecide)
            <form method="POST" action="{{ route('painel.leads.category', $lead) }}" class="js-row-action mt-1">
                @csrf
                <select name="category" onchange="this.form.requestSubmit()"
                    data-tooltip="Corrige manualmente o filtro Celular/Peças, caso a classificação automática tenha errado."
                    class="rounded-full border border-slate-300 bg-white px-2 py-0.5 text-xs text-slate-600 hover:bg-slate-50 dark:border-slate-700 dark:bg-slate-800 dark:text-slate-300">
                    <option value="" @selected(! $lead->product_category)>— sem categoria</option>
                    <option value="celular" @selected($lead->product_category === 'celular')>📱 Celular</option>
                    <option value="peca" @selected($lead->product_category === 'peca')>🔧 Peça</option>
                </select>
            </form>
        @elseif ($lead->product_category)
            <span class="mt-1 inline-block text-xs text-slate-500 dark:text-slate-400">{{ $categoryLabel[$lead->product_category] }}</span>
        @endif
    </td>
    <td class="px-4 py-3 text-slate-500 dark:text-slate-400" data-label="Data">
        {{ $lead->last_contact_at?->format('d/m H:i') ?? '—' }}
    </td>
    <td class="px-4 py-3" data-label="Sugestão de reabordagem">
        <div class="mb-1 flex items-center gap-1.5">
            @if ($priorityLabel)
                <span class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-xs font-medium {{ $priorityBadge[$priorityLabel] }}"
                    @if ($priorityReason) data-tooltip="{{ $priorityReason }}" @endif>
                    {{ $priorityIcon[$priorityLabel] }} {{ $priorityLabel }}
                </span>
            @endif
            @if ($lead->chat)
                <a href="{{ route('painel.report', ['date' => optional($lead->last_contact_at)->format('Y-m-d'), 'store' => $lead->store_id, 'search' => $lead->chat->phone ?? $lead->customer->phone]) }}"
                    data-tooltip="Abre essa conversa no Relatório do dia, na data do último contato."
                    class="inline-flex items-center rounded-full border border-slate-300 px-2 py-0.5 text-xs text-slate-500 hover:bg-slate-50 dark:border-slate-700 dark:text-slate-400 dark:hover:bg-slate-800">
                    Visualizar
                </a>
            @endif
        </div>
        @if ($followup)
            <div class="mb-1 text-xs font-medium text-slate-500 dark:text-slate-400">
                {{ $reasonLabel[$followup->reason] ?? $followup->reason }} · {{ $followup->status }}
                @if ($followup->suggested_by === 'ai' && $followup->suggested_message)
                    <span class="ml-1 rounded-full bg-violet-100 px-1.5 py-0.5 text-[10px] font-semibold text-violet-700 dark:bg-violet-900/40 dark:text-violet-300"
                        data-tooltip="Rascunho escrito por IA. Revise antes de enviar.">IA</span>
                @endif
            </div>
            @if ($followup->suggested_message)
                <p class="max-w-xs max-md:max-w-none text-slate-700 dark:text-slate-300">{{ $followup->suggested_message }}</p>
            @else
                @php /* Com a lista pré-carregada (PainelController) a última mensagem do cliente já está na memória; senão busca. */ $lastCustomerMessage = $lead->relationLoaded('recentInbound') ? $lead->getRelation('recentInbound')->first() : $lead->chat?->messages()->where('direction', 'in')->latest('sent_at')->first(); @endphp
                @if ($lastCustomerMessage)
                    <p class="max-w-xs max-md:max-w-none text-slate-700 dark:text-slate-300">
                        <span class="text-slate-400 dark:text-slate-500">{{ $lastCustomerMessage->sent_at->format('d/m H:i') }} ·</span>
                        {{ $lastCustomerMessage->body !== '' ? $lastCustomerMessage->body : '('.$lastCustomerMessage->type.', sem texto)' }}
                    </p>
                @else
                    <p class="max-w-xs max-md:max-w-none italic text-slate-400 dark:text-slate-500">Sem mensagem do cliente ainda.</p>
                @endif
            @endif
        @else
            <span class="text-slate-400 dark:text-slate-500">—</span>
        @endif
    </td>
    <td class="px-4 py-3">
        @include('painel.partials.lead-actions', ['lead' => $lead, 'canDecide' => $canDecide, 'ajax' => true])
    </td>
</tr>
