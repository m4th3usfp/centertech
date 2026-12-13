@extends('layouts.app')

@section('title', 'Relatório do dia')

@section('content')
<x-page-header eyebrow="Relatório" title="Relatório do dia"
    subtitle="Todas as conversas de {{ $date->format('d/m/Y') }}, com prioridade e histórico completo por contato."
    class="mb-7">
    <x-slot name="actions">
        {{-- Volta para onde a pessoa estava (sem recarregar) se veio de outra página do CRM; senão vai pro Painel. --}}
        <a href="{{ route('painel.index') }}" id="backLink"
            onclick="try { if (history.length > 1 && document.referrer && new URL(document.referrer).origin === location.origin) { event.preventDefault(); history.back(); } } catch (e) {}"
            class="btn btn-ghost btn-sm">&larr; Voltar</a>
    </x-slot>
</x-page-header>

<form method="GET" class="surface mb-6 flex w-full flex-wrap items-center gap-2 p-3 text-sm">
    <div class="relative w-full sm:w-72">
        <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" />
        </svg>
        <input type="search" name="search" id="reportSearchInput" value="{{ $search }}" placeholder="Nome, telefone ou mensagem"
            class="input pl-9" autocomplete="off">
    </div>
    <input type="date" name="date" value="{{ $date->format('Y-m-d') }}" onchange="this.form.submit()" class="input w-auto">
    @if ($stores->isNotEmpty())
        <select name="store" onchange="this.form.submit()" class="select w-auto">
            <option value="">Todas as lojas</option>
            @foreach ($stores as $store)
                <option value="{{ $store->id }}" @selected((string) $selectedStore === (string) $store->id)>{{ $store->code }}</option>
            @endforeach
        </select>
    @endif
</form>

<div id="reportResults" class="animate-fade">
    @include('painel.partials.report-results', [
        'search' => $search, 'date' => $date, 'summary' => $summary,
        'messages' => $messages, 'conversations' => $conversations,
        'canDecide' => $canDecide,
    ])
</div>

<div class="surface mt-6 p-5">
    <div class="mb-5 flex flex-wrap items-center justify-between gap-3">
        <div>
            <span class="eyebrow">Resumo</span>
            <h2 class="display-title mt-1 text-2xl">Ações no período</h2>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <label class="flex items-center gap-1.5 text-muted">De
                <input type="date" id="actionsFrom" value="{{ $chartDefaultFrom }}" class="input w-auto">
            </label>
            <label class="flex items-center gap-1.5 text-muted">até
                <input type="date" id="actionsTo" value="{{ $chartDefaultTo }}" class="input w-auto">
            </label>
        </div>
    </div>

    <div class="flex flex-wrap items-center gap-8">
        <div class="mx-auto h-56 w-56 flex-shrink-0 sm:mx-0">
            <canvas id="actionsDonutChart"></canvas>
        </div>
        <ul id="actionsLegend" class="w-full flex-1 space-y-2 text-sm sm:w-auto"></ul>
    </div>
</div>

<div class="mt-6">
    @include('painel.partials.business-rules')
</div>

<script>
    let flashHideTimer;

    function bindCopyButtons(scope) {
        scope.querySelectorAll('[data-copy-link]').forEach(function (button) {
            button.addEventListener('click', function () {
                navigator.clipboard.writeText(button.dataset.copyLink).then(function () {
                    const original = button.textContent;
                    button.textContent = 'Copiado!';
                    setTimeout(function () {
                        button.textContent = original;
                    }, 1500);

                    const flash = document.getElementById('flashStatus');
                    if (flash) {
                        flash.textContent = 'Link copiado! Cole na janela do Chrome da loja ' + button.dataset.store + '.';
                        flash.classList.remove('hidden');

                        clearTimeout(flashHideTimer);
                        flashHideTimer = setTimeout(function () {
                            flash.classList.add('hidden');
                        }, 20000);
                    }
                });
            });
        });
    }

    function bindConfirmDelete(scope) {
        scope.querySelectorAll('form.js-confirm-delete').forEach(function (form) {
            form.addEventListener('submit', function (event) {
                if (!confirm('Tem certeza que deseja deletar esse contato?')) {
                    event.preventDefault();
                }
            });
        });
    }

    bindCopyButtons(document);
    bindConfirmDelete(document);

    document.addEventListener('DOMContentLoaded', setupActionsChart);

    function setupActionsChart() {
        const canvas = document.getElementById('actionsDonutChart');

        if (!canvas || !window.Chart) {
            return;
        }

        const fromInput = document.getElementById('actionsFrom');
        const toInput = document.getElementById('actionsTo');
        const legend = document.getElementById('actionsLegend');
        const storeSelect = document.querySelector('select[name="store"]');
        const colors = ['#d9b356', '#34b07d', '#d9695f', '#4aa3ad'];
        let chart = null;

        function load() {
            const params = new URLSearchParams({ from: fromInput.value, to: toInput.value });

            if (storeSelect && storeSelect.value) {
                params.set('store', storeSelect.value);
            }

            fetch('{{ route('painel.report.actions') }}?' + params.toString(), { headers: { Accept: 'application/json' } })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    const total = data.counts.reduce(function (a, b) { return a + b; }, 0);

                    if (chart) {
                        chart.data.labels = data.labels;
                        chart.data.datasets[0].data = data.counts;
                        chart.update();
                    } else {
                        chart = new Chart(canvas, {
                            type: 'doughnut',
                            data: {
                                labels: data.labels,
                                datasets: [{ data: data.counts, backgroundColor: colors, borderWidth: 0 }],
                            },
                            options: {
                                cutout: '65%',
                                plugins: { legend: { display: false } },
                            },
                        });
                    }

                    legend.innerHTML = data.labels.map(function (label, i) {
                        const count = data.counts[i];
                        const pct = total > 0 ? ((count / total) * 100).toFixed(1) : '0.0';

                        return '<li class="flex items-center gap-2">'
                            + '<span class="h-2.5 w-2.5 rounded-full" style="background:' + colors[i] + '"></span>'
                            + '<span class="text-fg/80">' + label + '</span>'
                            + '<span class="ml-auto font-semibold text-fg">' + count + '</span>'
                            + '<span class="w-14 text-right text-muted">(' + pct + '%)</span>'
                            + '</li>';
                    }).join('');
                });
        }

        fromInput.addEventListener('change', load);
        toInput.addEventListener('change', load);

        if (storeSelect) {
            storeSelect.addEventListener('change', load);
        }

        load();
    }

    (function () {
        const input = document.getElementById('reportSearchInput');
        const results = document.getElementById('reportResults');

        if (!input || !results) {
            return;
        }

        let debounceTimer;

        input.addEventListener('input', function () {
            clearTimeout(debounceTimer);
            debounceTimer = setTimeout(liveSearch, 400);
        });

        function liveSearch() {
            const params = new URLSearchParams(new FormData(input.form));
            const url = window.location.pathname + '?' + params.toString();

            fetch(url, { headers: { Accept: 'application/json' } })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    results.innerHTML = data.html;
                    bindCopyButtons(results);
                    bindConfirmDelete(results);
                    history.replaceState(null, '', url);
                });
        }
    })();
</script>
@endsection
