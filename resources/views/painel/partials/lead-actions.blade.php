@php
    $followup = $lead->followups->first();
    $rowClass = fn (string $base = '') => trim(($ajax ? 'js-row-action ' : '').$base);
@endphp
@if ($canDecide)
    <div class="lead-actions ml-auto flex w-fit min-w-[7rem] flex-col gap-1.5">
        @if ($followup && in_array($followup->status, ['candidate', 'draft_ready']))
            <form method="POST" action="{{ route('painel.followups.approve', $followup) }}" class="{{ $rowClass() }}">
                @csrf
                <button data-tooltip="Aprova essa sugestão: o contato vai pra aba &quot;Em andamento&quot;, onde aparece o botão &quot;Copiar link&quot; com a mensagem pronta." class="btn btn-sm w-full border-info/40 bg-info/10 text-info hover:border-info/60 hover:bg-info/20">Aprovar</button>
            </form>
            <form method="POST" action="{{ route('painel.followups.dismiss', $followup) }}" class="{{ $rowClass() }}">
                @csrf
                <button data-tooltip="Cancela só essa sugestão: o contato vai pra aba &quot;Separado&quot;. O lead continua aberto." class="btn btn-sm w-full">Separar</button>
            </form>
        @endif

        @if ($followup && $followup->status === 'approved')
            <button type="button" data-copy-link="https://web.whatsapp.com/send?phone={{ $lead->customer->phone }}{{ $followup->suggested_message ? '&text='.urlencode($followup->suggested_message) : '' }}" data-store="{{ $lead->store->code }}"
                data-tooltip="Copia o link do WhatsApp com a mensagem pronta — cole na janela do Chrome da loja {{ $lead->store->code }}."
                class="btn btn-sm w-full border-success/40 bg-success/10 text-success hover:border-success/60 hover:bg-success/20">
                Copiar link ({{ $lead->store->code }})
            </button>
            <form method="POST" action="{{ route('painel.followups.unapprove', $followup) }}" class="{{ $rowClass() }}">
                @csrf
                <button data-tooltip="Desfaz a aprovação: o contato volta pra aba &quot;Reconectar&quot;, com a sugestão de antes." class="btn btn-sm btn-ghost w-full">Desfazer aprovação</button>
            </form>
        @endif

        @if ($lead->status === 'open')
            <form method="POST" action="{{ route('painel.leads.won', $lead) }}" class="{{ $rowClass() }}">
                @csrf
                <button data-tooltip="Fecha o lead como vendido — vai pra aba &quot;Pós-venda&quot;." class="btn btn-sm w-full border-success/40 bg-success/10 text-success hover:border-success/60 hover:bg-success/20">Comprou</button>
            </form>
            <form method="POST" action="{{ route('painel.leads.lost', $lead) }}" class="{{ $rowClass() }}">
                @csrf
                <button data-tooltip="Fecha o lead como perdido — vai pra aba &quot;Desistiu&quot;. Pode ser reabordado sozinho depois de alguns dias." class="btn btn-sm w-full">Perdeu</button>
            </form>
        @endif

        <form method="POST" action="{{ route('painel.leads.delete', $lead) }}" class="{{ $ajax ? 'js-row-action js-row-delete' : 'js-confirm-delete' }}">
            @csrf
            <button data-tooltip="Ignora esse contato pra sempre (nunca mais vira lead) e some do painel na hora." class="btn btn-sm btn-danger w-full">Deletar</button>
        </form>
    </div>
@else
    <span class="text-muted">—</span>
@endif
