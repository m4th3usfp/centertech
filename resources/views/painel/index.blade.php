@extends('layouts.app')

@section('title', 'Leads')

@php
    $tabLabel = [
        'reconnect' => 'Reconectar',
        'won' => 'Pós-venda',
        'lost' => 'Desistiu',
        'ongoing' => 'Em andamento',
        'separated' => 'Separado',
    ];
@endphp

@section('header-actions')
    <a href="{{ route('painel.report', ['store' => $selectedStore]) }}" class="btn btn-ghost btn-sm">
        Relatório do dia
    </a>

    <a href="{{ route('painel.boletos') }}" class="btn btn-ghost btn-sm">
        🧾 Boletos
    </a>

    <a href="{{ route('painel.parts.index') }}" class="btn btn-ghost btn-sm">
        🔧 Preços
    </a>

    <a href="{{ route('painel.instagram') }}" class="btn btn-ghost btn-sm">
        📸 Instagram
    </a>

    <a href="{{ route('painel.assistente') }}" class="btn btn-ghost btn-sm">
        🤖 Assistente
    </a>

    @if ($stores->isNotEmpty())
        <form method="GET" class="text-sm">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <input type="hidden" name="search" value="{{ $search }}">
            <input type="hidden" name="priority" value="{{ $priority }}">
            <input type="hidden" name="category" value="{{ $category }}">
            <select name="store" onchange="this.form.submit()" class="select w-auto py-1.5">
                <option value="">Todas as lojas</option>
                @foreach ($stores as $store)
                    <option value="{{ $store->id }}" @selected((string) $selectedStore === (string) $store->id)>{{ $store->code }}</option>
                @endforeach
            </select>
        </form>
    @endif
@endsection

@section('content')
<x-page-header eyebrow="Painel" title="Leads"
    subtitle="Quem está mais perto de comprar aparece primeiro. Aprove, separe e feche cada contato — tudo em um só lugar."
    class="mb-7" />

<div class="mb-5 grid gap-3 lg:grid-cols-[auto_1fr] lg:items-center">
    <nav class="flex max-w-full flex-nowrap gap-1 overflow-x-auto rounded-2xl border border-line bg-surface-2 p-1 text-sm">
        @foreach ($tabs as $t)
            <a href="{{ route('painel.index', ['tab' => $t, 'store' => $selectedStore, 'search' => $search, 'priority' => $priority, 'category' => $category]) }}"
                class="whitespace-nowrap rounded-xl px-3 py-1.5 font-semibold transition-colors duration-150 {{ $tab === $t ? 'bg-accent text-accent-fg' : 'text-muted hover:bg-accent-soft hover:text-fg' }}">
                {{ $tabLabel[$t] }}
                <span class="{{ $tab === $t ? 'text-accent-fg/70' : 'text-muted/80' }}">({{ $counts[$t] }})</span>
            </a>
        @endforeach
    </nav>

    <form method="GET" class="w-full text-sm lg:justify-self-end">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="store" value="{{ $selectedStore }}">
        <input type="hidden" name="priority" value="{{ $priority }}">
        <input type="hidden" name="category" value="{{ $category }}">
        <div class="relative">
            <svg class="pointer-events-none absolute left-3 top-1/2 h-4 w-4 -translate-y-1/2 text-muted" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="m21 21-4.35-4.35M17 10.5a6.5 6.5 0 1 1-13 0 6.5 6.5 0 0 1 13 0Z" />
            </svg>
            <input type="search" name="search" id="leadSearchInput" value="{{ $search }}" placeholder="Nome, telefone, produto ou mensagem"
                class="input pl-9 w-full lg:w-80" autocomplete="off">
        </div>
    </form>
</div>

