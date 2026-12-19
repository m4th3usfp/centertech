@extends('layouts.app')

@section('title', 'Peças')

@section('content')
<x-page-header compact eyebrow="Consulta" title="Peças" subtitle="Tabela de preços Mix Atacado, por categoria, com busca rápida."
    class="mb-4">
    <x-slot name="actions">
        {{-- Volta para onde a pessoa estava (sem recarregar) se veio de outra página do CRM; senão vai pro Painel. --}}
        <a href="{{ route('painel.index') }}" id="backLink"
            onclick="try { if (history.length > 1 && document.referrer && new URL(document.referrer).origin === location.origin) { event.preventDefault(); history.back(); } } catch (e) {}"
            class="btn btn-ghost btn-sm">&larr; Voltar</a>
    </x-slot>
</x-page-header>

@if ($partsByCategory)
    <div class="surface p-5 text-sm">
        <div class="relative mb-4 w-full max-w-xs">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" />
            </svg>
            <input type="search" id="partsSearchInput" placeholder="Buscar peça (ex: iphone 13)" autocomplete="off"
                class="input pl-9">
        </div>

        <div id="partsSearchResults" class="hidden mb-2 max-h-64 divide-y divide-line overflow-y-auto rounded-xl border border-line text-xs"></div>

        <details id="partsSummaryTable" open>
            <summary class="cursor-pointer select-none text-sm font-semibold text-muted transition-colors hover:text-fg">
                Ver tabela de preços
            </summary>

            <div class="mt-3 flex items-center justify-center gap-3">
                <button type="button" id="partsPrevCategory" aria-label="Categoria anterior"
                    class="btn btn-ghost btn-sm h-8 w-16 text-base leading-none">‹</button>
                <span id="partsCategoryLabel" class="min-w-[10rem] text-center text-xs font-semibold uppercase tracking-[0.14em] text-accent-strong"></span>
                <button type="button" id="partsNextCategory" aria-label="Próxima categoria"
                    class="btn btn-ghost btn-sm h-8 w-16 text-base leading-none">›</button>
            </div>

            @foreach ($partsByCategory as $categoria => $linhas)
                <div class="parts-category-page {{ $loop->first ? '' : 'hidden' }} mt-3 overflow-hidden rounded-xl border border-line" data-category="{{ $categoria }}">
                    <table class="rtable min-w-full text-xs">
                        <thead>
                            <tr>
                                <th>Marca</th>
                                <th class="text-center">Qtd</th>
                                <th class="text-right">R$</th>
                            </tr>
                        </thead>
                        <tbody>
                            @foreach ($linhas as $row)
                                <tr>
                                    <td>
                                        <span class="badge badge-accent">{{ $row['marca'] }}</span>
                                    </td>
                                    <td class="text-center text-muted">{{ $row['qtd'] }}</td>
                                    <td class="text-right font-semibold text-fg">
                                        R$ {{ number_format($row['min'], 2, ',', '.') }}@if ($row['min'] != $row['max']) <span class="text-muted">–</span> {{ number_format($row['max'], 2, ',', '.') }}@endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endforeach
        </details>
    </div>
@else
    <div class="surface flex flex-col items-center justify-center gap-3 border-dashed px-6 py-14 text-center">
        <span class="flex h-12 w-12 items-center justify-center rounded-2xl border border-line bg-surface-2 text-muted">
            <svg class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M11.42 15.17 4.83 8.58a2 2 0 0 1 0-2.83l1.92-1.92a2 2 0 0 1 2.83 0l6.59 6.59m-4.75 4.75L11.42 15.17m0 0 4.75-4.75m-4.75 4.75 1.42 1.42a2 2 0 0 0 2.83 0l1.92-1.92a2 2 0 0 0 0-2.83L16.17 10.42" />
            </svg>
        </span>
        <p class="text-sm text-muted">Tabela de peças indisponível no momento.</p>
    </div>
@endif

<script>
    (function () {
        const input = document.getElementById('partsSearchInput');
        const resultsBox = document.getElementById('partsSearchResults');
        const summaryTable = document.getElementById('partsSummaryTable');

        if (!input || !resultsBox || !summaryTable) {
            return;
        }

        let debounceTimer = null;

        function showSummary() {
            resultsBox.classList.add('hidden');
            resultsBox.innerHTML = '';
            summaryTable.classList.remove('hidden');
        }

        function renderResults(items) {
            resultsBox.innerHTML = '';

            if (items.length === 0) {
                const empty = document.createElement('div');
                empty.className = 'px-3 py-2 text-muted';
                empty.textContent = 'Nada encontrado.';
                resultsBox.appendChild(empty);

                return;
            }

            items.forEach(function (item) {
                const row = document.createElement('div');
                row.className = 'flex items-center justify-between gap-3 px-3 py-1.5';

                const name = document.createElement('span');
                name.className = 'text-fg/90';
                name.textContent = item.nome;

                const price = document.createElement('span');
                price.className = 'whitespace-nowrap font-semibold text-muted';
                price.textContent = 'R$ ' + item.valor_venda.toFixed(2).replace('.', ',');

                row.appendChild(name);
                row.appendChild(price);
                resultsBox.appendChild(row);
            });
        }

        input.addEventListener('input', function () {
            const term = input.value.trim();
            clearTimeout(debounceTimer);

            if (term === '') {
                showSummary();

                return;
            }

            debounceTimer = setTimeout(function () {
                fetch('{{ route('painel.parts.search') }}?q=' + encodeURIComponent(term))
                    .then(function (response) { return response.json(); })
                    .then(function (data) {
                        summaryTable.classList.add('hidden');
                        resultsBox.classList.remove('hidden');
                        renderResults(data.results);
                    });
            }, 300);
        });
    })();

    (function () {
        const pages = Array.from(document.querySelectorAll('.parts-category-page'));
        const label = document.getElementById('partsCategoryLabel');
        const prevBtn = document.getElementById('partsPrevCategory');
        const nextBtn = document.getElementById('partsNextCategory');

        if (pages.length === 0 || !label || !prevBtn || !nextBtn) {
            return;
        }

        let current = 0;

        function render() {
            pages.forEach(function (page, i) {
                page.classList.toggle('hidden', i !== current);
            });
            label.textContent = pages[current].dataset.category + ' (' + (current + 1) + '/' + pages.length + ')';
        }

        prevBtn.addEventListener('click', function () {
            current = (current - 1 + pages.length) % pages.length;
            render();
        });

        nextBtn.addEventListener('click', function () {
            current = (current + 1) % pages.length;
            render();
        });

        render();
    })();
</script>
@endsection
