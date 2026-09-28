@php
    /**
     * Daftar ujian yang sedang terbuka untuk siswa.
     *
     * PENTING: halaman ini TIDAK menyediakan tombol "Mulai" per baris.
     * Satu-satunya jalan masuk ke ruang ujian adalah kode token yang
     * diberikan pengawas (PRD § 2E). Kalau tombolnya ada, token berhenti
     * menjadi syarat akses.
     */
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
                    <x-button type="submit" class="w-full">Masuk Ruang Ujian</x-button>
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
                            <li class="flex flex-wrap items-center justify-between gap-4 px-6 py-4">
                                <div class="min-w-0">
                                    <p class="font-medium">
                                        {{ $item->exam?->title ?? 'Ujian tidak tersedia' }}
                                    </p>
                                    <p class="mt-1 text-label text-secondary">
                                        {{ $item->status->label() }}
                                        &middot; {{ $item->answered_answers_count }} dari
                                        {{ $item->answers_count }} soal terjawab
                                    </p>
                                </div>

                                <x-badge :variant="$item->status->isActive() ? 'info' : 'neutral'">
                                    {{ $item->status->label() }}
                                </x-badge>
                            </li>
                        @endforeach
                    </ul>
                </x-card>
            @endif
        </div>
    </div>
</x-layouts.app>
