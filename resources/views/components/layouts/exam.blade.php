<!DOCTYPE html>
{{--
  Layout Ruang Ujian Siswa — DESIGN_SYSTEM.md § 10.

  Fokus penuh pada teks soal: tanpa sidebar, tanpa navigasi aplikasi.
  Header memakai NAVY brand (identitas ujian + timer), konten di latar
  `page`, dan navigasi soal ditaruh di kolom kanan yang sticky pada
  layar besar.

  Rangka ini hanya shell; isi soal & logika anti-cheat dibangun oleh
  `resources/views/exam/room.blade.php` + `resources/js/exam/*`.

  Catatan keamanan (DESIGN_SYSTEM.md § 10): konsep keamanan di ruang
  ujian TIDAK boleh jadi dekorasi murni. Sampai sub-tahap 1B3 (deteksi
  & blokir) hidup, tidak ada klaim "Lock Screen aktif" yang boleh
  ditampilkan — angka dan jatah pelanggaran juga sengaja tidak
  ditampilkan (Catatan Teknis № 25).
--}}
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ isset($title) ? $title.' · '.config('app.name') : config('app.name') }}</title>

    @include('partials.head-icons')

    {{--
      Petunjuk cache untuk peramban lama. Bukan penjaga utama: Chrome
      tetap memakai bfcache untuk respons `no-store`, jadi halaman lama
      bisa dihidupkan lagi lewat Back tanpa request. Pemaksa reload-nya
      ada di `resources/js/navigation.js` (`pageshow` + `persisted`).
    --}}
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
<body class="exam-body exam-guard min-h-full bg-page font-sans text-primary">
    <script>
        (() => {
            const stored = localStorage.getItem('theme');
            if (stored === 'dark') {
                document.documentElement.classList.add('dark');
            }
        })();
    </script>

    <div class="mx-auto flex min-h-screen w-full max-w-6xl flex-col">
        {{--
          Baris atas NAVY: identitas ujian di kiri, kontrol & timer di kanan.

          `sticky top-0` WAJIB, bukan hiasan (DESIGN_SYSTEM.md § 23, Mobile:
          "Timer must remain visible"). Satu soal uraian saja sudah bisa lebih
          panjang dari tinggi layar ponsel, jadi tanpa ini header ikut ter-scroll
          dan siswa kehilangan sisa waktu tepat di saat paling dibutuhkan.
          `z-20` membuat baris ini menumpuk di atas konten, dan `flex-wrap`
          menjaga barisnya tetap rapat pada layar 375px.
        --}}
        <header class="sticky top-0 z-20 bg-brand text-white">
            <div class="flex flex-wrap items-center justify-between gap-4 px-4 py-4 sm:px-6">
                <div class="min-w-0">
                    <h1 class="truncate text-lg font-semibold text-white">{{ $examTitle ?? 'Ujian' }}</h1>
                    <p class="text-caption text-white/70">{{ $examMeta ?? '' }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    {{-- Slot untuk kontrol ukuran teks (aksibilitas, § 10) --}}
                    @isset($textSizeControls)
                        {{ $textSizeControls }}
                    @endisset

                    {{-- Timer disinkronkan dengan `exam_sessions.deadline` di server --}}
                    @isset($timer)
                        {{ $timer }}
                    @endisset
                </div>
            </div>
        </header>

        {{-- Konten: soal + kolom navigasi nomor diaduk oleh room.blade.php --}}
        <main class="flex-1 px-4 py-6 sm:px-6">
            {{ $slot }}
        </main>

        {{-- Navigasi antar soal + tombol aksi --}}
        @isset($navigation)
            <footer class="border-t border-line px-4 py-4 sm:px-6">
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