{{--
  Laporan Pelanggaran (PRD § 2G, Fase 3 item 8.2) — DESIGN_SYSTEM.md § 12 & § 14.

  Tiga bagian PRD, tiga bagian halaman ini, berurutan dari yang paling umum
  ke yang paling detail:

  1. Kartu ringkasan + rincian per jenis  -> "Visualisasi"
  2. Daftar indisipliner                  -> "Daftar Indisipliner"
  3. Riwayat kejadian                    -> "Log Historis"

  Bentuk visualnya kartu + tabel, bukan grafik. `DESIGN_SYSTEM.md` § 12
  menetapkan layar ini sebagai StatCard + tabel peserta, dan dokumen itu
  tidak punya satu pun aturan chart. Memakai pustaka grafik berarti
  menciptakan gaya visual yang tidak ada di design system, jadi angka
  proporsi ditampilkan sebagai teks persentase di tabel.

  ⚠️ Angka "dihitung" vs "diblokir" sengaja ditampilkan terpisah.
  `ViolationType` membagi dua kelompok yang tidak boleh dicampur: yang
  menambah `violation_count` (pindah tab, keluar layar penuh, jendela
  kehilangan fokus, alat pengembang) dan yang hanya diblokir di sisi client
  lalu dicatat (klik kanan, copy, cut, paste, penyorotan). Menjumlahkan
  keduanya jadi satu angka membuat lima klik kanan terlihat seperti lima
  pelanggaran — padahal yang dihitung sistem tetap nol.

  ⚠️ Halaman ini TIDAK PERNAH menampilkan jatah sisa pelanggaran ke siswa
  (DESIGN_SYSTEM.md Catatan Teknis № 25). `max_violations` muncul di sini
  hanya sebagai ambang tanda bagi guru, dan amber/merah di bawah dipakai
  untuk hal yang sama.
--}}

@php
    use App\Support\Poin;
@endphp

