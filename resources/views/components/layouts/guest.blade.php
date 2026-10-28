<!DOCTYPE html>
{{--
  Layout autentikasi — DESIGN_SYSTEM.md § 5 (Login).

  Komposisi split: panel navy brand di kiri, area form putih di kanan.
  Di bawah `lg` panel brand disembunyikan dan form memenuhi layar, karena
  tidak ada ruang cukup untuk dua kolom di ponsel dan form adalah tujuan
  utama halaman ini.

  Bandingkan `layouts/app` dan `layouts/exam`: ketiga layout memakai token
  yang sama persis dari `resources/css/app.css`, hanya komposisinya yang
  berbeda.
--}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · '.config('app.name') : config('app.name') }}</title>

    @include('partials.head-icons')

    {{--
      Form auth memakai @csrf, jadi meta ini belum wajib di layout ini --
      tapi ditambahkan di ketiga layout agar halaman mana pun yang nanti
      memakai fetch() tidak langsung kena 419 (lihat Catatan Teknis № 13).
    --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
    @stack('head')
</head>
<body class="min-h-full bg-neutral font-sans text-primary">
    <div class="grid min-h-screen lg:grid-cols-2">
        {{--
          Panel brand. `from-brand to-brand-dark` memakai kedua token brand
          yang sama, jadi tidak ada warna baru yang diperkenalkan.
        --}}
        <aside class="hidden flex-col justify-between bg-gradient-to-br from-brand to-brand-dark px-12 py-14 text-white lg:flex">
            <div class="flex items-center gap-3">
                <span class="flex items-center justify-center rounded-lg bg-white p-2">
                    <img src="{{ asset('images/EduLock-without-text.svg') }}" alt="EduLock Logo" class="h-10 w-10 object-contain">
                </span>
                <span class="text-lg font-bold tracking-tight">EduLock</span>
            </div>

            <div class="max-w-sm">
                <h2 class="text-display font-bold leading-tight">
                    Sistem Ujian Digital yang Aman &amp; Terukur
                </h2>
                <p class="mt-4 text-sm leading-relaxed text-white/75">
                    Bank soal, import Word, token ujian, pengawasan real-time,
                    sampai rekap nilai — semuanya dalam satu tempat.
                </p>
            </div>

            <p class="text-caption text-white/60">
                &copy; {{ now()->year }} {{ config('app.name') }}
            </p>
        </aside>

        {{-- Area form. DESIGN_SYSTEM.md § 5: form tetap terpusat di area putihnya. --}}
        <div class="flex items-center justify-center px-6 py-12 sm:px-12">
            <div class="w-full max-w-md">
                @if (session('success') || session('error') || session('warning') || session('info'))
                    <script type="application/json" id="cbt-flash">
                        {!! json_encode(array_filter([
                            'success' => session('success'),
                            'error' => session('error'),
                            'warning' => session('warning'),
                            'info' => session('info'),
                        ]), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
                    </script>
                @endif

                {{-- Judul dipindah ke area form: di ponsel panel brand hilang,
                     jadi identitas halaman harus tampil di sini. --}}
                <div class="mb-8">
                    <p class="text-label font-semibold uppercase tracking-widest text-brand-ink">CBT</p>
                    <h1 class="mt-2 text-display font-bold">{{ $title ?? 'Masuk' }}</h1>
                    <p class="mt-2 text-sm text-secondary">{{ $subtitle ?? 'Silakan masuk untuk melanjutkan' }}</p>
                </div>

                <div class="cbt-card">
                    {{ $slot }}
                </div>
            </div>
        </div>
    </div>

    <div id="toast-container"
         class="pointer-events-none fixed bottom-6 right-6 z-50 flex w-full max-w-sm flex-col gap-2"
         role="status"
         aria-live="polite"></div>

    @stack('scripts')
</body>
</html>
