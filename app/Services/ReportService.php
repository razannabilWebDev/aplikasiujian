<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ResultStatus;
use App\Models\Exam;
use App\Models\ExamSession;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rekap nilai ujian (Fase 3B, PRD § 2F, `skills/scoring_report.md`).
 *
 * Prinsip yang dipegang di sini:
 *
 *  - TIDAK ADA perhitungan ulang nilai. `ExamSessionService::grade()` sudah
 *    menulis `score`/`max_score` sekali saat sesi jadi final, dan objek itu
 *    yang jadi sumber kebenaran. Menghitung ulang dari jawaban di sini
 *    berisiko menghasilkan angka yang berbeda dari yang dilihat guru.
 *  - Penghitungan di SQL, bukan di loop PHP. Jumlah benar/salah/kosong
 *    datang dari `withCount` bersyarat, bukan dari memuat seluruh
 *    `student_answers` ke memori — sesuai `skills/scoring_report.md` § 1.
 *  - Otorisasi TIDAK diulang di sini. Ujian sudah dicek `ExamPolicy` di
 *    controller; service ini tidak pernah menerima `User` sebagai filter
 *    supaya tidak ada dua sumber kebenaran soal "ujian mana yang boleh
 *    dibuka siapa".
 */
class ReportService
{
    /**
     * Agregat per sesi yang harus sudah ter-select sebelum `ResultStatus`
     * boleh dipakai.
     *
     * @var array<int, string>
     */
    private const AGGREGATES = [
        'answers_total',
        'answers_correct',
        'answers_wrong',
        'answers_unanswered',
        'answers_ungraded',
    ];

    /**
     * Satu baris rekap per sesi siswa pada satu ujian.
     *
     * Sesi yang masih `ongoing` TIDAK disembunyikan: siswa yang sedang
     * ujian tetap muncul dengan nilai kosong dan badge "Belum Dinilai",
     * supaya pengawas bisa melihat siapa yang belum selesai — bukan
     * mengira tidak ikut ujian.
     *
     * @return Collection<int, ExamSession>
     */
    public function summaryFor(Exam $exam): Collection
    {
        $sessions = ExamSession::query()
            ->where('exam_id', $exam->getKey())
            ->with('user:id,name,username,class_name')
            ->withCount([
                'answers as answers_total',
                'answers as answers_correct' => fn (Builder $query): Builder => $query->where('is_correct', true),
                'answers as answers_wrong' => fn (Builder $query): Builder => $query->where('is_correct', false),
                'answers as answers_unanswered' => fn (Builder $query): Builder => $query->whereNull('answer'),
                // Uraian yang masih menunggu penilaian manual (sub-tahap berikutnya)
                'answers as answers_ungraded' => fn (Builder $query): Builder => $query->whereNull('is_correct'),
            ])
            ->orderBy('submit_time')
            ->orderBy('id')
            ->get();

        // `fromSession()` membaca `passing_score`; exam sudah ada di tangan
        // jadi relasinya dipasang manual alih-alih satu query per sesi.
        $sessions->each(fn (ExamSession $session): ExamSession => $session->setRelation('exam', $exam));

        return $sessions;
    }

    /**
     * Rata-rata persentase nilai per ujian untuk halaman daftar rekap.
     *
     * Dihitung dalam SQL karena daftar ini menampilkan banyak ujian sekaligus;
     * melakukan `statistics()` per ujian berarti satu query per baris. Sesi
     * yang belum dinilai otomatis tertinggal oleh `whereNotNull('score')`,
     * dan sesi tanpa poin (`max_score = 0`) tertinggal oleh `CASE` yang
     * mengembalikan NULL — `AVG` mengabaikan NULL.
     *
     * PENTING — literal `100.0` itu WAJIB desimal, bukan `100`. Pada
     * MariaDB, `score / max_score` untuk kolom `decimal(8,2)` keluar
     * sebagai `0` (pembagian bulat), sehingga `score / max_score * 100`
     * selalu 0 dan rata-rata kelas tampil sebagai 0% padahal ada nilai
     * di dalamnya. Mengalikan dengan literal desimal lebih dulu memaksa
     * seluruh ekspresi keluar dari aritmetika bulat.
     * `tests/Feature/Exam/ExamReportTest.php` mengunci perilaku ini.
     *
     * @param  array<int, int>  $examIds
     * @return Collection<int, float>
     */
    public function averagePercentages(array $examIds): Collection
    {
        if ($examIds === []) {
            return new Collection;
        }

        return ExamSession::query()
            ->selectRaw(
                'exam_id, AVG(CASE WHEN max_score > 0 THEN score * 100.0 / NULLIF(max_score, 0) END) AS avg_pct'
            )
            ->whereIn('exam_id', $examIds)
            ->whereNotNull('score')
            ->groupBy('exam_id')
            ->get()
            ->mapWithKeys(fn (ExamSession $row): array => [
                (int) $row->getAttribute('exam_id') => round((float) $row->getAttribute('avg_pct'), 1),
            ]);
    }