<x-layouts.app title="Laporan Pelanggaran"
               subtitle="Rekam jejak kejadian selama sesi ujian: siapa, kapan, dan jenisnya.">
    <div data-print="hide" class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <x-button :href="route('reports.index')" variant="ghost">
            <x-icon name="chevron-right" class="h-4 w-4 rotate-180" /> Semua Rekap
        </x-button>

        <x-button type="button" variant="secondary" onclick="window.print()">
            <x-icon name="pdf" /> Cetak
        </x-button>
    </div>

    @if ($dropped !== [])
        {{-- Filter yang tidak dikenali DIBUANG oleh `ViolationReportRequest`,
             bukan ditolak. Tanpa peringatan ini, `?exam=abc` akan diam-diam
             menampilkan seluruh ujian — lebih banyak data dari yang diminta. --}}
        <x-alert variant="warning" title="Sebagian filter diabaikan" class="mb-6">
            {{ implode(' dan ', $dropped) }} tidak dikenali, jadi halaman ini
            menampilkan semua ujian yang bisa Anda lihat.
        </x-alert>
    @endif

    <div data-print="keep" class="grid gap-6 sm:grid-cols-2 lg:grid-cols-4">
        <x-stat label="Total Pelanggaran"
                :value="$stats['totalLogged']"
                hint="Semua kejadian, termasuk yang diblokir di layar"
                tone="danger" icon="warning" />
        <x-stat label="Sesi Bermasalah"
                :value="$stats['students']"
                :hint="$log->total() . ' kejadian tercatat di riwayat'"
                tone="warning" icon="users" />
        <x-stat label="Di Ambang Batas"
                :value="$stats['atThreshold']"
                hint="Sesi yang menyentuh batas Max Pelanggaran"
                tone="danger" icon="lock" />
        <x-stat label="Jenis Paling Sering"
                :value="$stats['topType']['total'] ?? null"
                :hint="$stats['topType'] === null ? 'Belum ada kejadian' : $stats['topType']['type']->label()"
                tone="info" icon="report" />
    </div>

    <x-alert variant="info" title="Batas pelanggaran hanya penanda" class="mt-6">
        Batas ini <strong>tidak</strong> menutup sesi dan tidak pernah
        ditampilkan ke siswa sebagai jatah. Berguna sebagai bahan review
        saat menilai kejadian, bukan sebagai bukti otomatis.
    </x-alert>

    {{-- Filter: cari siswa + ujian + jenis. Nilai diambil dari query
         string yang sudah dibaca controller, BUKAN dari `old()`: form ini
         tidak pernah me-redirect, jadi isian yang bertahan hanyalah yang
         ada di URL. --}}
    <form method="GET" action="{{ route('reports.violations') }}" class="mt-6">
        <div class="grid gap-3 rounded-lg border border-line bg-neutral p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-[1fr_220px_220px_auto]">
            <x-input name="q" label="Cari siswa" placeholder="Nama atau NIS…" input-class="pl-9"
                     :value="$search">
                <x-slot name="trailing">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center">
                        <x-icon name="search" class="h-4 w-4 text-secondary" />
                    </span>
                </x-slot>
            </x-input>

            <div>
                <x-label name="exam">Ujian</x-label>
                <select name="exam" id="exam"
                        class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm focus:border-brand">
                    {{-- `selected` pada "Semua ujian" ditulis eksplisit, bukan dibiarkan
                     jadi opsi pertama yang terpilih secara implisit. Tanpa itu,
                     form yang sedang tidak menyaring apa pun tetap terlihat
                     seolah-olah sedang menyaring -- dan tidak ada cara
                     membedakannya dari luar. --}}
                    <option value="" @selected($examId === null)>Semua ujian</option>
                    @foreach ($exams as $exam)
                        <option value="{{ $exam->id }}" @selected($examId === $exam->id)>
                            {{ $exam->title }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label name="type">Jenis Pelanggaran</x-label>
                {{-- Filter ini SENGAJA hanya menyaring riwayat kejadian di
                     bawah, bukan kartu dan daftar di atas. Kalau kartu ikut
                     tersaring, begitu guru memilih satu jenis, halaman ini
                     berhenti menjadi gambaran keseluruhan. --}}
                <select name="type" id="type"
                        class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm focus:border-brand">
                    <option value="" @selected($type === null)>Semua jenis</option>
                    @foreach (\App\Enums\ViolationType::cases() as $case)
                        <option value="{{ $case->value }}" @selected($type?->value === $case->value)>
                            {{ $case->label() }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-end gap-2">
                <x-button type="submit" variant="secondary">
                    <x-icon name="filter" /> Filter
                </x-button>
                @if ($examId !== null || $search !== null || $type !== null)
                    <x-button :href="route('reports.violations')" variant="ghost">Reset</x-button>
                @endif
            </div>
        </div>
    </form>

    {{-- === 1. RINCIAN PER JENIS ("Visualisasi", DESIGN_SYSTEM.md § 12) === --}}
    <div class="mt-8">
        <h2 class="text-lg font-semibold">Rincian per Jenis Pelanggaran</h2>
        <p class="mt-0.5 text-caption text-secondary">
            Diurutkan dari yang paling sering. Kolom bobot menjelaskan apakah
            kejadian itu menambah penghitung pelanggaran atau hanya diblokir di
            layar siswa lalu dicatat.
        </p>

        <x-card :padded="false" class="mt-4 overflow-hidden">
            @if ($breakdown->isEmpty())
                <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                    <x-icon name="success" class="h-10 w-10 text-secondary/60" />
                    <p class="font-medium">Tidak ada pelanggaran tercatat.</p>
                    <p class="max-w-sm text-sm text-secondary">
                        Tidak ada kejadian pada cakupan filter ini, jadi tidak
                        ada rincian per jenis yang bisa ditampilkan.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm" data-rincian>
                        <thead>
                            <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                                <th class="py-3 pl-6 pr-4 font-semibold">Jenis Pelanggaran</th>
                                <th class="py-3 pr-4 font-semibold">Bobot</th>
                                <th class="py-3 pr-4 text-right font-semibold">Kejadian</th>
                                <th class="py-3 pr-6 text-right font-semibold">Porsi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($breakdown as $b)
                                @php $dihitung = $b['type']->countsTowardLimit(); @endphp
                                <tr class="transition-colors hover:bg-muted/40">
                                    <td class="py-3 pl-6 pr-4 font-medium">{{ $b['type']->label() }}</td>
                                    <td class="py-3 pr-4">
                                        {{-- Warna TIDAK pernah jadi satu-satunya
                                             penanda: teks label selalu ikut. --}}
                                        <x-badge :variant="$dihitung ? 'danger' : 'neutral'">
                                            {{ $dihitung ? 'Dihitung' : 'Diblokir saja' }}
                                        </x-badge>
                                    </td>
                                    <td class="py-3 pr-4 text-right font-semibold tabular-nums">
                                        {{ $b['total'] }}
                                    </td>
                                    <td class="py-3 pr-6 text-right tabular-nums text-secondary">
                                        {{ number_format($b['share'], 1, ',', '.') }}%
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                <div class="border-t border-line px-6 py-4">
                    <p class="text-caption text-secondary">
                        Porsi dihitung terhadap seluruh kejadian pada cakupan
                        filter yang sama, termasuk yang hanya diblokir.
                    </p>
                </div>
            @endif
        </x-card>
    </div>

    {{-- === 2. DAFTAR INDISIPLINER === --}}
    <div class="mt-10">
        <h2 class="text-lg font-semibold">Daftar Indisipliner</h2>
        <p class="mt-0.5 text-caption text-secondary">
            Satu baris per sesi yang punya catatan, bukan per nama: satu siswa
            yang mengulang ujian punya dua sesi dan dua catatan terpisah.
        </p>

        <x-card :padded="false" class="mt-4 overflow-hidden">
            @if ($rows->isEmpty())
                <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                    <x-icon name="users" class="h-10 w-10 text-secondary/60" />
                    <p class="font-medium">Tidak ada siswa yang terdeteksi.</p>
                    <p class="max-w-sm text-sm text-secondary">
                        Daftar ini terisi otomatis begitu ruang ujian mencatat
                        kejadian. Ubah filter di atas bila menurut Anda hasilnya
                        seharusnya tidak kosong.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                                <th class="py-3 pl-6 pr-4 font-semibold">Nama Siswa</th>
                                <th class="py-3 pr-4 font-semibold">Ujian</th>
                                <th class="py-3 pr-4 font-semibold">Waktu</th>
                                <th class="py-3 pr-4 text-right font-semibold">Nilai</th>
                                <th class="py-3 pr-4 text-right font-semibold">Pelanggaran</th>
                                <th class="py-3 pr-4 font-semibold">Status</th>
                                <th class="py-3 pr-6 text-right font-semibold">Aksi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($rows as $row)
                                <tr class="align-top transition-colors hover:bg-muted/40"
                                    data-violation-row="{{ $row['session']->id }}">
                                    <td class="py-3 pl-6 pr-4">
                                        <p class="font-medium">{{ $row['name'] }}</p>
                                        <p class="mt-0.5 text-caption tabular-nums text-secondary">
                                            {{ $row['username'] }} @if ($row['class_name'] !== '-') &middot; {{ $row['class_name'] }} @endif
                                        </p>
                                    </td>
                                    <td class="py-3 pr-4 text-secondary">{{ $row['exam_title'] }}</td>
                                    <td class="py-3 pr-4 whitespace-nowrap text-secondary">
                                        <span class="block">
                                            {{ $row['started_at']?->format('d M Y H:i') ?? '-' }}
                                        </span>
                                        <span class="block text-caption">
                                            Kumpul {{ $row['submitted_at']?->format('d M Y H:i') ?? 'belum' }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-4 text-right whitespace-nowrap">
                                        @if ($row['percentage'] === null)
                                            <span class="text-secondary">&mdash;</span>
                                        @else
                                            <span class="font-semibold tabular-nums">
                                                {{ number_format($row['percentage'], 1, ',', '.') }}%
                                            </span>
                                            <span class="block text-caption tabular-nums text-secondary">
                                                {{ Poin::format($row['session']->score) }} / {{ Poin::format($row['session']->max_score) }}
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4 text-right">
                                        <span class="font-semibold tabular-nums">{{ $row['counted'] }}</span>
                                        <span class="text-caption text-secondary">dihitung</span>
                                        @if ($row['blocked'] > 0)
                                            <span class="block text-caption tabular-nums text-secondary">
                                                + {{ $row['blocked'] }} diblokir
                                            </span>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-4">
                                        @if ($row['atThreshold'])
                                            <x-badge variant="danger">Di ambang batas</x-badge>
                                        @else
                                            <x-badge variant="warning">Perlu perhatian</x-badge>
                                        @endif
                                    </td>
                                    <td class="py-3 pr-6 text-right">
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
                        Angka <span class="font-medium">dihitung</span> adalah
                        yang menambah penghitung pelanggaran.
                        <span class="font-medium">Diblokir</span> adalah kejadian
                        yang dicegah di layar siswa dan hanya dicatat sebagai
                        jejak. Keduanya asli terjadi, jadi keduanya tidak
                        dihapus dari laporan.
                    </p>
                </div>
            @endif
        </x-card>
    </div>

    {{-- === 3. LOG HISTORIS === --}}
    <div class="mt-10">
        <h2 class="text-lg font-semibold">Riwayat Kejadian</h2>
        <p class="mt-0.5 text-caption text-secondary">
            Satu baris per kejadian, terbaru dulu. Waktu diambil dari jam
            server, bukan dari jam yang dikirim browser, sehingga tidak bisa
            dimanipulasi dari sisi siswa.
        </p>

        <x-card :padded="false" class="mt-4 overflow-hidden" data-print="keep">
            @if ($log->isEmpty())
                <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                    <x-icon name="clock" class="h-10 w-10 text-secondary/60" />
                    <p class="font-medium">Riwayat kosong.</p>
                    <p class="max-w-sm text-sm text-secondary">
                        Tidak ada kejadian pada cakupan filter ini.
                    </p>
                </div>
            @else
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead>
                            <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                                <th class="py-3 pl-6 pr-4 font-semibold">Waktu</th>
                                <th class="py-3 pr-4 font-semibold">Siswa</th>
                                <th class="py-3 pr-4 font-semibold">Ujian</th>
                                <th class="py-3 pr-4 font-semibold">Jenis</th>
                                <th class="py-3 pr-6 font-semibold">Keterangan</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-line">
                            @foreach ($log as $v)
                                <tr class="align-top transition-colors hover:bg-muted/40"
                                    data-violation-log-row
                                    data-violation-type="{{ $v->violation_type->value }}">
                                    <td class="py-3 pl-6 pr-4 whitespace-nowrap text-secondary">
                                        <span class="block">{{ $v->occurred_at->format('d M Y') }}</span>
                                        <span class="block font-medium tabular-nums text-primary">
                                            {{ $v->occurred_at->format('H:i:s') }}
                                        </span>
                                    </td>
                                    <td class="py-3 pr-4">
                                        <p class="font-medium">{{ $v->session?->user?->name ?? '(Siswa terhapus)' }}</p>
                                        <p class="mt-0.5 text-caption tabular-nums text-secondary">
                                            {{ $v->session?->user?->username ?? '-' }}
                                        </p>
                                    </td>
                                    <td class="py-3 pr-4 text-secondary">{{ $v->session?->exam?->title ?? '(Ujian terhapus)' }}</td>
                                    <td class="py-3 pr-4">
                                        <x-badge :variant="$v->violation_type->countsTowardLimit() ? 'danger' : 'neutral'">
                                            {{ $v->violation_type->label() }}
                                        </x-badge>
                                    </td>
                                    <td class="py-3 pr-6 text-secondary">
                                        {{-- `description` ditulis server dari
                                             `LogViolationRequest`, bukan dari
                                             client, tapi tetap di-escape. --}}
                                        {{ $v->description ?? '-' }}
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>

                @if ($log->hasPages())
                    <div class="border-t border-line px-6 py-4" data-print="hide">
                        {{ $log->links() }}
                    </div>
                @endif
            @endif
        </x-card>
    </div>
</x-layouts.app>
