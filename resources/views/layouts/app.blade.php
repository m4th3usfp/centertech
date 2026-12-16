<!DOCTYPE html>
<html lang="pt-BR">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'CRM') — CENTER TECH</title>
    <script>
        (function () {
            const stored = localStorage.getItem('theme');

            // Padrão é escuro — só fica claro se o usuário já tiver escolhido isso antes.
            if (stored !== 'light') {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>
    @fonts
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen antialiased @yield('body-class')">
    <div class="app-bg" aria-hidden="true"></div>

    @auth
        <header class="sticky top-0 z-40 border-b border-line bg-canvas">
            <div class="mx-auto flex max-w-7xl flex-wrap items-center justify-between gap-x-6 gap-y-3 px-4 py-3 sm:px-6">
                <a href="{{ route('painel.index') }}" class="group flex items-center gap-2.5">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl border border-accent/40 bg-accent-soft text-accent-strong transition-transform duration-200 group-hover:-rotate-6 group-hover:scale-105">
                        <svg class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 2.5 21.5 12 12 21.5 2.5 12 12 2.5Z" stroke="currentColor" stroke-width="1.6" />
                            <path d="M12 7.2 16.8 12 12 16.8 7.2 12 12 7.2Z" fill="currentColor" opacity=".6" />
                        </svg>
                    </span>
                    <span class="flex flex-col leading-none">
                        <span class="font-display text-lg font-semibold tracking-tight text-fg">CENTER TECH</span>
                        <span class="mt-1 text-[0.6rem] font-semibold uppercase tracking-[0.24em] text-muted">CRM WhatsApp</span>
                    </span>
                </a>

                <div class="flex flex-wrap items-center justify-end gap-2 text-sm">
                    <a href="{{ route('atendimento.index') }}" aria-label="Abrir atendimento"
                        class="btn btn-ghost h-9 {{ request()->routeIs('atendimento.*') ? 'border-accent/50 text-accent-strong' : '' }}">
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 19.5 4 21l1.4-4.4A8.4 8.4 0 1 1 8.5 19.5Z" />
                            <path stroke-linecap="round" stroke-linejoin="round" d="M8.5 10.5h7m-7 3h4.5" />
                        </svg>
                        <span class="hidden sm:inline">Atendimento</span>
                    </a>

                    @yield('header-actions')

                    <button type="button" id="themeToggle" aria-label="Alternar tema claro/escuro"
                        class="btn btn-ghost h-9 w-9 p-0">
                        <svg class="h-4 w-4 dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-2.227-1.591 1.591M5.25 12H3m2.227-4.773L3.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
                        </svg>
                        <svg class="hidden h-4 w-4 dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                        </svg>
                    </button>

                    <span class="hidden text-muted sm:inline">{{ auth()->user()->name }}</span>

                    <form method="POST" action="{{ route('logout') }}">
                        @csrf
                        <button type="submit" class="btn btn-ghost h-9">Sair</button>
                    </form>
                </div>
            </div>
        </header>
    @endauth

    @guest
        <header class="sticky top-0 z-40 border-b border-line bg-canvas">
            <div class="mx-auto flex max-w-7xl items-center justify-between gap-4 px-4 py-3 sm:px-6">
                <a href="{{ url('/') }}" class="group flex items-center gap-2.5">
                    <span class="flex h-9 w-9 items-center justify-center rounded-xl border border-accent/40 bg-accent-soft text-accent-strong transition-transform duration-200 group-hover:-rotate-6 group-hover:scale-105">
                        <svg class="h-4.5 w-4.5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <path d="M12 2.5 21.5 12 12 21.5 2.5 12 12 2.5Z" stroke="currentColor" stroke-width="1.6" />
                            <path d="M12 7.2 16.8 12 12 16.8 7.2 12 12 7.2Z" fill="currentColor" opacity=".6" />
                        </svg>
                    </span>
                    <span class="flex flex-col leading-none">
                        <span class="font-display text-lg font-semibold tracking-tight text-fg">CENTER TECH</span>
                        <span class="mt-1 text-[0.6rem] font-semibold uppercase tracking-[0.24em] text-muted">CRM WhatsApp</span>
                    </span>
                </a>

                <button type="button" id="themeToggle" aria-label="Alternar tema claro/escuro"
                    class="btn btn-ghost h-9 w-9 p-0">
                    <svg class="h-4 w-4 dark:hidden" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 3v2.25m6.364.386-1.591 1.591M21 12h-2.25m-.386 6.364-1.591-1.591M12 18.75V21m-4.773-2.227-1.591 1.591M5.25 12H3m2.227-4.773L3.636 5.636M15.75 12a3.75 3.75 0 1 1-7.5 0 3.75 3.75 0 0 1 7.5 0Z" />
                    </svg>
                    <svg class="hidden h-4 w-4 dark:block" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21.752 15.002A9.718 9.718 0 0 1 18 15.75c-5.385 0-9.75-4.365-9.75-9.75 0-1.33.266-2.597.748-3.752A9.753 9.753 0 0 0 3 11.25C3 16.635 7.365 21 12.75 21a9.753 9.753 0 0 0 9.002-5.998Z" />
                    </svg>
                </button>
            </div>
        </header>
    @endguest

    <main class="mx-auto max-w-7xl px-4 py-7 sm:px-6 sm:py-9">
        @auth
            @php $wahaDownStores = cache('waha_down_stores', []); @endphp
            @if (! empty($wahaDownStores))
                <div class="animate-slide-up mb-4 flex items-start gap-3 rounded-2xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm text-danger">
                    <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.3 5.25h18.6a1.5 1.5 0 0 0 1.3-2.25L13.3 3.75a1.5 1.5 0 0 0-2.6 0L2.4 15.75a1.5 1.5 0 0 0 1.3 2.25Zm9.3-3h.008v.008H12v-.008Z" />
                    </svg>
                    <span>WhatsApp desconectado: <strong>{{ collect($wahaDownStores)->map(fn ($s) => strtoupper($s))->implode(', ') }}</strong> — precisa escanear o QR de novo.</span>
                </div>
            @endif
        @endauth

        <div id="flashStatus" class="animate-slide-up mb-4 flex items-center justify-between gap-3 rounded-2xl border border-success/40 bg-success/10 px-4 py-3 text-sm text-success {{ session('status') ? '' : 'hidden' }}">
            <span>{{ session('status') }}</span>
            @if (session('status_undo'))
                <form method="POST" action="{{ session('status_undo.url') }}" class="shrink-0">
                    @csrf
                    <button type="submit" class="badge badge-go cursor-pointer transition-colors hover:bg-success/20">
                        {{ session('status_undo.label') }}
                    </button>
                </form>
            @endif
        </div>

        @yield('content')
    </main>

    @auth
        @include('partials.boleto-alert')
    @endauth

    <script>
        document.getElementById('themeToggle')?.addEventListener('click', function () {
            const isDark = document.documentElement.classList.toggle('dark');
            localStorage.setItem('theme', isDark ? 'dark' : 'light');
        });

        (function () {
            const flash = document.getElementById('flashStatus');
            if (flash && !flash.classList.contains('hidden')) {
                setTimeout(function () {
                    flash.classList.add('hidden');
                }, 20000);
            }
        })();
    </script>

    @stack('scripts')
</body>
</html>