<div class="mb-5 flex flex-col gap-3 sm:flex-row sm:flex-wrap sm:items-center sm:gap-4">
    <form method="GET" class="flex w-full items-center gap-2 text-sm sm:w-auto">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="store" value="{{ $selectedStore }}">
        <input type="hidden" name="search" value="{{ $search }}">
        <input type="hidden" name="category" value="{{ $category }}">
        <label for="priorityFilter" class="font-medium text-muted">Prioridade:</label>
        <select name="priority" id="priorityFilter" onchange="this.form.submit()" class="select min-w-0 flex-1 sm:w-auto sm:flex-none">
            <option value="">Todas</option>
            <option value="alta" @selected($priority === 'alta')>🔥 Alta</option>
            <option value="media" @selected($priority === 'media')>🟡 Média</option>
            <option value="baixa" @selected($priority === 'baixa')>⚪ Baixa</option>
        </select>
    </form>

    <form method="GET" class="flex w-full items-center gap-2 text-sm sm:w-auto">
        <input type="hidden" name="tab" value="{{ $tab }}">
        <input type="hidden" name="store" value="{{ $selectedStore }}">
        <input type="hidden" name="search" value="{{ $search }}">
        <input type="hidden" name="priority" value="{{ $priority }}">
        <label for="categoryFilter" class="font-medium text-muted">Produto:</label>
        <select name="category" id="categoryFilter" onchange="this.form.submit()" class="select min-w-0 flex-1 sm:w-auto sm:flex-none">
            <option value="">Todos</option>
            <option value="celular" @selected($category === 'celular')>📱 Celular</option>
            <option value="peca" @selected($category === 'peca')>🔧 Peças</option>
        </select>
    </form>
</div>

<div id="leadsResults" class="animate-fade">
    @include('painel.partials.leads-results', ['leads' => $leads, 'canDecide' => $canDecide])
</div>

<div class="mt-6">
    @include('painel.partials.business-rules')
</div>

