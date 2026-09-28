@props([
    'variant' => 'info',
    'title' => null,
])

@php
    /*
    | DESIGN_SYSTEM.md § 17 (input) & § 16 (danger). Alert memakai warna
    | semantik yang sama dengan badge: biru = informasional, merah = error,
    | amber = perhatian, hijau = sukses.
    */
    $variants = [
        'info' => 'border-info/30 bg-info/5 text-primary',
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
