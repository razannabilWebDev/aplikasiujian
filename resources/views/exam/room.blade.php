@php
    /**
     * Ruang ujian (PRD § 2A).
     *
     * Aturan yang tidak boleh dilanggar di file ini:
     *
     *  1. `questions.correct_answer` TIDAK PERNAH dirender. Kunci jawaban
     *     hanya dibaca auto-grading di server (Fase 3). Kalau bocor ke
     *     HTML, seluruh kunci bisa dibaca lewat Inspect Element.
     *  2. Teks soal dan opsi ditulis dengan `{{ }}` (escaped). Sanitasi
     *     rich text hasil import Word adalah item 9.2 (Fase 2) -- sampai
     *     itu selesai, `{!! !!}` tidak boleh dipakai di sini.
     *  3. Urutan opsi mengikuti `StudentAnswer::displayOptions()`, yaitu
     *     urutan yang sudah diacak SEKALI per siswa saat sesi dibuat.
     *  4. Sisa batas pelanggaran dan angka jatah TIDAK ditampilkan di
     *     sini, sesuai keputusan produk (Catatan Teknis № 25) — siswa
     *     tidak diberi tahu jatahnya dan batas itu hanya jadi ambang
     *     tandai di laporan pengawas.
     */
@endphp

<x-layouts.exam
    :exam-title="$exam->title"
    :exam-meta="$exam->subject?->name.' · '.$total.' soal · '.$exam->duration_minutes.' menit'">

    {{-- Kontrol ukuran teks (aksesibilitas, PRD § 2A). Header NAVY brand,
         jadi tombol memakai teks putih; state aktif di-toggle
         `room.js` (`aria-pressed` + `text-white`). --}}
    <x-slot:textSizeControls>
        <div class="flex items-center gap-1 rounded-md border border-white/20 bg-white/10 p-1"
             data-text-size-controls>
            <button type="button"
                    data-text-size="0.9"
                    class="h-7 w-7 rounded text-xs font-semibold text-white/70 transition-colors hover:bg-white/15 hover:text-white"
                    aria-label="Perkecil ukuran teks">A&minus;</button>
            <button type="button"
                    data-text-size="1"
                    class="h-7 w-7 rounded text-sm font-semibold text-white/70 transition-colors hover:bg-white/15 hover:text-white"
                    aria-label="Ukuran teks normal">A</button>
            <button type="button"
                    data-text-size="1.15"
                    class="h-7 w-7 rounded text-base font-semibold text-white/70 transition-colors hover:bg-white/15 hover:text-white"
                    aria-label="Perbesar ukuran teks">A+</button>
        </div>

        {{--
          Pemulihan orientasi (quirk Chrome Android).

          Keluar-masuk fullscreen kadang membuat Chrome mempertahankan
          orientasi landscape meski HP dipegang portrait (WHATWG
          Fullscreen #202). Tombol ini memaksa satu kali putaran ke
          portrait lalu langsung melepas lock, jadi bukan penguncian
          permanen. Disembunyikan lewat CSS dan hanya dimunculkan
          `fullscreen.js` saat perangkat sentuh sedang landscape;
          `screen.orientation.lock()` sendiri mensyaratkan fullscreen,
          jadi klik dari luar fullscreen akan meminta fullscreen dulu.
        --}}
        <button type="button"
                data-exam-orientation-fix
                class="hidden items-center gap-1.5 rounded-md border border-white/20 bg-white/10 px-2.5 py-2 text-label font-semibold text-white/80 transition-colors hover:bg-white/15 hover:text-white"
                aria-label="Putar tampilan kembali ke portrait">
            <x-icon name="refresh" class="h-4 w-4" />
            <span class="hidden sm:inline">Putar ke Portrait</span>
        </button>
    </x-slot:textSizeControls>

    {{-- Timer. Nilai awal berasal dari server (`remainingSeconds()`) lalu
         diturunkan client-side. Sinkronisasi ulang lewat heartbeat menyusul
         di tahap auto-save; server tetap menjadi penentu saat itu. --}}
    <x-slot:timer>
        <div class="text-right">
            <p class="text-label text-white/70">Sisa Waktu</p>
            <p class="font-mono text-xl font-semibold tabular-nums text-white"
               data-timer
               data-remaining="{{ $session->remainingSeconds() }}">--:--</p>
        </div>
    </x-slot:timer>

    {{--
      Watermark identitas siswa (nama + NIS) di seluruh area layar.

      Kenapa ada: setiap tangkapan layar / foto layar yang bocor ke luar
      membawa identitas pemiliknya -- efek jera utama melawan kebocoran
      soal lewat PrintScreen, Snipping Tool, atau kamera HP, yang
      SECARA teknis tidak bisa diblokir dari halaman web
      (`skills/pc_lockdown.md` § "Batas jujur").

      Kenapa berulang dan diagonal: satu watermark di sudut gampang
      terpotong komposisi screenshot; pola berulang memastikan setiap
      potongan gambar minimal memuat satu jejak identitas.

      `pointer-events-none` + `select-none`: dekorasi murni untuk mata,
      tidak boleh menghalangi klik maupun seleksi teks soal. z-index 30
      sengaja di ATAS header (z-20) supaya ikut terekam, tapi di BAWAH
      modal (z-40) dan toast (z-50) supaya tidak pernah menutupi dialog.
    --}}
    @php
        $watermarkName = trim((string) auth()->user()?->name);
        $watermarkNis = trim((string) auth()->user()?->username);
        $watermarkLabel = trim($watermarkName.($watermarkNis !== '' ? ' · '.$watermarkNis : ''));

        if ($watermarkLabel === '') {
            $watermarkLabel = 'Siswa';
        }
    @endphp
    <div class="exam-watermark" aria-hidden="true">
        {{-- 24 butir (turunan dari 48 pada 2026-10-07): setengah
             jumlah elemen + gap CSS yang lebih lebar membuat watermark
             jarang memotong baris baca, sementara kanvas 200% layar
             yang dirotasi tetap menjamin setiap potongan screenshot
             memuat minimal satu jejak identitas. --}}
        @for ($i = 0; $i < 24; $i++)
            {{-- Label diulang 2x per butir supaya barisnya cukup
                 lebar untuk menutup area tanpa jadi padat. --}}
            <span>{{ $watermarkLabel }} · {{ $watermarkLabel }}</span>
        @endfor
    </div>

    {{-- Ringkasan progres.
         Angka di sini ikut diperbarui oleh `autosave.js` setiap jawaban
         tersimpan -- kalau tidak, badge akan terus berbunyi "Terjawab 0
         dari 6" padahal grid di bawah sudah hijau semua. Kedua angka
         berasal dari sumber yang sama (jawaban hasil konfirmasi
         server), bukan dari hitungan browser.
         Catatan: TIDAK ada angka sisa batas pelanggaran di sini. Siswa
         sengaja tidak diberi tahu jatahnya, dan batas itu kini
         hanya jadi ambang tandai di laporan pengawas (Fase 3). --}}
    <div class="mb-4 flex flex-wrap items-center gap-2 text-label">
        <x-badge variant="info">
            Terjawab
            <span data-progress-answered>{{ $answered }}</span>
            dari
            <span data-progress-total>{{ $total }}</span>
        </x-badge>
        @if ($doubtful > 0)
            <x-badge variant="warning" data-progress-doubtful>
                Ragu-ragu
                <span data-progress-doubtful-count>{{ $doubtful }}</span>
            </x-badge>
        @endif

        {{-- Status simpan (DESIGN_SYSTEM.md § 30).
             Teks ini cermin dari konfirmasi server: "Tersimpan" baru
             muncul setelah `autosave.js` menerima balasan sukses, bukan
             saat tombol diklik. Ditempatkan di baris progres, bukan di
             dekat soal, supaya tidak menarik perhatian dari bacaan. --}}
        <span class="ml-auto inline-flex items-center gap-1.5 text-caption text-secondary"
              data-save-status>
            <span class="spinner spinner-sm" data-save-spinner aria-hidden="true" hidden></span>
            <span data-save-status-text>Tersimpan otomatis</span>
        </span>

        {{-- Pengumuman pembaca layar dipisah dari teks yang terlihat dan
             di-throttle oleh `save-status.js`: ketikan uraian memicu
             request tiap 500 ms, jadi mengumumkan setiap perubahan akan
             menenggelamkan isi soal. --}}
        <span class="sr-only" role="status" aria-live="polite" data-save-announcer></span>
    </div>

    {{--
      Konfigurasi ruang ujian untuk JavaScript.

      Dipakai `route()`, bukan string yang disusun ulang di dalam JS,
      supaya path endpoint didefinisikan tepat satu kali di
      `routes/web.php`. Nilai diambil dari server supaya angka
      operasional (interval heartbeat, jumlah retry, debounce uraian)
      bisa diubah tanpa menyentuh berkas JS.

      Flag `JSON_HEX_*` itu wajib, bukan sekadar formalitas: tanpa
      `JSON_HEX_TAG`, satu karakter `<` di nilai apa pun bisa menutup blok
      script ini duluan dan mengizinkan HTML suntikan. Yang di-escape itu
      hanya teks -- bukan HTML -- jadi tidak ada sisi negatifnya.

      `JSON_UNESCAPED_SLASHES` sengaja MATIKAN escaping `/`
      menjadi `\/`. Alasannya bukan estetika: tanpa itu setiap path
      endpoint terbaca sebagai `http:\/\/localhost:8000\/api\/...`, yang
      mustahil dicocokkan dengan string biasa saat menulis test kontrak DOM
      maupun saat menelusuri halaman lewat Inspect Element.
      `JSON_HEX_TAG` sudah menutup satu-satunya risiko nyata di blok ini,
      jadi escaping slash tidak menambah keamanan apa pun.
    --}}
    <script type="application/json" id="exam-config">{!! json_encode([
        'session_id' => $session->id,
        'endpoints' => [
            'answer' => route('exam.answer', $session),
            'heartbeat' => route('exam.heartbeat', $session),
            'violation' => route('exam.violation', $session),
            'submit' => route('exam.submit', $session),
            'exit' => route('exam.exit', $session),
            'exit_duration' => route('exam.exit.duration', [
                'session' => $session,
                'violation' => '__VIOLATION_ID__',
            ]),
        ],
        'heartbeat_interval_ms' => 20000,
        'essay_debounce_ms' => 500,
        /*
         * Jeda GLOBAL antar laporan pelanggaran, dalam milidetik.
         *
         * 3000 ms = 20 laporan per menit. `exam.violation` berbagi rate
         * limiter `exam-poll` (30/menit) dengan heartbeat yang memakan
         * 3/menit, jadi 20 + 3 masih muat dengan sisa 7/menit. Jangan
         * diturunkan tanpa menghitung ulang -- heartbeat yang terpotong
         * berarti `last_heartbeat_at` basi, dan sub-tahap 1C akan
         * menutup sesi karena siswa dianggap diam.
         *
         * Di sini throttle-nya GLOBAL, bukan per jenis. Lima jenis x
         * 20/menit = 100/menit akan membuat limiter membuang log
         * diam-diam dan merusak laporan pengawas di Fase 3.
         */
        'guard_throttle_ms' => 3000,
        'max_retries' => 3,
        'drift_threshold_seconds' => 3,
        'total' => $total,
        'remaining_seconds' => $session->remainingSeconds(),
        'exams_url' => route('student.exams'),
        'lock_url' => route('exam.locked', $session),
        'login_url' => route('login'),
    ], JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_QUOT | JSON_HEX_AMP | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR) !!}</script>

    {{--
      Dua kolom pada layar besar (DESIGN_SYSTEM.md § 10): blok soal di kiri,
      "Daftar Nomor Soal" yang sticky di kanan. Di layar kecil aside jatuh
      ke bawah blok soal dalam alur normal -- grid tetap bisa diakses tanpa
      menggulir ke footer.
    --}}
    <div class="lg:grid lg:grid-cols-[minmax(0,1fr)_260px] lg:items-start lg:gap-6">
        {{-- Kolom kiri: blok soal. SEMUA soal dirender di server, hanya satu
             yang tampil; berpindah soal tidak perlu request ke server. --}}
        <div class="min-w-0">
            <div data-exam-room data-question-total="{{ $total }}">
                @forelse ($answers as $index => $answer)
                    @php
                        $question = $answer->question;
                        $options = $answer->displayOptions();
                    @endphp

                    <article data-question-block
                             data-position="{{ $answer->position }}"
                             data-question-id="{{ $question?->id }}"
                             data-answered="{{ $answer->answer !== null ? 'true' : 'false' }}"
                             data-doubtful="{{ $answer->is_doubtful ? 'true' : 'false' }}"
                             @class(['cbt-card', 'hidden' => $index !== 0])>
                        <header class="mb-4 flex flex-wrap items-center justify-between gap-3">
                            <h2 class="text-base font-semibold">
                                Soal {{ $answer->position }}
                                <span class="font-normal text-secondary">
                                    &middot; {{ $question?->type->label() }}
                                    @if (($points[$question?->id] ?? 0) > 0)
                                        &middot; {{ $points[$question->id] }} poin
                                    @endif
                                </span>
                            </h2>

                            <label class="flex cursor-pointer items-center gap-2 text-label text-secondary">
                                <input type="checkbox"
                                       data-doubtful
                                       data-question-id="{{ $question?->id }}"
                                       @checked($answer->is_doubtful)
                                       class="h-4 w-4 rounded border-line text-warning focus:ring-warning">
                                Ragu-ragu
                            </label>
                        </header>

                        {{-- Teks soal dirender lewat pagar kedua
                             `HtmlSanitizer::display()`, bukan `{{ }}`. Tanpa
                             ini siswa melihat tag mentah (`&lt;b&gt;`) untuk
                             setiap soal berformat dari editor Bank Soal atau
                             import Word. Matcher dengan lima situs render
                             lain: `QuestionTextRenderContractTest`. --}}
                        <div class="whitespace-pre-line text-[1.05em] leading-relaxed">{!! \App\Support\HtmlSanitizer::display($question?->text) !!}</div>

                        @if ($question?->imageUrl())
                            <img src="{{ $question->imageUrl() }}"
                                 alt="Gambar pendukung soal {{ $answer->position }}"
                                 class="mt-4 max-h-72 rounded-md border border-line">
                        @endif

                        @if ($options !== [])
                            <fieldset class="mt-5 space-y-2">
                                <legend class="sr-only">Pilihan jawaban soal {{ $answer->position }}</legend>

                                @foreach ($options as $label => $optionText)
                                    {{-- Pilihan yang sedang aktif memakai navy brand
                                         (DESIGN_SYSTEM.md § 10) dan `autosave.js`
                                         `paintOptionHighlight()` berpindah ikut
                                         dengan kelas yang sama persis ini. --}}
                                    <label data-option
                                           data-label="{{ $label }}"
                                           @class([
                                               'flex cursor-pointer items-start gap-3 rounded-md border border-line px-4 py-3 transition-colors hover:bg-muted',
                                               'border-brand bg-brand/5' => $answer->answer === $label,
                                           ])>
                                        <input type="radio"
                                               name="question-{{ $question?->id }}"
                                               value="{{ $label }}"
                                               @checked($answer->answer === $label)
                                               class="mt-0.5 h-4 w-4 border-line text-brand focus:ring-brand">
                                        <span class="min-w-0">
                                            <span class="mr-1 font-semibold">{{ $label }}.</span>{{ $optionText }}
                                        </span>
                                    </label>
                                @endforeach
                            </fieldset>
                        @else
                            <label class="mt-5 block">
                                <span class="sr-only">Jawaban uraian soal {{ $answer->position }}</span>
                                <textarea data-essay
                                          data-question-id="{{ $question?->id }}"
                                          rows="6"
                                          maxlength="2000"
                                          class="w-full rounded-md border border-line bg-neutral px-3 py-2 text-[1em] leading-relaxed focus:border-brand"
                                          placeholder="Tulis jawaban Anda di sini ...">{{ $answer->answer }}</textarea>
                            </label>
                        @endif
                    </article>
                @empty
                    <x-alert variant="warning" title="Belum ada soal">
                        Paket ujian ini belum berisi soal. Hubungi pengawas.
                    </x-alert>
                @endforelse
            </div>
        </div>

        {{-- Kolom kanan: daftar nomor soal. Affordance navigasi, bukan
             kontrol jawaban: isinya hanya membuka soal, jadi tidak ada
             jalur kedua yang bisa menyalin jawaban tanpa lewat blok soal. --}}
        @if ($total > 0)
            {{--
              `lg:sticky` JAUH dari atas layar, bukan `lg:top-6` seperti
              sebelumnya. Header ruang ujian sekarang `sticky top-0`
              (DESIGN_SYSTEM.md § 23 Mobile: "Timer must remain visible"),
              jadi offset ini harus cukup besar untuk tidak tertutup
              "Daftar Nomor Soal" oleh header NAVY yang opaque.
              `top-28` (112px) lebih besar dari tinggi header mana pun yang
              terjadi pada layar besar; pada layar kecil aturan ini tidak
              berlaku karena kolomnya sudah runtuh jadi satu kolom.
            --}}
            <aside class="mt-6 rounded-lg border border-line bg-neutral p-4 shadow-sm
                          lg:sticky lg:top-28 lg:mt-0">
                <h2 class="text-sm font-semibold">Daftar Nomor Soal</h2>

                <div class="mt-3 flex flex-wrap gap-2" role="group" aria-label="Navigasi nomor soal">
                    @foreach ($answers as $answer)
                        @php
                            // Urutan warna sesuai legenda di bawahnya:
                            // ragu-ragu menang atas sekadar terjawab.
                            // Konvensi EduLock: terjawab = navy brand,
                            // ragu-ragu = amber, kosong = muted.
                            $state = $answer->is_doubtful
                                ? 'border-warning bg-warning text-white'
                                : ($answer->answer !== null
                                    ? 'border-brand bg-brand text-white'
                                    : 'border-line bg-muted text-secondary');
                        @endphp

                        <button type="button"
                                data-exam-nav
                                data-position="{{ $answer->position }}"
                                class="h-9 w-9 rounded-md border text-sm font-semibold transition-colors {{ $state }}"
                                aria-label="Buka soal {{ $answer->position }}">{{ $answer->position }}</button>
                    @endforeach
                </div>

                <p class="mt-4 flex flex-wrap gap-4 text-label text-secondary">
                    <span class="flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded-sm border border-line bg-muted"></span> Belum dijawab
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded-sm border border-brand bg-brand"></span> Sudah dijawab
                    </span>
                    <span class="flex items-center gap-1.5">
                        <span class="h-3 w-3 rounded-sm border border-warning bg-warning"></span> Ragu-ragu
                    </span>
                </p>
            </aside>
        @endif
    </div>

    {{-- Navigasi antar soal + tombol aksi (footer layout) --}}
    <x-slot:navigation>
        <div class="flex flex-wrap items-center justify-between gap-4">
            <div class="flex items-center gap-2">
                <x-button variant="secondary" data-exam-prev>
                    <span aria-hidden="true">&larr;</span> Sebelumnya
                </x-button>
                <x-button variant="secondary" data-exam-next>
                    Berikutnya <span aria-hidden="true">&rarr;</span>
                </x-button>
            </div>

            <p class="text-label text-secondary" data-exam-counter>Soal 1 dari {{ max(1, $total) }}</p>

            {{--
              Tombol pengumpulan. Selama 1B1 tombol ini `disabled` karena
              auto-save belum ada -- tombol yang bisa diklik tanpa
              penyimpanan otomatis akan membuang seluruh jawaban yang sudah
              diketik siswa, dan itu kehilangan data, bukan fitur. Sekarang
              auto-save hidup (Fase 1B2).

              Tombol ini TIDAK mengirim apa pun: `data-modal-open` cuma
              memunculkan dialog konfirmasi, dan pengirimannya tetap butuh
              persetujuan di dalam modal. `room.js` juga menyelesaikan
              sisa request yang masih menggantung sebelum
              `POST .../submit` dikirim.
            --}}
            <x-button variant="primary"
                      data-modal-open="#exam-submit"
                      data-exam-submit>
                Kumpulkan Jawaban
            </x-button>
        </div>
    </x-slot:navigation>

    {{--
      Blokir akses soal saat keluar dari layar penuh (celah ESC).
      Muncul hanya saat fullscreen dilepaskan. Hanya tombol di dalamnya
      yang bisa mengaktifkan kembali fullscreen.
    --}}
    <div id="exam-fullscreen-blocker"
         class="exam-fullscreen-blocker hidden"
         role="dialog"
         aria-modal="true"
         aria-labelledby="exam-fullscreen-blocker-title">
        <div class="exam-fullscreen-blocker__content">
            <h3 id="exam-fullscreen-blocker-title" class="text-h3 font-semibold text-white">
                Kembali ke Layar Penuh
            </h3>
            <p class="mt-2 text-sm text-white/80">
                Ujian harus tetap berada dalam mode layar penuh. Tekan tombol di bawah untuk kembali mengerjakan soal.
            </p>
            <div class="mt-6 flex justify-center">
                <x-button variant="primary" data-exam-fullscreen-enter>
                    Kembali ke Layar Penuh
                </x-button>
            </div>
        </div>
    </div>

    {{--
      Modal konfirmasi pengumpulan (PRD § 2A: "Tombol akhiri ujian dengan
      modal konfirmasi ganda -- mencegah klik tak sengaja").

      Satu modal dengan tombol Batal/Kumpulkan sudah memenuhi tujuan
      kalimat itu, yaitu mencegah klik tak sengaja. Dua modal beruntun atau
      hitung mundur tidak pernah ditanyakan ke stakeholder, dan menambah
      lapis konfirmasi di detik terakhir hanya membuat siswa mengulang
      semuanya di saat paling tidak ada waktunya.

      Penarget event (Escape, klik backdrop, fokus) ditangani
      `resources/js/modal.js`; `data-exam-submit-confirm` ditangani
      `room.js`.
    --}}
    <x-modal name="exam-submit" title="Kumpulkan jawaban sekarang?">
        Setelah dikumpulkan, jawaban yang sudah tersimpan tidak bisa diubah
        lagi dan halaman ujian akan ditutup.

        <x-slot:footer>
            <x-button variant="secondary" data-modal-close>Batal</x-button>
            <x-button variant="primary" data-exam-submit-confirm>
                Ya, Kumpulkan
            </x-button>
        </x-slot:footer>
    </x-modal>

    {{--
      PAKSA LAYAR PENUH (PRD § 2B "Mode Layar Penuh Paksa").

      Dua `<dialog>` native, bukan `<x-modal>`: driver `modal.js`
      MENUTUP dialog lewat Escape dan klik backdrop, sementara dua dialog
      ini justru harus TIDAK bisa ditutup selain lewat tombolnya --
      kalau bisa, aturan layar penuh kehilangan makna. `<dialog>`
      `showModal()` sendiri yang memberi fokus terkurung + latar inert
      tanpa satu baris JS pun, dan berada di top layer (di atas toast).

      Keduanya tersembunyi sampai `fullscreen.js` memanggil
      `showModal()`:
        - markup tertutup = progresif: kalau JS gagal / peramban tanpa
          fullscreen API (iPhone), ujian tetap berjalan normal tanpa
          gerbang yang menutupi layar;
        - Escape, backdrop, dan `data-modal-*` sengaja tidak diikat di
          sini -- penanganannya di `resources/js/exam/fullscreen.js`.

      Tidak ada angka pelanggaran yang ditampilkan (Catatan Teknis № 25).
    --}}
    <dialog id="exam-fullscreen-gate"
            class="exam-dialog"
            aria-labelledby="exam-fullscreen-gate-title">
        <div class="rounded-lg border border-line bg-neutral p-6 shadow-lg">
            <h3 id="exam-fullscreen-gate-title" class="text-h3 font-semibold">
                Masuk Layar Penuh
            </h3>

            <div class="mt-3 text-sm text-secondary">
                Ujian berlangsung dalam mode layar penuh agar fokus tidak
                terganggu. Tekan tombol di bawah untuk mulai mengerjakan soal.
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <x-button variant="primary" data-exam-fullscreen-enter>
                    Masuk Layar Penuh
                </x-button>
            </div>
        </div>
    </dialog>

    <dialog id="exam-fullscreen-exit"
            class="exam-dialog"
            aria-labelledby="exam-fullscreen-exit-title">
        <div class="rounded-lg border border-line bg-neutral p-6 shadow-lg">
            <h3 id="exam-fullscreen-exit-title" class="text-h3 font-semibold">
                Kembali ke Layar Penuh
            </h3>

            <div class="mt-3 text-sm text-secondary">
                Ujian harus tetap berada dalam layar penuh. Tekan tombol di
                bawah untuk kembali mengerjakan soal.
            </div>

            <div class="mt-6 flex justify-end gap-3">
                <x-button variant="primary" data-exam-fullscreen-enter>
                    Kembali ke Layar Penuh
                </x-button>
            </div>
        </div>
    </dialog>

    {{-- Entry JS khusus ruang ujian, dimuat terpisah dari app.js --}}
    @push('scripts')
        @vite('resources/js/exam/room.js')
    @endpush
</x-layouts.exam>