    /**
     * Angka-angka kartu ringkasan di atas tabel rekap.
     *
     * Rata-rata/tertinggi/terendah HANYA menghitung sesi yang sudah dinilai.
     * Menyertakan sesi `ongoing` (nilai null) akan membuat rata-rata turun
     * bukan karena ada yang salah, tapi karena yang belum selesai — angka
     * yang menyesatkan dan tidak bisa dipertanggungjawabkan ke guru.
     *
     * @param  Collection<int, ExamSession>  $sessions
     * @return array{participants: int, graded: int, pending: int, average: ?float, highest: ?float, lowest: ?float}
     */
    public function statistics(Collection $sessions): array
    {
        $percentages = $sessions
            ->map(fn (ExamSession $session): ?float => ResultStatus::percentage($session))
            ->filter(fn (?float $value): bool => $value !== null)
            ->values();

        return [
            'participants' => $sessions->count(),
            'graded' => $percentages->count(),
            'pending' => $sessions->count() - $percentages->count(),
            'average' => $percentages->isEmpty() ? null : round((float) $percentages->avg(), 1),
            'highest' => $percentages->isEmpty() ? null : (float) $percentages->max(),
            'lowest' => $percentages->isEmpty() ? null : (float) $percentages->min(),
        ];
    }

    /**
     * Ringkasan satu baris per sesi, sudah lengkap dengan status dan
     * persentase — bentuk yang sama persis dipakai tabel HTML maupun CSV,
     * supaya angka yang diunduh guru tidak mungkin berbeda dari yang
     * mereka lihat di layar.
     *
     * @param  Collection<int, ExamSession>  $sessions
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(Collection $sessions): Collection
    {
        return $sessions->map(fn (ExamSession $session): array => [
            'session' => $session,
            'name' => $session->user?->name ?? '(Siswa terhapus)',
            'username' => $session->user?->username ?? '-',
            'class_name' => $session->user?->class_name ?? '-',
            ...$this->counts($session),
            'score' => $session->score === null ? null : (float) $session->score,
            'max_score' => (float) $session->max_score,
            'percentage' => ResultStatus::percentage($session),
            'violations' => (int) $session->violation_count,
            'status' => ResultStatus::fromSession($session),
            // Jumlah jawaban uraian yang masih menunggu penilaian manual
            // (sub-tahap 3C). Disini angka mentah dari agregat
            // `answers_ungraded`, bukan status hasil akhirnya -- supaya guru
            // bisa membedakan "belum dinilai" dari "dinilai 0 karena salah".
            'ungraded' => (int) $session->getAttribute('answers_ungraded'),
        ]);
    }

    /**
     * Ekspor CSV rekap nilai (`skills/scoring_report.md` § 2).
     *
     * CSV murni PHP tanpa library spreadsheet: `fputcsv` sudah menangani
     * quoting koma, tanda kutip, dan newline di dalam teks nama, dan
     * menambah dependency hanya untuk satu file unduhan tidak sebanding.
     *
     * DELIMITER KOMA, DAN ITU BUKAN PILIHAN BEBAS.
     *
     * Dua hal yang mengikat delimiter ke koma secara teknis:
     *
     *  1. `text/csv` berarti RFC 4180, yang delimiternya koma. Excel,
     *     LibreOffice, dan Google Sheets semuanya mengenali koma tanpa
     *     perlu konfigurasi.
     *  2. Angka di file ini DICETAK dengan titik desimal dan tanpa pemisah
     *     ribuan (lihat `stringify()`). Dua hal itu tidak bisa dibalik:
     *     kalau delimiternya koma, angka desimalnya harus titik. Kalau
     *     pernah ditulis titik koma, angka `66.7` aman — tapi begitu
     *     delimiternya koma, angka itu jadi `66,7` dan setiap baris meledak
     *     jadi kolom tambahan. Sekarang delimiter dan format angka sudah
     *     satu paket yang tidak boleh dipisah.
     *
     * File pernah ditulis dengan titik koma dan gejalanya: Excel yang
     * memecah baris dengan koma menaruh SELURUH isi baris di satu kolom,
     * karena tidak satupun koma yang dia cari ada. Test lama tidak pernah
     * menangkapnya karena `csvBaris()` mem-parse dengan delimiter yang sama
     * dengan penulisnya — uji tautologis. Sekarang test CSV mem-parse
     * delimiter secara literal dan mengunci jumlah kolom tiap baris.
     *
     * `escape: ''` diminta eksplisit karena pada PHP 8.5 `fputcsv` sudah
     * berdeprecation: default-nya akan berubah dari backslash ke quoting
     * RFC 4180. Kosongkan sekarang supaya escape-nya stabil dan sesuai RFC,
     * dan supaya file ini tidak mulai diam-diam berbeda kalau PHP di
     * server lain diperbarui.
     *
     * Dua detail lain yang sering terlewat, keduanya tetap ditangani:
     *  - BOM UTF-8 di depan. Tanpa BOM, Excel membuka CSV dengan asumsi
     *    ANSI sehingga karakter non-ASCII rusak jadi mojibake.
     *  - Prefix `'` pada sel yang diawali `= + - @`. Tanpa ini, nama siswa
     *    yang diawali `=HYPERLINK(...)` akan dieksekusi spreadsheet begitu
     *    file dibuka — CSV injection (PRD: security first).
     */
    public function csvFor(Exam $exam): StreamedResponse
    {
        $rows = $this->rows($this->summaryFor($exam));
        $kkm = $exam->passing_score === null ? null : (float) $exam->passing_score;

        return response()->streamDownload(function () use ($rows, $kkm): void {
            $handle = fopen('php://output', 'wb');

            fwrite($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'No',
                'Nama Siswa',
                'NIS',
                'Kelas',
                'Benar',
                'Salah',
                'Kosong',
                'Nilai',
                'Skor Maksimum',
                'Persentase',
                'KKM',
                'Status',
                'Jumlah Pelanggaran',
                'Waktu Kumpul',
            ], ',', escape: '');

            foreach ($rows as $index => $row) {
                fputcsv($handle, array_map(
                    fn (mixed $value): string => $this->sanitizeCell($this->stringify($value)),
                    [
                        $index + 1,
                        $row['name'],
                        $row['username'],
                        $row['class_name'],
                        $row['correct'],
                        $row['wrong'],
                        $row['blank'],
                        $row['score'],
                        $row['max_score'],
                        $row['percentage'],
                        $kkm,
                        $row['status']->label(),
                        $row['violations'],
                        $row['session']->submit_time?->format('Y-m-d H:i:s'),
                    ],
                ), ',', escape: '');
            }

            fclose($handle);
        }, $this->filenameFor($exam), [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }

    /**
     * Nama file unduhan. Judul ujian bisa berisi karakter non-ASCII dan
     * tanda baca yang tidak sah di nama file, jadi slug di-*fallback* kalau
     * hasilnya kosong (mis. judul seluruhnya simbol).
     */
    private function filenameFor(Exam $exam): string
    {
        $slug = preg_replace('/[^a-z0-9\-]/', '', Str::slug($exam->title)) ?? '';

        return sprintf(
            'rekap-nilai-%s-%s.csv',
            $slug !== '' ? $slug : 'ujian',
            $exam->getKey(),
        );
    }

    /**
     * Benar/salah/kosong dari agregat SQL, dengan penjaga agar tidak
     * diam-diam melaporkan nol kalau atributnya belum di-select.
     *
     * @return array{correct: int, wrong: int, blank: int, total: int}
     */
    private function counts(ExamSession $session): array
    {
        foreach (self::AGGREGATES as $aggregate) {
            if (! array_key_exists($aggregate, $session->getAttributes())) {
                throw new \LogicException(sprintf(
                    'Atribut "%s" belum di-select. Panggil ReportService::summaryFor() dulu.',
                    $aggregate,
                ));
            }
        }

        return [
            'correct' => (int) $session->getAttribute('answers_correct'),
            'wrong' => (int) $session->getAttribute('answers_wrong'),
            // "Kosong" = jawaban tidak diisi sama sekali. Untuk PG, jawaban
            // kosong dihitung SALAH oleh auto-grading (3A), jadi kolom ini
            // adalah rinciannya, bukan jumlah tambahan.
            'blank' => (int) $session->getAttribute('answers_unanswered'),
            'total' => (int) $session->getAttribute('answers_total'),
        ];
    }

    private function stringify(mixed $value): string
    {
        return match (true) {
            $value === null => '',
            is_bool($value) => $value ? 'Ya' : 'Tidak',
            is_float($value) => rtrim(rtrim(number_format($value, 2, '.', ''), '0'), '.') ?: '0',
            default => (string) $value,
        };
    }

    /**
     * Cegah CSV injection: spreadsheet memperlakukan sel yang diawali
     * `= + - @` sebagai formula, sehingga teks milik siswa bisa jadi
     * perintah. Awalan kutip tunggal memaksa sel dibaca sebagai teks.
     */
    private function sanitizeCell(string $value): string
    {
        return preg_match('/^[=+\-@\t\r]/', $value) === 1 ? "'".$value : $value;
    }
}
