@props([
    'variant' => 'primary',
    'type' => 'button',
    'href' => null,
    'disabled' => false,
])

@php
    // design.md § components — button-primary: biru aksen, rounded-md, font 600.
    $variants = [
        'primary' => 'bg-tertiary text-white hover:bg-tertiary/90',
        'secondary' => 'border border-line bg-neutral text-primary hover:bg-surface',
        'danger' => 'bg-danger text-white hover:bg-danger/90',
        'ghost' => 'text-secondary hover:bg-surface hover:text-primary',
    ];

    $classes = 'inline-flex items-center justify-center gap-2 rounded-md px-[18px] py-[10px]'
        .' text-sm font-semibold transition-colors disabled:cursor-not-allowed disabled:opacity-50';

    $classes .= ' '.($variants[$variant] ?? $variants['primary']);
@endphp

@if ($href)
    <a href="{{ $href }}" @class([$classes, 'cursor-pointer']) {{ $attributes->merge(['class' => '']) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" @class([$classes, 'cursor-pointer']) @disabled($disabled) {{ $attributes }}>
        {{ $slot }}
    </button>
@endif
