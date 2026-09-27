<!DOCTYPE html>
{{-- Layout halaman autentikasi: satu kartu di tengah, tanpa navigasi. --}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · '.config('app.name') : config('app.name') }}</title>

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
<body class="min-h-full bg-surface font-sans text-primary">
    <div class="flex min-h-screen items-center justify-center px-6 py-12">
        <div class="w-full max-w-md">
            @if (session('success') || session('error') || session('info'))
                <script type="application/json" id="cbt-flash">
                    {!! json_encode(array_filter([
                        'success' => session('success'),
                        'error' => session('error'),
                        'info' => session('info'),
                    ]), JSON_UNESCAPED_UNICODE | JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT) !!}
                </script>
            @endif

            <div class="mb-8 text-center">
                <p class="text-label font-semibold uppercase tracking-widest text-tertiary">CBT</p>
                <h1 class="mt-2 text-display font-bold">{{ config('app.name') }}</h1>
                <p class="mt-2 text-sm text-secondary">{{ $subtitle ?? 'Silakan masuk untuk melanjutkan' }}</p>
            </div>

            <div class="cbt-card">
                {{ $slot }}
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
