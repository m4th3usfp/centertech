@extends('layouts.app')

@section('title', 'Entrar')

@section('content')
<div class="animate-rise mx-auto flex min-h-[68vh] max-w-md flex-col justify-center">
    <div class="surface p-7 sm:p-8">
        <span class="eyebrow">
            <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                <path d="M12 2.5 21.5 12 12 21.5 2.5 12 12 2.5Z" stroke="currentColor" stroke-width="1.6" />
                <path d="M12 7.2 16.8 12 12 16.8 7.2 12 12 7.2Z" fill="currentColor" opacity=".55" />
            </svg>
            Acesso
        </span>

        <h1 class="display-title mt-2 text-3xl">Entrar no CRM</h1>
        <p class="mt-2 text-sm text-muted">Use seu e-mail e senha para acessar o painel de leads.</p>

        <div class="hairline-accent mt-5"></div>

        @if ($errors->any())
            <div class="mt-5 rounded-xl border border-danger/40 bg-danger/10 px-4 py-3 text-sm text-danger">
                {{ $errors->first() }}
            </div>
        @endif

        <form method="POST" action="{{ route('login.store') }}" class="mt-6 space-y-4">
            @csrf

            <div>
                <label for="email" class="mb-1.5 block text-sm font-medium text-fg">E-mail</label>
                <input id="email" name="email" type="email" value="{{ old('email') }}" required autofocus
                    class="input py-2.5">
            </div>

            <div>
                <label for="password" class="mb-1.5 block text-sm font-medium text-fg">Senha</label>
                <input id="password" name="password" type="password" required
                    class="input py-2.5">
            </div>

            <label class="flex items-center gap-2 text-sm text-muted">
                <input type="checkbox" name="remember" class="h-4 w-4 rounded border-line" style="accent-color: var(--c-accent)">
                Lembrar de mim
            </label>

            <button type="submit" class="btn btn-accent w-full py-2.5">
                Entrar
            </button>
        </form>
    </div>

    <p class="mt-5 text-center text-xs uppercase tracking-[0.2em] text-muted">CENTER TECH · CRM WhatsApp</p>
</div>
@endsection
