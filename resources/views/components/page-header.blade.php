@props([
    'eyebrow' => null,
    'title' => '',
    'subtitle' => null,
    'compact' => false,
])

{{-- compact: cabeçalho baixo, para telas de trabalho (tabelas longas) onde a altura
     do hero custa linhas visíveis. Mantém a mesma tipografia e o mesmo dourado. --}}
<div {{ $attributes->merge(['class' => 'animate-rise flex flex-col gap-3 md:flex-row md:items-end md:justify-between']) }}>
    <div class="min-w-0">
        @if ($eyebrow)
            <span class="eyebrow">
                <svg class="h-3.5 w-3.5" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                    <path d="M12 2.5 21.5 12 12 21.5 2.5 12 12 2.5Z" stroke="currentColor" stroke-width="1.6" />
                    <path d="M12 7.2 16.8 12 12 16.8 7.2 12 12 7.2Z" fill="currentColor" opacity=".55" />
                </svg>
                {{ $eyebrow }}
            </span>
        @endif

        <h1 class="display-title mt-1.5 {{ $compact ? 'text-2xl sm:text-3xl' : 'mt-2 text-4xl sm:text-[2.9rem]' }}">{{ $title }}</h1>

        @if ($subtitle)
            <p class="max-w-2xl {{ $compact ? 'mt-1 text-xs leading-relaxed text-muted' : 'mt-3 text-sm leading-relaxed text-muted' }}">{{ $subtitle }}</p>
        @endif

        <div class="hairline-accent {{ $compact ? 'mt-2.5' : 'mt-5' }}"></div>
    </div>

    @isset($actions)
        <div class="flex flex-wrap items-center gap-2 md:justify-end">
            {{ $actions }}
        </div>
    @endisset
</div>
