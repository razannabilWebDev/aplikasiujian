{{--
  Detail Jawaban Siswa per sesi (PRD § 2F — "Detail Jawaban Siswa").

  Dua keputusan tampilan yang penting:

  1. Kunci jawaban ditampilkan pada LABEL YANG SAMA seperti yang dilihat
     siswa. Posisi opsi diacak per siswa (`option_map`), jadi kunci dengan
     label asli akan membuat guru mengira auto-grading salah padahal yang
     berbeda cuma hurufnya. `StudentAnswer::displayKey()` yang membalik
     petanya.

  2. Teks soal dirender lewat `HtmlSanitizer::display()`, sama seperti
     halaman Bank Soal — supaya guru melihat soal persis seperti yang
     dia tulis. Ruang ujian juga sudah memakai `display()` sejak sub-tahap
     A1 (Ronde A); CATATAN KOLOM INI pernah menyatakan sebaliknya karena
     ketidakkonsistenan itu masih ada saat dokumen ini ditulis.

  `answers.question` sengaja di-eager-load dengan `withTrashed()`: soal
  bisa di-soft-delete dari Bank Soal setelah ujian berjalan, dan tanpa
  itu baris jawaban siswa yang soalnya sudah terhapus akan kosong tanpa
  penjelasan sama sekali.
--}}

@php
    use App\Support\HtmlSanitizer;
    use App\Support\Poin;

    $percentage = \App\Enums\ResultStatus::percentage($session);
    $status = \App\Enums\ResultStatus::fromSession($session);

    /*
     * Angka pelanggaran dihitung dari tabel `violations`, bukan dari kolom
     * `exam_sessions.violation_count`, supaya PERSIS sama dengan yang
     * tampil di `/reports/violations`. Alasannya ada di
     * `ViolationReportService`; singkatnya counter bisa meleset kalau dua
     * request mencatat pelanggaran bersamaan, log tidak bisa.
     */
    $dihitung = (int) $session->getAttribute('violations_counted');
    $diblokir = max(0, (int) $session->getAttribute('violations_logged') - $dihitung);
    $diAmbangBatas = $dihitung >= $exam->max_violations;
@endphp