<script>
    const currentTab = @json($tab);

    let flashHideTimer = null;

    (function () {
        const input = document.getElementById('leadSearchInput');
        const results = document.getElementById('leadsResults');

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
            // Não usa input.form.action aqui — sem um "action" explícito no <form>, ele
            // resolve pra URL atual JÁ COM a query string antiga, o que duplicaria os
            // parâmetros (ex.: "...?tab=x?tab=y"). window.location.pathname é só "/painel".
            const url = window.location.pathname + '?' + params.toString();

            fetch(url, { headers: { Accept: 'application/json' } })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    results.innerHTML = data.html;
                    bindCopyButtons(results);
                    bindTooltips(results);
                    results.querySelectorAll('form.js-row-action').forEach(bindRowAction);
                    history.replaceState(null, '', url);
                });
        }
    })();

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

    let tooltipEl = null;
    let tooltipTimer = null;

    function bindTooltips(scope) {
        scope.querySelectorAll('[data-tooltip]').forEach(function (el) {
            el.addEventListener('mouseenter', function () {
                clearTimeout(tooltipTimer);
                tooltipTimer = setTimeout(function () {
                    if (!tooltipEl) {
                        tooltipEl = document.createElement('div');
                        tooltipEl.className = 'animate-pop pointer-events-none fixed z-50 max-w-xs rounded-lg border border-line bg-surface px-2.5 py-1.5 text-xs text-fg shadow-lg';
                        document.body.appendChild(tooltipEl);
                    }

                    tooltipEl.textContent = el.dataset.tooltip;
                    tooltipEl.style.visibility = 'hidden';
                    tooltipEl.style.display = 'block';

                    const rect = el.getBoundingClientRect();
                    const tipRect = tooltipEl.getBoundingClientRect();
                    let top = rect.top - tipRect.height - 8;
                    if (top < 4) {
                        top = rect.bottom + 8;
                    }
                    let left = rect.left + (rect.width / 2) - (tipRect.width / 2);
                    left = Math.max(4, Math.min(left, window.innerWidth - tipRect.width - 4));

                    tooltipEl.style.top = top + 'px';
                    tooltipEl.style.left = left + 'px';
                    tooltipEl.style.visibility = 'visible';
                }, 1200);
            });

            el.addEventListener('mouseleave', function () {
                clearTimeout(tooltipTimer);
                if (tooltipEl) {
                    tooltipEl.style.display = 'none';
                }
            });
        });
    }

    function showRowToast(row, message, undo) {
        const colCount = row.children.length;
        const toastRow = document.createElement('tr');
        toastRow.className = 'js-row-toast transition-opacity duration-500';
        const td = document.createElement('td');
        td.colSpan = colCount;
        td.className = 'flex items-center justify-between gap-3 bg-success/10 px-4 py-2 text-xs font-medium text-success';

        const span = document.createElement('span');
        span.textContent = message;
        td.appendChild(span);

        let hideTimer;

        if (undo) {
            const button = document.createElement('button');
            button.type = 'button';
            button.textContent = undo.label;
            button.className = 'badge badge-go cursor-pointer transition-colors hover:bg-success/20';
            button.addEventListener('click', function () {
                clearTimeout(hideTimer);

                const body = new FormData();
                body.append('_token', document.querySelector('meta[name="csrf-token"]').content);

                fetch(undo.url, { method: 'POST', headers: { Accept: 'application/json' }, body: body })
                    .then(function (response) { return response.json(); })
                    .then(function (data) {
                        if (!data.row) {
                            toastRow.remove();

                            return;
                        }

                        toastRow.outerHTML = data.row;

                        const restoredRow = document.querySelector('[data-lead-row="' + undo.leadId + '"]');
                        if (restoredRow) {
                            bindCopyButtons(restoredRow);
                            bindTooltips(restoredRow);
                            restoredRow.querySelectorAll('form.js-row-action').forEach(bindRowAction);
                        }
                    });
            });
            td.appendChild(button);
        }

        toastRow.appendChild(td);
        row.parentNode.insertBefore(toastRow, row);
        row.remove();

        hideTimer = setTimeout(function () {
            toastRow.style.opacity = '0';
            setTimeout(function () {
                toastRow.remove();
            }, 500);
        }, undo ? 20000 : 5000);
    }

    function bindRowAction(form) {
        form.addEventListener('submit', function (event) {
            event.preventDefault();

            if (form.classList.contains('js-row-delete') && !confirm('Tem certeza que deseja deletar esse contato?')) {
                return;
            }

            const row = form.closest('[data-lead-row]');
            const leadId = row ? row.dataset.leadRow : null;

            fetch(form.action, {
                method: 'POST',
                headers: { 'Accept': 'application/json' },
                body: new FormData(form),
            })
                .then(function (response) { return response.json(); })
                .then(function (data) {
                    if (!row) {
                        return;
                    }

                    if (data.deleted) {
                        showRowToast(row, data.message || 'Contato removido.', data.leadId ? {
                            label: 'Desfazer',
                            url: '/painel/leads/' + data.leadId + '/restore',
                            leadId: data.leadId,
                        } : null);

                        return;
                    }

                    if (!data.row) {
                        return;
                    }

                    row.outerHTML = data.row;

                    const newRow = document.querySelector('[data-lead-row="' + leadId + '"]');
                    if (newRow) {
                        bindCopyButtons(newRow);
                        bindTooltips(newRow);
                        newRow.querySelectorAll('form.js-row-action').forEach(bindRowAction);

                        // Só tira a linha da lista (com o aviso) se o lead mudou de aba; se continua
                        // nesta aba, os botões novos já estão na linha e ela fica onde está.
                        if (data.message && (!data.tab || data.tab !== currentTab)) {
                            showRowToast(newRow, data.message);
                        }
                    }
                });
        });
    }

    bindCopyButtons(document);
    bindTooltips(document);
    document.querySelectorAll('form.js-row-action').forEach(bindRowAction);
</script>
@endsection
