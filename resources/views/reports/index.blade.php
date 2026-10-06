{{--
  Rekap Nilai — daftar ujian yang sudah punya sesi siswa (PRD § 2F, Fase 3B).

  DESIGN_SYSTEM.md § 14 (tabel) & § 13 (Results/Nilai). Ujian tanpa sesi
  sengaja tidak ditampilkan: rekap kosong tidak memberi informasi apa pun,
  dan daftar ujian lengkap sudah ada di `/exams`.
--}}

<x-layouts.app title="Rekap Nilai"
               subtitle="Pilih ujian untuk melihat nilai, rincian jawaban, dan mengekspor data.">
    {{-- Pintasan ke laporan pelanggaran. Dua halaman ini dijaga sebagai entri
         menu terpisah di sidebar (DESIGN_SYSTEM.md § 6: "Nilai" dan
         "Monitoring"), jadi daftar ini tetap hanya soal nilai. --}}
    <div data-print="hide" class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-secondary">
            {{ $exams->count() }} ujian punya sesi siswa.
        </p>
        <x-button :href="route('reports.violations')" variant="secondary">
            <x-icon name="monitoring" /> Laporan Pelanggaran
        </x-button>
    </div>

    @if ($exams->isEmpty())
        <x-card>
            <div class="flex flex-col items-center gap-2 py-10 text-center">
                <x-icon name="report" class="h-10 w-10 text-secondary/60" />
                <p class="font-medium">Belum ada rekap nilai.</p>
                <p class="max-w-sm text-sm text-secondary">
                    Rekap muncul setelah ada siswa yang mengikuti ujian dan
                    mengumpulkan jawabannya.
                </p>
                <x-button :href="route('exams.index')" variant="secondary" class="mt-2">
                    <x-icon name="exam" /> Lihat Daftar Ujian
                </x-button>
            </div>
        </x-card>
    @else
        <x-card :padded="false" class="overflow-hidden">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                            <th class="py-3 pl-6 pr-4 font-semibold">Ujian</th>
                            <th class="py-3 pr-4 font-semibold">Jadwal</th>
                            <th class="py-3 pr-4 text-right font-semibold">Peserta</th>
                            <th class="py-3 pr-4 text-right font-semibold">Rata-rata</th>
                            <th class="py-3 pr-6 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($exams as $exam)
                            @php
                                $average = $averages->get($exam->id);
                            @endphp
                            <tr class="align-top transition-colors hover:bg-muted/40">
                                <td class="py-3 pl-6 pr-4">
                                    <p class="font-medium">{{ $exam->title }}</p>
                                    <p class="mt-0.5 text-caption text-secondary">{{ $exam->subject?->name }}</p>
                                </td>
                                <td class="py-3 whitespace-nowrap pr-4 text-secondary">
                                    <span class="block">{{ $exam->start_time->format('d M Y H:i') }}</span>
                                    <span class="text-caption">&rarr; {{ $exam->end_time->format('d M Y H:i') }}</span>
                                </td>
                                <td class="py-3 pr-4 text-right tabular-nums">{{ $exam->sessions_count }}</td>
                                <td class="py-3 pr-4 text-right tabular-nums">
                                    @if ($average === null)
                                        <span class="text-secondary">&mdash;</span>
                                    @else
                                        {{ number_format($average, 1, ',', '.') }}%
                                    @endif
                                </td>
                                <td class="py-3 pr-6 text-right">
                                    <a href="{{ route('reports.show', $exam) }}"
                                       class="inline-flex h-9 items-center gap-1 rounded-md px-3 text-label font-semibold text-brand-ink transition-colors hover:bg-muted">
                                        Rekap <x-icon name="chevron-right" class="h-4 w-4" />
                                    </a>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </x-card>
    @endif
</x-layouts.app>