<x-layouts.app title="Detail Jawaban Siswa"
               subtitle="{{ $session->user?->name ?? 'Siswa terhapus' }} — {{ $exam->title }}">
    <div data-print="hide" class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <x-button :href="route('reports.show', $exam)" variant="ghost">
            <x-icon name="chevron-right" class="h-4 w-4 rotate-180" /> Kembali ke Rekap
        </x-button>

        <x-button type="button" variant="secondary" onclick="window.print()">
            <x-icon name="pdf" /> Cetak
        </x-button>
    </div>

    <x-card class="mb-8">
        <div data-print="keep" class="flex flex-wrap items-center justify-between gap-4">
            <dl class="grid flex-1 grid-cols-2 gap-x-6 gap-y-3 text-sm sm:grid-cols-3">
                <div>
                    <dt class="text-caption text-secondary">NIS</dt>
                    <dd class="font-medium tabular-nums">{{ $session->user?->username ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-caption text-secondary">Kelas</dt>
                    <dd class="font-medium">{{ $session->user?->class_name ?? '-' }}</dd>
                </div>
                <div>
                    <dt class="text-caption text-secondary">Status Sesi</dt>
                    <dd class="font-medium">{{ $session->status->label() }}</dd>
                </div>
                <div>
                    <dt class="text-caption text-secondary">Mulai</dt>
                    <dd class="font-medium">{{ $session->start_time?->format('d M Y H:i') }}</dd>
                </div>
                <div>
                    <dt class="text-caption text-secondary">Waktu Kumpul</dt>
                    <dd class="font-medium">
                        {{ $session->submit_time?->format('d M Y H:i') ?? 'Belum mengumpulkan' }}
                    </dd>
                </div>
                <div>
                    <dt class="text-caption text-secondary">Pelanggaran</dt>
                    <dd class="font-medium">
                        <span class="tabular-nums">{{ $dihitung }}</span> dihitung
                        @if ($diblokir > 0)
                            <span class="block text-caption tabular-nums text-secondary">
                                + {{ $diblokir }} diblokir saja
                            </span>
                        @endif
                        @if ($diAmbangBatas)
                            {{-- `max_violations` sudah bukan pemicu auto-submit
                                 sejak 1B2; di sini murni ambang tanda bagi
                                 pengawas. --}}
                            <span class="block text-caption text-warning">
                                Di ambang batas ({{ $exam->max_violations }})
                            </span>
                        @endif
                    </dd>
                </div>
            </dl>

            <div class="text-right">
                <p class="text-caption text-secondary">Nilai Akhir</p>
                <p class="text-3xl font-bold tabular-nums text-primary">
                    {{ $percentage === null ? '—' : number_format($percentage, 1, ',', '.') . '%' }}
                </p>
                @if ($percentage !== null)
                    {{-- Poin tidak ditampilkan sebelum sesi dinilai: "— / — poin"
                         hanya menambah bacaan tanpa memberi informasi apa pun,
                         dan angka nol di sini akan terbaca sebagai nilai. --}}
                    <p class="mt-1 text-caption tabular-nums text-secondary">
                        {{ Poin::format($session->score) }} / {{ Poin::format($session->max_score) }} poin
                    </p>
                @endif
                <div class="mt-2 flex flex-wrap items-center justify-end gap-2">
                    <x-badge :variant="$status->badgeVariant()">{{ $status->label() }}</x-badge>
                    @if ($session->status->isLocked())
                        <x-badge variant="danger">Menunggu Token Pelepasan</x-badge>
                    @endif
                </div>
            </div>
        </div>
    </x-card>

    {{-- Log historis per sesi (PRD § 2G). Ditaruh di atas daftar jawaban
         karena inilah yang dicari pengawas ketika membuka halaman ini: bukan
         skor, tapi kronologi kejadian. --}}
    <x-card class="mb-8">
        <div class="flex flex-wrap items-start justify-between gap-3">
            <div>
                <h2 class="text-base font-semibold">Riwayat Pelanggaran</h2>
                <p class="mt-0.5 text-caption text-secondary">
                    {{ $violations->count() }} kejadian tercatat, dari jam
                    server. {{ $dihitung }} dihitung sebagai pelanggaran,
                    {{ $diblokir }} hanya diblokir di layar siswa.
                </p>
            </div>

            <x-button :href="route('reports.violations', array_filter(['exam' => $exam->id]))"
                      variant="ghost" class="shrink-0">
                <x-icon name="monitoring" /> Laporan Pelanggaran
            </x-button>
        </div>

        @if ($violations->isEmpty())
            <p class="mt-4 rounded-md border border-line bg-muted/40 px-3 py-4 text-center text-sm text-secondary">
                Sesi ini bersih: tidak ada satu pun kejadian yang tercatat.
            </p>
        @else
            <ol class="mt-4 divide-y divide-line">
                @foreach ($violations as $v)
                    <li class="flex flex-wrap items-start justify-between gap-3 py-3 first:pt-0 last:pb-0"
                        data-session-violation data-violation-type="{{ $v->violation_type->value }}">
                        <div class="min-w-0">
                            <p class="font-medium">
                                {{ $v->violation_type->label() }}
                                <span class="font-normal tabular-nums text-secondary">
                                    {{ $v->occurred_at->format('d M Y H:i:s') }}
                                </span>
                            </p>
                            @if (filled($v->description))
                                <p class="mt-0.5 text-caption text-secondary">{{ $v->description }}</p>
                            @endif
                        </div>
                        @php
                            $countedBadge = $v->counted ?? ($v->strategy ? null : $v->violation_type->countsTowardLimit());
                        @endphp
                        <x-badge :variant="$v->strategy && $v->counted === false ? 'warning' : ($countedBadge ? 'danger' : 'neutral')"
                                 class="shrink-0">
                            @if ($v->strategy && $v->counted === false)
                                Peringatan
                            @elseif ($v->strategy && $v->counted === true)
                                Memicu kunci
                            @else
                                {{ $countedBadge ? 'Dihitung' : 'Diblokir saja' }}
                            @endif
                        </x-badge>
                    </li>
                @endforeach
            </ol>
        @endif
    </x-card>

    @can('manageLock', $session)
        @if ($session->status->isLocked())
            <x-card class="mb-8">
                <div class="flex flex-wrap items-start justify-between gap-4">
                    <div>
                        <h2 class="text-base font-semibold">Pengendalian Sesi Terkunci</h2>
                        <p class="mt-0.5 text-caption text-secondary">
                            Hanya guru pemilik ujian yang dapat membuka kunci atau menutup sesi ini.
                            Token sekali pakai berlaku 10 menit.
                        </p>
                    </div>
                </div>

                @if (session('release_token'))
                    <div class="mt-4 rounded-md border border-warning/60 bg-warning/10 p-4">
                        <p class="text-sm font-medium">Token Pelepasan</p>
                        <p class="mt-1 font-mono text-lg tracking-widest">{{ session('release_token') }}</p>
                        <p class="mt-1 text-caption text-secondary">
                            Berakhir {{ \Illuminate\Support\Carbon::parse(session('release_token_expires_at'))->format('H:i') }}. Hanya berlaku sekali.
                        </p>
                    </div>
                @endif

        <div class="mt-4 grid gap-4 md:grid-cols-2">
            <form method="POST" action="{{ route('reports.sessions.release-token', $session) }}" class="rounded-md border border-line p-4">
                @csrf
                <p class="text-sm font-medium">Buat Token Pelepasan</p>
                <label class="mt-2 block text-caption text-secondary">Alasan (opsional)</label>
                <input type="text" name="reason" maxlength="255" class="mt-1 w-full rounded-md border border-line px-3 py-2 text-sm" placeholder="Siswa kembali ke pengawas">
                <div class="mt-3 flex justify-end">
                    <x-button variant="secondary" type="submit" data-loading-label="Membuat token…">Buat Token</x-button>
                </div>
            </form>

                    <form method="POST" action="{{ route('reports.sessions.reject-lock', $session) }}" class="rounded-md border border-danger/60 bg-danger/5 p-4" onsubmit="return confirm('Tolak membuka kunci dan nilai sesi ini dari jawaban yang sudah tersimpan?');">
                        @csrf
                        <p class="text-sm font-medium text-danger">Tolak & Nilai Sekarang</p>
                        <p class="mt-1 text-caption text-secondary">Sesi akan ditutup dan dinilai dari seluruh jawaban yang tersimpan di server.</p>
                        <div class="mt-3 flex justify-end">
                            <x-button variant="danger" type="submit" data-loading-label="Menilai…">Tolak & Nilai Sekarang</x-button>
                        </div>
                    </form>
                </div>
            </x-card>
        @endif
    @endcan

    <div class="space-y-4">
        @forelse ($answers as $index => $answer)
            @php
                $question = $answer->question;
                $options = $answer->displayOptions();
                $keyLabel = $answer->displayKey();
                $picked = $answer->answer;
                /*
                 * Skor maksimum soal ini dari pivot `exam_questions.points`
                 * (fallback `questions.default_points`) -- sumber yang sama
                 * dengan `ExamSessionService::grade()` dan
                 * `ManualGradingService::maxPoints()`. Peta `$petaPoin` diambil
                 * SEKALI di controller supaya 9 soal uraian tidak memicu 9
                 * query; kalau sumbernya berbeda dari perhitungan, angka di
                 * form dan angka di rekap bisa berbeda padahal keduanya
                 * sama-sama terlihat benar.
                 */
                $maksPoin = $question === null
                    ? 0
                    : app(\App\Services\ManualGradingService::class)
                        ->maxPoints($session, $question, $petaPoin);
            @endphp
            <x-card>
                <div class="flex flex-wrap items-start justify-between gap-3">
                    <p class="text-caption font-semibold uppercase tracking-wider text-secondary">
                        Soal {{ $index + 1 }} &middot;
                        {{ $question?->type->label() ?? 'Soal terhapus' }}
                        @if ($answer->isGraded())
                            &middot; {{ Poin::format($answer->score) }} poin
                        @endif
                    </p>

                    {{-- `isGraded()`, bukan `$answer->is_correct === null`:
                         cast boolean membuat NULL terbaca sebagai `false`,
                         sehingga soal uraian yang belum dinilai akan tampil
                         sebagai "Salah". Lihat StudentAnswer::isGraded(). --}}
                    <x-badge :variant="! $answer->isGraded() ? 'neutral' : ($answer->is_correct ? 'success' : 'warning')">
                        @if (! $answer->isGraded())
                            Belum Dinilai
                        @elseif ($answer->is_correct)
                            Benar
                        @elseif ($picked === null)
                            Kosong
                        @else
                            Salah
                        @endif
                    </x-badge>
                </div>

                @if ($question?->imageUrl())
                    <img src="{{ $question->imageUrl() }}" alt="Gambar soal {{ $index + 1 }}"
                         class="mt-3 max-h-56 rounded-md border border-line">
                @endif

                <div class="mt-2 whitespace-pre-line text-sm leading-relaxed">
                    {!! HtmlSanitizer::display($question?->text) !!}
                </div>

                @if ($question?->isMultipleChoice())
                    <ul class="mt-4 space-y-2">
                        @foreach ($options as $label => $text)
                            @php
                                $isPicked = $picked === $label;
                                $isKey = $keyLabel === $label;
                            @endphp
                            <li @class([
                                'flex items-start gap-2.5 rounded-md border px-3 py-2 text-sm',
                                'border-success/40 bg-success/5' => $isKey,
                                'border-brand/40 bg-brand/5' => $isPicked && ! $isKey,
                                'border-line' => ! $isKey && ! $isPicked,
                            ])>
                                <span class="font-semibold tabular-nums text-secondary">{{ $label }}</span>
                                <span class="flex-1">{!! HtmlSanitizer::display($text) !!}</span>
                                @if ($isKey)
                                    <x-badge variant="success" class="shrink-0">Kunci</x-badge>
                                @endif
                                @if ($isPicked)
                                    <x-badge variant="info" class="shrink-0">Jawaban Siswa</x-badge>
                                @endif
                            </li>
                        @endforeach
                    </ul>

                    @if ($picked === null)
                        <p class="mt-3 text-caption text-secondary">
                            Siswa tidak memilih jawaban pada soal ini.
                        </p>
                    @endif
                @else
                    <div class="mt-4 rounded-md border border-line bg-muted/40 px-3 py-2.5">
                        <p class="text-caption font-medium uppercase tracking-wider text-secondary">
                            Jawaban Siswa
                        </p>
                        <p class="mt-1 whitespace-pre-line text-sm">
                            @if ($picked === null || trim($picked) === '')
                                <span class="text-secondary">Siswa tidak menjawab soal uraian ini.</span>
                            @else
                                {!! HtmlSanitizer::display($picked) !!}
                            @endif
                        </p>
                    </div>

                    @if ($answer->trashedQuestion())
                        {{-- Soal yang sudah di-soft-delete DIKECUALIKAN dari
                             penilaian, dan ini bukan sekadar soal tampilan.

                             `Exam::questions()` tidak memakai `withTrashed()`,
                             jadi `max_score` sesi tidak ikut menghitung soal
                             ini, dan `ExamSessionService::grade()` juga
                             melewatinya. Kalau formnya tetap muncul di sini,
                             guru bisa mengetik nilai yang masuk ke pembilang
                             tanpa pernah masuk ke penyebut -- persentase
                             rekap jadi tidak bisa dijelaskan siapa pun.

                             Konsisten dengan auto-grading: tidak bisa dinilai,
                             tidak masuk hitungan. Soal ini ditampilkan hanya
                             supaya guru bisa membaca isinya. --}}
                        <p class="mt-3 text-caption text-secondary">
                            Soal ini sudah dihapus dari Bank Soal, jadi tidak
                            lagi masuk hitungan nilai dan tidak bisa dinilai.
                        </p>
                    @elseif ($answer->isGraded())
                        <p class="mt-3 text-caption text-secondary">
                            Nilai soal ini
                            <span class="font-medium text-primary">
                                {{ Poin::format($answer->score) }} dari {{ Poin::format($maksPoin) }} poin
                            </span>
                            sudah tersimpan di langkah penilaian. Mengubahnya
                            akan langsung mengubah nilai akhir pada rekap.
                        </p>
                    @elseif (blank($picked))
                        <p class="mt-3 text-caption text-secondary">
                            Soal uraian ini tidak dijawab, jadi sudah dihitung 0
                            poin tanpa perlu dinilai manual.
                        </p>
                    @else
                        {{-- Satu-satunya input adalah ANGKA. Tidak ada pilihan
                             "Benar"/"Salah" terpisah: `is_correct` diturunkan
                             dari `score` (lihat ManualGradingService). Dua
                             input untuk satu fakta bisa tidak konsisten —
                             guru bisa mencetrik Benar lalu mengetik 3 dari 10. --}}
                        <form method="POST"
                              action="{{ route('reports.answer.grade', ['session' => $session, 'answer' => $answer]) }}"
                              class="mt-4 rounded-md border border-line bg-neutral p-4">
                            @csrf

                            {{-- Error HANYA untuk form ini. Tanpa `@if`, kotak
                                 alert kosong akan muncul di setiap form
                                 penilaian begitu satu nilai gagal, dan guru
                                 tidak tahu yang bermasalah mana. --}}
                            @php($kunciGalat = "answers.{$answer->id}")

                            @if ($errors->has($kunciGalat))
                                <x-alert variant="danger" class="mb-3">
                                    {{ $errors->first($kunciGalat) }}
                                </x-alert>
                            @endif

                            <div class="flex flex-wrap items-end gap-3">
                                <label class="block w-40">
                                    <span class="mb-1.5 block text-label font-medium text-secondary">
                                        Nilai
                                    </span>
                                    {{-- Kunci field pakai `answers[<id>]` (bukan `score` polos) karena
                                     satu halaman bisa memuat LEBIH DARI SATU
                                     form penilaian. Dengan kunci polos, pesan
                                     galat tidak bisa tahu form mana yang salah
                                     dan `old()` akan mengisi semua form dengan
                                     angka yang sama -- termasuk form untuk soal
                                     yang tidak sedang dinilai.

                                     Pesan galat dibaca dengan notasi TITIK
                                     (`answers.6`) sementara nama field-nya
                                     kurung siku (`answers[6]`): itu memang dua
                                     bentuk berbeda pada Laravel, bukan
                                     kekacauan. `old()` memakai titik; name
                                     attribute memakai kurung siku. --}}
                                    <input type="number"
                                           name="answers[{{ $answer->id }}]"
                                           value="{{ old("answers.{$answer->id}") }}"
                                           min="0"
                                           max="{{ $maksPoin }}"
                                           step="0.5"
                                           required
                                           aria-describedby="skor-maks-{{ $answer->id }}"
                                           @class([
                                               'h-11 w-full rounded-md border bg-neutral px-3 text-sm tabular-nums transition-colors focus:border-brand',
                                               'border-danger' => $errors->has("answers.{$answer->id}"),
                                               'border-line' => ! $errors->has("answers.{$answer->id}"),
                                           ])>
                                </label>

                                <x-button type="submit" variant="primary" data-loading-label="Menyimpan nilai…">
                                    <x-icon name="success" /> Simpan Nilai
                                </x-button>
                            </div>

                            <p id="skor-maks-{{ $answer->id }}" class="mt-1.5 text-caption text-secondary">
                                Dari {{ $maksPoin }} poin
                            </p>

                            <p class="mt-3 text-caption text-secondary">
                                Boleh nilai sebagian, misalnya 7 dari 10. Nilai
                                di atas {{ $maksPoin }} akan ditolak — tidak
                                dijepit, karena angka yang dijepit terlihat
                                seperti nilai yang sah.
                            </p>
                        </form>
                    @endif
                @endif

                @if ($answer->is_doubtful)
                    <p class="mt-3 text-caption text-warning">
                        Siswa menandai soal ini sebagai ragu saat menjawab.
                    </p>
                @endif
            </x-card>
        @empty
            <x-card>
                <div class="flex flex-col items-center gap-2 py-10 text-center">
                    <x-icon name="exam" class="h-10 w-10 text-secondary/60" />
                    <p class="font-medium">Belum ada jawaban yang tersimpan.</p>
                    <p class="max-w-sm text-sm text-secondary">
                        Sesi ini berakhir tanpa satu pun jawaban masuk.
                    </p>
                </div>
            </x-card>
        @endforelse
    </div>
</x-layouts.app>