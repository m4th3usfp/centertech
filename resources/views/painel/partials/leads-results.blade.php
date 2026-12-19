@if ($leads->isEmpty())
    <div class="surface flex flex-col items-center justify-center gap-3 border-dashed px-6 py-14 text-center">
        <span class="flex h-12 w-12 items-center justify-center rounded-2xl border border-line bg-surface-2 text-muted">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M21 12a9 9 0 1 1-18 0 9 9 0 0 1 18 0Z" />
                <path stroke-linecap="round" stroke-linejoin="round" d="M8 12h8" />
            </svg>
        </span>
        <p class="text-sm text-muted">Nenhum lead nesta aba ainda.</p>
    </div>
@else
    <div class="rtable-wrap overflow-x-auto">
        <table class="rtable min-w-full">
            <thead>
                <tr>
                    <th>Cliente</th>
                    <th>Loja</th>
                    <th>Produto / Orçamento</th>
                    <th>Data</th>
                    <th>Sugestão de reabordagem</th>
                    <th><div class="ml-auto text-center" style="width: 16rem">Ações</div></th>
                </tr>
            </thead>
            <tbody>
                @foreach ($leads as $lead)
                    @include('painel.partials.lead-row', ['lead' => $lead, 'canDecide' => $canDecide])
                @endforeach
            </tbody>
        </table>
    </div>
@endif
