@props([
    'variant' => 'neutral',
])

@php
    /*
    | DESIGN_SYSTEM.md § 18.
    |
    | Pemetaan semantik WAJIB konsisten di seluruh aplikasi:
    |   hijau  = normal / aktif / sukses
    |   amber  = perhatian / ragu-ragu / remedial
    |   merah  = terkunci / kritis / error
    |   biru   = informasional
    |
    | Teks selalu ikut, tidak pernah warna saja — lihat DESIGN_SYSTEM.md § 24
    | ("No color-only meaning").
    */
    $variants = [
        'neutral' => 'bg-muted text-secondary',
        'primary' => 'bg-brand text-white',
        'success' => 'bg-success/10 text-success',
        'warning' => 'bg-warning/10 text-warning',
        'danger' => 'bg-danger/10 text-danger',
        'info' => 'bg-info/10 text-info',
    ];
@endphp

<span {{ $attributes->class([
        'inline-flex items-center gap-1 rounded-pill px-2.5 py-1 text-label font-medium',
        $variants[$variant] ?? $variants['neutral'],
    ]) }}>
    {{ $slot }}
</span>
