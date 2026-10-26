<!DOCTYPE html>
{{--
  Layout dasbor (Admin, Guru, Siswa) — DESIGN_SYSTEM.md § 4 & § 23.

  Komposisi: sidebar NAVY di kiri + area konten di kanan. Latar area
  konten memakai `page` (#F7F8FA) dan semua kartu memakai `neutral`
  (putih) — kontras kartu-vs-latar itulah yang menjaga "putih abu-abu"
  tetap terbaca tanpa drop shadow tebal.

  Bandingkan `layouts/guest` dan `layouts/exam`: ketiga layout berbagi
  token yang sama persis dari `resources/css/app.css`.

  Chrome navigasi bersifat PERSISTEN: sidebar `sticky` di `lg`+ (lihat
  `partials/sidebar.blade.php`) dan topbar `sticky` di semua breakpoint
  (lihat `partials/topbar.blade.php`). Body tetap menjadi scroll container
  -- sengaja TIDAK memakai shell `h-screen overflow-hidden`, karena
  body-lock di `modal.js`/`sidebar.js` bergantung pada body sebagai
  elemen yang digulir.
--}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · '.config('app.name') : config('app.name') }}</title>

    @include('partials.head-icons')

    {{--
      Petunjuk cache untuk peramban lama. Sejak Chrome tetap memakai
      bfcache untuk respons `no-store`, meta ini TIDAK cukup mencegah
      halaman dibuka lagi lewat Back setelah logout. Penjaga yang
      sebenarnya ada di `resources/js/navigation.js` (reload saat
      `pageshow` dengan `persisted === true`).
    --}}
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">

    {{--
      Token CSRF untuk seluruh request AJAX. Endpoint ruang ujian berada
      di dalam grup middleware `web` (bukan `routes/api.php`) justru
      karena wajib dilindungi CSRF -- jadi setiap fetch() dari
      resources/js wajib mengirim header ini, kalau tidak akan kena 419.
    --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
    @stack('head')
</head>
<body class="min-h-full bg-page font-sans text-primary">
    {{--
      Terapkan tema sebelum render supaya tidak ada "flash" warna putih
      pada mode gelap. Harus inline & blocking.
    --}}
    <script>
        (() => {
            const stored = localStorage.getItem('theme');
            const prefersDark = window.matchMedia('(prefers-color-scheme: dark)').matches;
            if (stored === 'dark' || (!stored && prefersDark)) {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    <div class="flex min-h-screen">
        @include('partials.sidebar')

        <div class="flex min-w-0 flex-1 flex-col">
            @include('partials.topbar')

            <main class="flex-1 px-4 py-6 lg:px-10 lg:py-8">
                <div class="mx-auto w-full max-w-7xl">
                    @isset($title)
                        <header class="mb-8">
                            <h1 class="text-h1 font-bold tracking-display">{{ $title }}</h1>
                            @isset($subtitle)
                                <p class="mt-1 text-sm text-secondary">{{ $subtitle }}</p>
                            @endisset
                        </header>
                    @endisset

                    {{ $slot }}
                </div>
            </main>
        </div>
    </div>

    {{-- Flash message session, dibaca app.js lalu dirender sebagai toast --}}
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

    {{-- Wadah notifikasi global (diisi oleh resources/js/toast.js) --}}
    <div id="toast-container"
         class="pointer-events-none fixed bottom-6 right-6 z-50 flex w-full max-w-sm flex-col gap-2"
         role="status"
         aria-live="polite"></div>

    @stack('scripts')
</body>
</html>