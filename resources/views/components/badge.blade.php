@props([
    'variant' => 'neutral',
])

@php
    // design.md § colors: Success (Hijau) = terjawab, Warning (Kuning) = ragu-ragu.
    $variants = [
        'neutral' => 'bg-surface text-secondary',
        'primary' => 'bg-primary text-white',
        'success' => 'bg-success/10 text-success',
        'warning' => 'bg-warning/10 text-warning',
        'danger' => 'bg-danger/10 text-danger',
        'tertiary' => 'bg-tertiary/10 text-tertiary',
    ];
@endphp

<span {{ $attributes->class([
        'inline-flex items-center gap-1 rounded-full px-2.5 py-1 text-label font-medium',
        $variants[$variant] ?? $variants['neutral'],
    ]) }}>
    {{ $slot }}
</span>
