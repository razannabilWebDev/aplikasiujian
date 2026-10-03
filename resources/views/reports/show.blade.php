{{--
  Rekapitulasi Nilai Ujian — DESIGN_SYSTEM.md § 13 & § 14 (PRD § 2F, Fase 3B).

  Urutan kolom mengikuti § 13 persis: Nama · NIS · Kelas · Benar · Salah ·
  Nilai · Status, plus kolom Kosong dan Persentase karena rekap tanpa
  persentase tidak bisa dibandingkan dengan KKM.

  SEMUA angka berasal dari `ReportService::rows()`, bentuk yang sama dengan
  yang dipakai ekspor CSV — jadi angka di layar dan angka di file unduhan
  tidak mungkin berbeda.
--}}

@php
    use App\Support\Poin;
@endphp

<x-layouts.app title="Rekapitulasi Nilai Ujian"
               subtitle="{{ $exam->title }} — {{ $exam->subject?->name }}">
    {{-- Navigasi + aksi. `data-print="hide"` supaya tidak ikut tercetak. --}}
    <div data-print="hide" class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <x-button :href="route('reports.index')" variant="ghost">
            <x-icon name="chevron-right" class="h-4 w-4 rotate-180" /> Semua Rekap
        </x-button>

        <div class="flex flex-wrap gap-3">
            {{-- DESIGN_SYSTEM.md § 13: aksi ekspor dipisahkan dari aksi
                 destruktif; keduanya `secondary`/`ghost`, tidak ada merah. --}}
            <x-button :href="route('reports.export', $exam)" variant="secondary">
                <x-icon name="excel" /> Unduh CSV
            </x-button>
            <x-button type="button" variant="secondary" onclick="window.print()">
                <x-icon name="pdf" /> Cetak
            </x-button>
        </div>
    </div>

    @if ($exam->passing_score === null)
        <x-alert variant="warning" title="KKM belum ditetapkan"
                 class="mb-6">
            Ujian ini belum punya KKM, jadi kolom Status belum bisa menunjukkan
            Lulus atau Remidial &mdash; semua peserta berstatus
            <em>Tanpa KKM</em>. Tetapkan lewat Ubah Ujian &rarr; KKM (Persen).
        </x-alert>
    @endif

    {{-- Ringkasan kelas. Angka `null` dirender sebagai "—" oleh x-stat,
         supaya "belum ada yang dinilai" tidak terbaca sebagai 0. --}}
    <div data-print="keep" class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat label="Rata-rata Nilai"
                :value="$stats['average'] === null ? null : number_format($stats['average'], 1, ',', '.') . '%'"
                :hint="$stats['graded'] . ' dari ' . $stats['participants'] . ' peserta sudah dinilai'"
                tone="info" icon="nilai" />
        <x-stat label="Nilai Tertinggi"
                :value="$stats['highest'] === null ? null : number_format($stats['highest'], 1, ',', '.') . '%'"
                tone="success" icon="success" />
        <x-stat label="Nilai Terendah"
                :value="$stats['lowest'] === null ? null : number_format($stats['lowest'], 1, ',', '.') . '%'"
                tone="warning" icon="warning" />
        <x-stat label="Jumlah Peserta"
                :value="$stats['participants']"
                :hint="$stats['pending'] > 0 ? $stats['pending'] . ' belum selesai' : 'Semua sudah selesai'"
                icon="users" />
    </div>

    <div class="mt-8">
        <x-card :padded="false" class="overflow-hidden">
            @if ($rows->isEmpty())
                <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                    <x-icon name="users" class="h-10 w-10 text-secondary/60" />
                    <p class="font-medium">Belum ada siswa yang mengikuti ujian ini.</p>
                    <p class="max-w-sm text-sm text-secondary">
                        Rekap muncul otomatis begitu siswa masuk dengan token dan
                        menjawab soal.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                                <th class="py-3 pl-6 pr-4 font-semibold">Nama Siswa</th>
                                <th class="py-3 pr-4 font-semibold">NIS</th>
                                <th class="py-3 pr-4 font-semibold">Kelas</th>
                                <th class="py-3 pr-4 text-right font-semibold">Benar</th>
                                <th class="py-3 pr-4 text-right font-semibold">Salah</th>
                                <th class="py-3 pr-4 text-right font-semibold">Kosong</th>
                                <th class="py-3 pr-4 text-right font-semibold">Nilai Akhir</th>
                                <th class="py-3 pr-4 font-semibold">Status</th>
                                <th class="py-3 pr-6 text-right font-semibold">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rows as $row)
                                @php $status = $row['status']; @endphp
                                <tr class="align-top transition-colors hover:bg-muted/40">
                                    <td class="py-3 pl-6 pr-4">
                                        <p class="font-medium">{{ $row['name'] }}</p>
                                        @if ($row['violations'] > 0)
                                            {{-- Pelanggaran TIDAK pernah
                                                 dibocorkan ke siswa (lihat
                                                 DashboardController); di
                                                 halaman pengawas boleh
                                                 tampil sebagai peringatan. --}}
                                            <p class="mt-0.5 text-caption text-warning">
                                                {{ $row['violations'] }} pelanggaran tercatat
                                            </p>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4 tabular-nums text-secondary">{{ $row['username'] }}</td>
                                    <td class="py-3 pr-4 text-secondary">{{ $row['class_name'] }}</td>
                                    <td class="py-3 pr-4 text-right tabular-nums">{{ $row['correct'] }}</td>
                                    <td class="py-3 pr-4 text-right tabular-nums">{{ $row['wrong'] }}</td>
                                    <td class="py-3 pr-4 text-right tabular-nums text-secondary">{{ $row['blank'] }}</td>
                                    <td class="py-3 pr-4 text-right whitespace-nowrap">
                                        @if ($row['percentage'] === null)
                                            <span class="text-secondary">&mdash;</span>
                                        @else
                                            <span class="font-semibold tabular-nums">
                                                {{ number_format($row['percentage'], 1, ',', '.') }}%
                                            </span>
                                            <span class="block text-caption tabular-nums text-secondary">
                                                {{ Poin::format($row['score']) }} / {{ Poin::format($row['max_score']) }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4" data-print="keep">
                                        {{-- `data-result-status` dipakai test untuk
                                             memeriksa badge-nya secara spesifik:
                                             teks "Lulus"/"Remidial" juga muncul
                                             di kalimat penjelasan KKM, jadi
                                             `assertDontSee` tidak bisa dipakai. --}}
                                        <x-badge :variant="$status->badgeVariant()"
                                                  :data-result-status="$status->value">{{ $status->label() }}</x-badge>
                                    </td>
                                    <td class="py-3 pr-6 text-right" data-print="hide">
                                        <a href="{{ route('reports.session', $row['session']) }}"
                                           class="inline-flex h-9 items-center gap-1 rounded-md px-3 text-label font-semibold text-brand-ink transition-colors hover:bg-muted"
                                           aria-label="Lihat detail jawaban {{ $row['name'] }}">
                                            Detail <x-icon name="chevron-right" class="h-4 w-4" />
                                        </a>
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-line px-6 py-4">
                    <p class="text-caption text-secondary">
                        Kolom <span class="font-medium">Salah</span> sudah termasuk
                        jawaban kosong pada soal pilihan ganda — auto-grading
                        menghitungnya salah. Kolom
                        <span class="font-medium">Kosong</span> hanya rinciannya.
                        Persentase dihitung terhadap seluruh poin paket.
                    </p>
                    <p class="mt-2 text-caption text-secondary">
                        Untuk soal <span class="font-medium">uraian</span>, kolom
                        <span class="font-medium">Benar</span> berarti soal yang
                        menyumbang poin — penilaian guru boleh berupa nilai
                        sebagian, misalnya 7 dari 10 poin, dan angka persisnya
                        selalu tampil di kolom Nilai pada baris yang sama.
                    </p>
                </div>
            @endif
        </x-card>
    </div>
</x-layouts.app>