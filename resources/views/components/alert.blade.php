@props([
    'variant' => 'info',
    'title' => null,
])

@php
    $variants = [
        'info' => 'border-tertiary/30 bg-tertiary/5 text-primary',
        'success' => 'border-success/30 bg-success/5 text-primary',
        'warning' => 'border-warning/30 bg-warning/5 text-primary',
        'danger' => 'border-danger/30 bg-danger/5 text-primary',
    ];
@endphp

<div role="alert"
     {{ $attributes->class([
         'rounded-md border px-4 py-3 text-sm',
         $variants[$variant] ?? $variants['info'],
     ]) }}>
    @if ($title)
        <p class="font-semibold">{{ $title }}</p>
    @endif

    <div class="{{ $title ? 'mt-1' : '' }} text-secondary">
        {{ $slot }}
    </div>
</div>
