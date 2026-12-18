@php
    $nav = [
        ['route' => 'painel.index', 'label' => 'Leads', 'icon' => 'users', 'active' => request()->routeIs('painel.index')],
        ['route' => 'atendimento.index', 'label' => 'Atendimento', 'icon' => 'chat', 'active' => request()->routeIs('atendimento.*')],
        ['route' => 'painel.report', 'label' => 'Relatório do dia', 'icon' => 'chart', 'active' => request()->routeIs('painel.report')],
        ['route' => 'painel.boletos', 'label' => 'Boletos', 'icon' => 'receipt', 'active' => request()->routeIs('painel.boletos')],
        ['route' => 'painel.parts.index', 'label' => 'Preços', 'icon' => 'wrench', 'active' => request()->routeIs('painel.parts.*')],
        ['route' => 'painel.ofertas', 'label' => 'Ofertas', 'icon' => 'tag', 'active' => request()->routeIs('painel.ofertas')],
        ['route' => 'painel.instagram', 'label' => 'Instagram', 'icon' => 'camera', 'active' => request()->routeIs('painel.instagram')],
        ['route' => 'painel.assistente', 'label' => 'Assistente', 'icon' => 'sparkle', 'active' => request()->routeIs('painel.assistente')],
    ];
@endphp

<div id="appSidebar" class="app-sidebar" data-sidebar>
    <div class="app-sidebar-edge" data-sidebar-edge aria-hidden="true"></div>

    <aside class="app-sidebar-panel" aria-label="Menu principal">
        <div class="app-sidebar-head">
            <span class="app-sidebar-label">Menu</span>
            <button type="button" data-sidebar-pin class="app-sidebar-pin" aria-label="Fixar menu aberto" aria-pressed="false">
                <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 4.5h6l-.6 4.2 2.6 3.3H7l2.6-3.3L9 4.5Z" />
                    <path stroke-linecap="round" stroke-linejoin="round" d="M12 12v7.5" />
                </svg>
            </button>
        </div>

        <nav class="app-sidebar-nav">
            @foreach ($nav as $item)
                <a href="{{ route($item['route']) }}"
                    class="app-sidebar-link {{ $item['active'] ? 'is-active' : '' }}"
                    @if ($item['active']) aria-current="page" @endif>
                    <span class="app-sidebar-icon" aria-hidden="true">
                        @switch($item['icon'])
                            @case('users')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M15.5 19.5v-1.2a3.3 3.3 0 0 0-3.3-3.3H6.8a3.3 3.3 0 0 0-3.3 3.3v1.2M9.5 11.5a3.5 3.5 0 1 0 0-7 3.5 3.5 0 0 0 0 7ZM20.5 19.5v-1.2a3.3 3.3 0 0 0-2.5-3.2M15.5 4.6a3.5 3.5 0 0 1 0 6.8" /></svg>
                                @break
                            @case('chat')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M8.5 19.5 4 21l1.4-4.4A8.4 8.4 0 1 1 8.5 19.5Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M8.5 10.5h7m-7 3h4.5" /></svg>
                                @break
                            @case('chart')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M4 19.5h16M7 16V9m5 7V5m5 11v-4" /></svg>
                                @break
                            @case('receipt')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M6 3.5h12v17l-2.4-1.6-1.6 1.6-1.6-1.6L10.8 20 9.2 18.4 6.8 20V3.5Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M9 8h6M9 11.5h6" /></svg>
                                @break
                            @case('wrench')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M14.5 6.5a3.5 3.5 0 0 1 4.7 4.4l-8 8a2.2 2.2 0 0 1-3.1-3.1l8-8Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M5 19l2.5-2.5" /></svg>
                                @break
                            @case('tag')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M4 4h7.2L20 12.8 12.8 20 4 11.2V4Z" /><circle cx="8" cy="8" r="1.3" /></svg>
                                @break
                            @case('camera')
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><rect x="3.5" y="3.5" width="17" height="17" rx="4.5" /><circle cx="12" cy="12" r="4" /><circle cx="17" cy="7" r="1" /></svg>
                                @break
                            @default
                                <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3.5 13.7 8l4.5 1.7-4.5 1.7L12 16l-1.7-4.6L5.8 9.7 10.3 8 12 3.5Z" /><path stroke-linecap="round" stroke-linejoin="round" d="M18.5 15.5 19.4 18l2.5.9-2.5.9-.9 2.5-.9-2.5-2.5-.9 2.5-.9.9-2.5Z" /></svg>
                        @endswitch
                    </span>
                    <span>{{ $item['label'] }}</span>
                </a>
            @endforeach
        </nav>

        @yield('sidebar-extra')
    </aside>

    <button type="button" class="app-sidebar-handle" data-sidebar-toggle aria-label="Abrir menu">
        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
            <path stroke-linecap="round" stroke-linejoin="round" d="m9 5 7 7-7 7" />
        </svg>
    </button>
</div>

<script>
    (function () {
        const root = document.querySelector('[data-sidebar]');
        if (!root) return;

        const edge = root.querySelector('[data-sidebar-edge]');
        const panel = root.querySelector('.app-sidebar-panel');
        const handle = root.querySelector('[data-sidebar-toggle]');
        const pin = root.querySelector('[data-sidebar-pin]');
        const storageKey = 'appSidebarPinned';

        let pinned = false;
        let closeTimer = null;

        function isOpen() {
            return root.classList.contains('is-open');
        }

        function open() {
            clearTimeout(closeTimer);
            root.classList.add('is-open');
        }

        function close() {
            if (pinned) return;
            root.classList.remove('is-open');
        }

        function scheduleClose() {
            if (pinned) return;
            clearTimeout(closeTimer);
            closeTimer = setTimeout(close, 220);
        }

        function applyPinned(value) {
            pinned = value;
            root.classList.toggle('is-pinned', pinned);
            document.body.classList.toggle('app-sidebar-pinned', pinned);
            pin?.setAttribute('aria-pressed', pinned ? 'true' : 'false');
            pin?.classList.toggle('is-active', pinned);
            if (pinned) open();
        }

        try {
            pinned = localStorage.getItem(storageKey) === '1';
        } catch (e) {}

        applyPinned(pinned);
        if (pinned) open();

        edge?.addEventListener('mouseenter', open);
        handle?.addEventListener('mouseenter', open);
        handle?.addEventListener('click', () => (isOpen() ? close() : open()));
        panel?.addEventListener('mouseenter', open);
        panel?.addEventListener('mouseleave', scheduleClose);

        pin?.addEventListener('click', () => {
            const next = !pinned;
            try {
                localStorage.setItem(storageKey, next ? '1' : '0');
            } catch (e) {}
            applyPinned(next);
        });

        document.addEventListener('keydown', e => {
            if (e.key === 'Escape' && isOpen() && !pinned) close();
        });
    })();
</script>
