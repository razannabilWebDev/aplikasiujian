@php
    use App\Enums\ExamStatus;
@endphp

<x-layouts.app title="Dasbor Guru"
               subtitle="Kelola bank soal dan ujian milik Anda sendiri.">
    <x-alert variant="info" title="Cakupan akses">
        Sebagai Guru, Anda hanya dapat melihat dan mengubah soal serta ujian
        yang Anda buat sendiri.
    </x-alert>

    {{--
      Dua kartu, bukan tiga. Kartu "Rata-rata Nilai" DIHAPUS (2026-10-23):
      isinya hanya placeholder "—" dengan hint "Tersedia pada Fase 3 (PRD)",
      padahal Fase 3 sudah selesai dan tidak pernah ada perhitungan
      rata-rata guru di controller. Angka rata-rata yang sebenarnya
      disajikan di halaman Rekap Nilai, jadi kartu itu hanya menjanjikan
      data yang tidak pernah datang. Grid `sm:grid-cols-2` membuat dua
      kartu yang tersisa mengisi baris penuh, pola yang sama dengan baris
      kartu di dasbor siswa.
    --}}
    <div class="mt-6 grid gap-6 sm:grid-cols-2">
        <x-stat label="Soal Milik Saya" :value="$questionCount" hint="Termasuk yang diimpor dari Word" />
        <x-stat label="Total Ujian" :value="$examCount" tone="info" />
    </div>

    {{--
      Dua kartu ini menggantikan pintasan "Mulai Menulis" dan ringkasan
      "Akun Anda". Pintasan tidak diperlukan lagi karena sidebar sudah
      memuat Bank Soal & Kelola Ujian, sedangkan DESIGN_SYSTEM.md § 7
      memang meminta dasbor guru memuat informasi ujian terbaru dan
      mendatang.

      Pola markup mengikuti daftar di `exam/index.blade.php`:
      kartu tanpa padding, header bergaris, lalu `<ul class="divide-y">`.
      Dengan begitu dua kartu ini tidak menciptakan gaya visual baru.
    --}}
    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <x-card :padded="false">
            <div class="flex items-center justify-between gap-4 border-b border-line px-6 py-4">
                <h2 class="text-base font-semibold">Ujian Terakhir</h2>
                <a href="{{ route('exams.index', ['status' => ExamStatus::Finished->value]) }}"
                   class="text-label font-medium text-primary hover:underline">
                    Lihat semua
                </a>
            </div>

            @if ($recentExams->isEmpty())
                <p class="px-6 py-8 text-sm text-secondary">
                    Belum ada ujian yang telah selesai dilaksanakan.
                </p>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($recentExams as $exam)
                        <li class="px-6 py-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-medium">{{ $exam->title }}</p>
                                    <p class="mt-1 text-label text-secondary">
                                        {{ $exam->subject?->name ?? 'Mata pelajaran belum diatur' }}
                                    </p>
                                </div>

                                <x-badge variant="neutral">
                                    <x-icon name="clock" class="h-3.5 w-3.5" /> Selesai
                                </x-badge>
                            </div>

                            <p class="mt-2 text-caption text-secondary">
                                Selesai {{ $exam->end_time->format('d M Y H:i') }}
                            </p>

                            <div class="mt-2">
                                <x-class-tags :labels="$exam->classTags->pluck('class_name')->all()" />
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>

        <x-card :padded="false">
            <div class="flex items-center justify-between gap-4 border-b border-line px-6 py-4">
                <h2 class="text-base font-semibold">Ujian Mendatang</h2>
                <a href="{{ route('exams.index', ['status' => ExamStatus::Scheduled->value]) }}"
                   class="text-label font-medium text-primary hover:underline">
                    Lihat semua
                </a>
            </div>

            @if ($upcomingExams->isEmpty())
                <p class="px-6 py-8 text-sm text-secondary">
                    Belum ada ujian yang dijadwalkan.
                </p>
            @else
                <ul class="divide-y divide-line">
                    @foreach ($upcomingExams as $exam)
                        <li class="px-6 py-4">
                            <div class="flex flex-wrap items-start justify-between gap-3">
                                <div class="min-w-0">
                                    <p class="font-medium">
                                        {{ $exam->subject?->name ?? 'Mata pelajaran belum diatur' }}
                                    </p>
                                    <p class="mt-0.5 text-caption text-secondary">{{ $exam->title }}</p>
                                </div>

                                <x-badge variant="info">
                                    <x-icon name="clock" class="h-3.5 w-3.5" /> Terjadwal
                                </x-badge>
                            </div>

                            <p class="mt-2 text-caption text-secondary">
                                Mulai {{ $exam->start_time->format('d M Y H:i') }}
                            </p>

                            <div class="mt-2">
                                <x-class-tags :labels="$exam->classTags->pluck('class_name')->all()" />
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-card>
    </div>
</x-layouts.app>
