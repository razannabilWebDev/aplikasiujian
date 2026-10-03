@props([
    'variant' => 'primary',
    'type' => 'button',
    'href' => null,
    'disabled' => false,
])

@php
    /*
    | DESIGN_SYSTEM.md § 16.
    |
    | `primary` memakai navy brand, bukan biru aksen. Di palet EduLock navy
    | adalah CTA utama (sidebar, panel login, tombol utama), sedangkan
    | `#3B82F6` turun peran menjadi `info` dan hanya untuk hal yang
    | benar-benar informasional.
    |
    | Fokus keyboard: aturan global `:focus-visible` di `resources/css/app.css`
    | memakai `outline` navy. Pada tombol berisi (navy/merah/hijau) outline
    | navy tidak terlihat -- ia menyatu dengan isian tombol. Karena itu
    | varian berisi meng-*override* warna outline-nya saja, sementara varian
    | terang/putih memakai aturan global apa adanya.
    */
    $variants = [
        'primary' => 'bg-brand text-white hover:bg-brand-dark focus-visible:outline-white',
        'secondary' => 'border border-line bg-neutral text-primary hover:bg-muted',
        'success' => 'bg-success text-white hover:bg-success/90 focus-visible:outline-white',
        'danger' => 'bg-danger text-white hover:bg-danger/90 focus-visible:outline-white',
        'ghost' => 'text-secondary hover:bg-muted hover:text-primary',
    ];

    $classes = 'inline-flex items-center justify-center gap-2 rounded-md px-[18px] py-[10px]'
        .' text-sm font-semibold transition-colors'
        .' disabled:cursor-not-allowed disabled:opacity-50';

    $classes .= ' '.($variants[$variant] ?? $variants['primary']);
@endphp

{{--
  PENTING: class digabung lewat `$attributes->class(...)` — bukan `@class()`
  ditambah `{{ $attributes }}` terpisah. Dua cara itu menghasilkan DUA atribut
  `class` pada elemen, dan peramban hanya membaca yang pertama, jadi `class`
  milik pemakai (mis. `w-full` di halaman login) diam-diam hilang.
--}}
@if ($href)
    <a href="{{ $href }}" {{ $attributes->class([$classes, 'cursor-pointer']) }}>
        {{ $slot }}
    </a>
@else
    <button type="{{ $type }}" @disabled($disabled) {{ $attributes->class([$classes, 'cursor-pointer']) }}>
        {{ $slot }}
    </button>
@endif
