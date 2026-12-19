@php
    $followup = $lead->followups->first();
    $rowClass = fn (string $base = '') => trim(($ajax ? 'js-row-action ' : '').$base);
    $pending = $followup && in_array($followup->status, ['candidate', 'draft_ready']);
    $approved = $followup && $followup->status === 'approved';
@endphp
@if (! $canDecide)
    <span class="text-muted">—</span>
@else
    {{-- Botões visíveis em linha, com quebra: cabem em ~2 linhas baixas (menos que o
         empilhado antigo de 5 botões) sem esconder nenhuma ação atrás de menu. --}}
    <div class="lead-actions ml-auto flex w-fit max-w-[16rem] flex-wrap items-center justify-end gap-1.5">
        @if ($pending)
            <form method="POST" action="{{ route('painel.followups.approve', $followup) }}" class="{{ $rowClass() }}">
                @csrf
                <button data-tooltip="Aprova essa sugestão: o contato vai pra aba &quot;Em andamento&quot;." class="btn btn-sm border-info/40 bg-info/10 text-info hover:border-info/60 hover:bg-info/20">Aprovar</button>
            </form>
            <form method="POST" action="{{ route('painel.followups.dismiss', $followup) }}" class="{{ $rowClass() }}">
                @csrf
                <button data-tooltip="Cancela só essa sugestão: o contato vai pra aba &quot;Separado&quot;. O lead continua aberto." class="btn btn-sm">Separar</button>
            </form>
        @endif

        @if ($approved)
            <form method="POST" action="{{ route('painel.followups.unapprove', $followup) }}" class="{{ $rowClass() }}">
                @csrf
                <button data-tooltip="Desfaz a aprovação: o contato volta pra aba &quot;Reconectar&quot;, com a sugestão de antes." class="btn btn-sm btn-ghost">Desfazer aprovação</button>
            </form>
        @endif

        @if ($lead->status === 'open')
            <form method="POST" action="{{ route('painel.leads.won', $lead) }}" class="{{ $rowClass() }}">
                @csrf
                <button data-tooltip="Fecha o lead como vendido — vai pra aba &quot;Pós-venda&quot;." class="btn btn-sm border-success/40 bg-success/10 text-success hover:border-success/60 hover:bg-success/20">Comprou</button>
            </form>
            <form method="POST" action="{{ route('painel.leads.lost', $lead) }}" class="{{ $rowClass() }}">
                @csrf
                <button data-tooltip="Fecha o lead como perdido — vai pra aba &quot;Desistiu&quot;. Pode ser reabordado sozinho depois de alguns dias." class="btn btn-sm">Perdeu</button>
            </form>
        @endif

        <form method="POST" action="{{ route('painel.leads.delete', $lead) }}" class="{{ $ajax ? 'js-row-action js-row-delete' : 'js-confirm-delete' }}">
            @csrf
            <button data-tooltip="Ignora esse contato pra sempre (nunca mais vira lead) e some do painel na hora." class="btn btn-sm btn-danger">Deletar</button>
        </form>
    </div>
@endif
