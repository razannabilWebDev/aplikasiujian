@php
    /**
     * Daftar ujian yang sedang terbuka untuk siswa.
     *
     * PENTING: halaman ini TIDAK menyediakan tombol "Mulai" per baris.
     * Satu-satunya jalan masuk ke ruang ujian adalah kode token yang
     * diberikan pengawas (PRD § 2E). Kalau tombolnya ada, token berhenti
     * menjadi syarat akses.
     *
     * Baris nilai pada "Riwayat Ujian Saya" mengikuti PRD § 2F
     * ("Visibilitas Nilai"): `exams.show_score` menentukan angka nilai yang
     * dirender, sementara badge STATUS hasil selalu tampil. Siswa berhak tahu
     * dia lulus atau perlu remedial; yang ditahan guru hanyalah angkanya.
     */
    use App\Enums\ResultStatus;
    use App\Support\Poin;
@endphp

<x-layouts.app title="Ujian Tersedia"
               subtitle="Masukkan kode token yang diberikan pengawas untuk masuk ruang ujian.">
    <div class="grid gap-6 lg:grid-cols-3">
        {{-- Kartu masuk token (DESIGN_SYSTEM.md § 9). Logan keamanan diletakkan
             di bagian atas kartu; angka jatah pelanggaran sengaja tidak ada
             (Catatan Teknis № 25). --}}
        <x-card class="lg:col-span-1 overflow-hidden p-0">
            <div class="bg-brand px-6 py-4 text-white">
                <h2 class="flex items-center gap-2 text-base font-semibold">
                    <x-icon name="lock" class="h-5 w-5" />
                    Masuk Ujian
                </h2>
                <p class="mt-1 text-caption text-white/70">
                    Token diberikan pengawas di depan kelas
                </p>
            </div>

            <div class="p-6">
            <form method="POST"
                  action="{{ route('student.exams.start') }}"
                  class="space-y-3"
                  autocomplete="off">
                @csrf

                <x-input name="token"
                         label="Kode Token"
                         :error="$errors->first('token')"
                         hint="6 karakter, contoh: DEMO01"
                         maxlength="6"
                         pattern="[A-Za-z0-9]{6}"
                         autocapitalize="characters"
                         spellcheck="false"
                         required
                         autofocus
                         placeholder="......"
                         input-class="text-center font-mono text-lg uppercase tracking-[0.35em]" />

                <div class="w-full">
                    <x-button type="submit" class="w-full" data-loading-label="Memeriksa token…">Masuk Ruang Ujian</x-button>
                </div>
            </form>

            <p class="mt-4 text-label text-secondary">
                Waktu mulai dihitung sejak Anda menekan tombol di atas dan
                tidak dapat diulang.
            </p>

            <div class="mt-4 border-t border-line pt-4">
                <p class="text-caption text-secondary">
                    Jawaban tersimpan otomatis, kunci tidak pernah ditampilkan,
                    dan pengumpulan selalu lewat konfirmasi ganda.
                </p>
            </div>
            </div>
        </x-card>

        {{-- Daftar ujian terbuka (informatif) --}}
        <div class="lg:col-span-2">
            <x-card :padded="false">
                <h2 class="border-b border-line px-6 py-4 text-base font-semibold">
                    Ujian yang Sedang Berlangsung
                </h2>

                @if ($exams->isEmpty())
                    <p class="px-6 py-8 text-sm text-secondary">
                        Belum ada ujian yang sedang berlangsung. Hubungi pengawas
                        bila Anda seharusnya mengerjakan ujian sekarang.
                    </p>
                @else
                    <ul class="divide-y divide-line">
                        @foreach ($exams as $exam)
                            <li class="flex flex-wrap items-start justify-between gap-4 px-6 py-4">
                                <div class="min-w-0">
                                    <p class="font-semibold">{{ $exam->title }}</p>
                                    <p class="mt-1 text-label text-secondary">
                                        {{ $exam->subject?->name }}
                                        &middot; {{ $exam->questions_count }} soal
                                        &middot; {{ $exam->duration_minutes }} menit
                                    </p>
                                    <p class="mt-1 text-label text-secondary">
                                        Ditutup {{ $exam->end_time->translatedFormat('d M Y H:i') }}
                                    </p>
                                </div>

                                @if ($exam->student_sessions_count > 0)
                                    <x-badge variant="success">Sudah kamu mulai</x-badge>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-card>

            {{--
              Riwayat sesi milik siswa sendiri.

              `violation_count` SENGAJA tidak dirender di sini. Dulu baris
              "N pelanggaran" muncul per sesi, termasuk sesi yang sedang
              berjalan -- jadi siswa bisa memantau angka itu naik sendiri
              lewat halaman riwayat, walaupun dashboard. Angka ini bukan
              "jatah" yang harus disembunyikan, tapi catatan atas namanya,
              dan keputusannya adalah siswa tidak diberi tahu (lihat
              `DashboardController::student()`).
            --}}
            @if ($sessions->isNotEmpty())
                <x-card class="mt-6" :padded="false">
                    <h2 class="border-b border-line px-6 py-4 text-base font-semibold">
                        Riwayat Ujian Saya
                    </h2>

                    <ul class="divide-y divide-line">
                        @foreach ($sessions as $item)
                            @php
                                /*
                                 * Dihitung sekali per baris, bukan di dalam
                                 * tiap `@if`: `fromSession()` membaca
                                 * agregat `answers_ungraded` dan
                                 * `passing_score`, jadi memanggilnya dua kali
                                 * hanya demi satu badge berarti mengulang
                                 * pekerjaan yang sama.
                                 *
                                 * `$hasil` null berarti sesi belum dinilai,
                                 * jadi tidak ada angka maupun status hasil
                                 * untuk ditampilkan. Sesi berjalan belum
                                 * punya `score` sama sekali -- yang belum
                                 * dihitung belum bisa disembunyikan, dan
                                 * menampilkan "Nilai belum dipublikasikan
                                 * guru" di sana akan berboh.
                                 */
                                $hasil = $item->isGraded()
                                    ? ResultStatus::fromSession($item)
                                    : null;

                                $tampilNilai = $hasil !== null && $item->scoreVisibleToStudent();

                                /*
                                 * `percentage()` membagi dengan `max_score`
                                 * seluruh paket, bukan poin yang sudah dinilai,
                                 * jadi sesi beruraian yang belum dinilai tidak
                                 * terlihat 100%.
                                 */
                                $persentase = $tampilNilai
                                    ? ResultStatus::percentage($item)
                                    : null;

                                /*
                                 * Kalimatnya dirakit utuh di PHP, bukan
                                 * dipecah antarbaris di dalam markup, supaya
                                 * kalimat ini utuh dalam satu tag -- Blade
                                 * dan `assertSee()` sama-sama tidak bisa
                                 * memotongnya di antara baris.
                                 */
                                $teksNilai = match (true) {
                                    ! $tampilNilai => 'Nilai belum dipublikasikan guru',
                                    $persentase === null => 'Nilai '.Poin::format($item->score)
                                        .' dari '.Poin::format($item->max_score).' poin',
                                    default => 'Nilai '.Poin::format($item->score)
                                        .' dari '.Poin::format($item->max_score)
                                        .' poin · '.number_format($persentase, 1, ',', '.').'%',
                                };
                            @endphp

                            <li class="flex flex-wrap items-start justify-between gap-4 px-6 py-4">
                                <div class="min-w-0">
                                    <p class="font-medium">
                                        {{ $item->exam?->title ?? 'Ujian tidak tersedia' }}
                                    </p>
                                    <p class="mt-1 text-label text-secondary">
                                        {{ $item->status->label() }}
                                        &middot; {{ $item->answered_answers_count }} dari
                                        {{ $item->answers_count }} soal terjawab
                                    </p>

                                    @if ($hasil !== null)
                                        {{-- Teks, bukan "—": siswa harus tahu
                                             ini keputusan guru, bukan angka yang
                                             hilang atau gagal dihitung. --}}
                                        <p class="mt-1 text-label text-secondary">{{ $teksNilai }}</p>
                                    @endif
                                </div>

                                <div class="flex flex-wrap items-center gap-2">
                                    @if ($hasil !== null)
                                        {{-- Status hasil tetap muncul saat
                                             angkanya disembunyikan: keputusan
                                             produknya "hanya angka yang
                                             disembunyikan".

                                             `data-result-status` adalah hook
                                             untuk test. Kata "Lulus" juga
                                             muncul di kalimat lain, jadi test
                                             tidak boleh mencari teks label. --}}
                                        <x-badge :variant="$hasil->badgeVariant()"
                                                 :data-result-status="$hasil->value">
                                            {{ $hasil->label() }}
                                        </x-badge>
                                    @endif

                                    @if ($item->status->isLocked())
                                        <x-badge variant="danger">{{ $item->status->label() }}</x-badge>
                                        <x-button :href="route('exam.locked', $item)" variant="secondary" size="sm">
                                            Buka Halaman Kunci
                                        </x-button>
                                    @else
                                        <x-badge :variant="$item->status->isActive() ? 'info' : 'neutral'">
                                            {{ $item->status->label() }}
                                        </x-badge>
                                    @endif
                                </div>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>
    </div>
</x-layouts.app>
