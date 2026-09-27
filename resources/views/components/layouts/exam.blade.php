<!DOCTYPE html>
{{--
  Layout Ruang Ujian Siswa — tanpa sidebar, fokus penuh pada teks soal.
  design.md: "Antarmuka ujian bebas distraksi", CTA biru (tertiary) untuk navigasi.
  Rangka ini hanya shell; isi soal & logika anti-cheat dibangun di Fase 1 (PRD).
--}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · '.config('app.name') : config('app.name') }}</title>

    {{-- Room ujian tidak boleh di-cache/disimpan halaman sebelumnya --}}
    <meta http-equiv="Cache-Control" content="no-store, no-cache, must-revalidate">

    {{--
      WAJIB ada di layout ini. Auto-save jawaban, log pelanggaran, dan
      heartbeat semuanya endpoint di grup middleware `web` (bukan
      `routes/api.php`) supaya terlindungi CSRF (PRD § 4). Tanpa meta tag
      ini, ruang ujian tidak punya cara mengirim token -- setiap POST akan
      kena 419 dan auto-save mati total.
    --}}
    <meta name="csrf-token" content="{{ csrf_token() }}">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @fonts
    @stack('head')
</head>
{{--
  `exam-guard` mematikan seleksi teks di seluruh ruang ujian (sub-tahap
  1B3a). Ditaruh di sini, bukan disisipkan dari JavaScript, supaya
  blokirnya aktif sejak CSS pertama dimuat -- `guard.js` baru selesai
  setelah DOM siap, dan ada celah di antaranya.

  Aturan pengecualian untuk `textarea` ada di `resources/css/app.css`
  pada blok `.exam-guard`, dan wajib selalu ikut: tanpa itu siswa tidak
  bisa menyorot teks jawabannya sendiri di soal uraian.
--}}
<body class="exam-body exam-guard min-h-full bg-neutral font-sans text-primary">
    <script>
        (() => {
            const stored = localStorage.getItem('theme');
            if (stored === 'dark') {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    <div class="mx-auto flex min-h-screen w-full max-w-5xl flex-col px-6 py-6">
        {{-- Bilah atas: identitas ujian, timer, status pengawas --}}
        <header class="flex flex-wrap items-center justify-between gap-4 border-b border-line pb-4">
            <div class="min-w-0">
                <h1 class="truncate text-lg font-semibold">{{ $examTitle ?? 'Ujian' }}</h1>
                <p class="text-label text-secondary">
                    {{ $examMeta ?? '' }}
                </p>
            </div>

            <div class="flex items-center gap-3">
                {{-- Slot untuk kontrol ukuran teks (aksesibilitas, PRD § 2A) --}}
                @isset($textSizeControls)
                    {{ $textSizeControls }}
                @endisset

                {{-- Timer disinkronkan dengan `exam_sessions.deadline` di server --}}
                @isset($timer)
                    {{ $timer }}
                @endisset
            </div>
        </header>

        <main class="flex-1 py-6">
            {{ $slot }}
        </main>

        {{-- Navigasi soal + tombol aksi --}}
        @isset($navigation)
            <footer class="border-t border-line pt-4">
                {{ $navigation }}
            </footer>
        @endisset
    </div>

    <div id="toast-container"
         class="pointer-events-none fixed bottom-6 right-6 z-50 flex w-full max-w-sm flex-col gap-2"
         role="status"
         aria-live="polite"></div>

    @stack('scripts')
</body>
</html>
