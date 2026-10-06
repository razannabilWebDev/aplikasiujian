@props([
    'label' => null,
    'value' => null,
    'hint' => null,
    'tone' => 'neutral',
    'icon' => null,
])

@php
    /*
    | DESIGN_SYSTEM.md § 7 — kartu statistik.
    |
    | Bentuk: label · angka besar · teks pendukung · ikon/aksen opsional.
    | `tone` hanya mewarnai ANGKA dan ikon, bukan label — supaya urutan
    | kartu tetap bisa dipindai mata tanpa acuan warna.
    */
    $tones = [
        'neutral' => 'text-primary',
        'success' => 'text-success',
        'warning' => 'text-warning',
        'danger' => 'text-danger',
        'info' => 'text-info',
        'brand' => 'text-brand-ink',
    ];
@endphp

<div {{ $attributes->class('rounded-lg border border-line bg-neutral p-6 shadow-sm') }}>
    <div class="flex items-start justify-between gap-3">
        @if ($label)
            {{-- `data-stat-label` adalah hook untuk test, bukan gaya: nama
                 kartu sering muncul lagi di teksripsi halaman, jadi
                 `assertSee` tidak bisa tahu angka ini milik kartu yang mana.
                 Pola yang sama sudah dipakai di halaman rekap lewat
                 `data-result-status`. --}}
            <p class="text-label font-medium text-secondary" data-stat-label="{{ $label }}">{{ $label }}</p>
        @endif

        @if ($icon)
            <x-icon :name="$icon" class="h-5 w-5 {{ $tones[$tone] ?? $tones['neutral'] }}" />
        @endif
    </div>

    <p class="mt-2 text-3xl font-bold {{ $tones[$tone] ?? $tones['neutral'] }}" data-stat-value>
        {{ $value ?? '—' }}
    </p>

    @if ($hint)
        <p class="mt-1 text-caption text-secondary">{{ $hint }}</p>
    @endif
</div>
