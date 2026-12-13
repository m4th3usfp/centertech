@props([
    'name' => '',
    'size' => 'md',
    'chat' => null,
])

@php
    $label = trim((string) $name);
    $parts = preg_split('/\s+/u', $label) ?: [];
    $initials = collect($parts)
        ->filter()
        ->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
        ->implode('');

    $initials = $initials !== '' ? $initials : '?';

    $photo = $chat?->avatarUrl();

    $sizes = [
        'sm' => 'h-9 w-9 text-[0.65rem]',
        'md' => 'h-11 w-11 text-xs',
        'lg' => 'h-16 w-16 text-lg',
    ];
@endphp

<span {{ $attributes->merge(['class' => 'inbox-avatar '.($sizes[$size] ?? $sizes['md']).($photo ? ' has-photo' : '')]) }} aria-hidden="true">
    {{ $initials }}
    @if ($photo)
        <img src="{{ $photo }}" alt="" loading="lazy" onerror="this.remove()">
    @endif
</span>
