<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\ResultStatus;
use App\Enums\ViolationType;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\User;
use App\Models\Violation;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Laporan Pelanggaran (PRD § 2G, Fase 3 -- item 8.2).
 *
 * Tiga hal yang diminta PRD dan tiga hal yang dijawab service ini:
 *
 *  - **Daftar Indisipliner** -> `sessions()` + `rows()`: satu baris per sesi
 *    yang punya catatan, bukan per siswa. Yang dihitung adalah sesi, sebab
 *    satu siswa bisa punya beberapa sesi dan log-nya harus terpisah.
 *  - **Log Historis** -> `log()`: satu baris per kejadian, lengkap dengan
 *    waktu dari jam server (`occurred_at`, lihat
 *    `ExamSessionService::logViolation()`).
 *  - **Visualisasi** -> `statistics()` + `breakdown()`: kartu ringkasan dan
 *    rincian per jenis. Bentuknya kartu + tabel, PERSIS seperti yang ditulis
 *    `DESIGN_SYSTEM.md` § 12 dan § 14, bukan grafik. Dokumen itu tidak punya
 *    satu pun aturan chart, jadi memakai pustaka grafik di sini berarti
 *    menciptakan gaya visual yang tidak ada di design system.
 *
 * PENTING -- angka "pelanggaran" di halaman ini SELALU dihitung ulang dari
 * tabel `violations`, bukan dibaca dari `exam_sessions.violation_count`.
 *
 * Alasannya bukan sekadar preferensi. `logViolation()` menambah counter dari
 * model yang sudah ada di memori (`$session->violation_count + 1`), jadi dua
 * request yang bersamaan bisa sama-sama menulis angka yang sama sementara
 * tabel `violations` sudah mencatat dua baris. Counter bisa meleset, log
 * tidak bisa, dan yang jadi bukti di halaman ini adalah log. Dengan menghitung
 * ulang, angka pada kartu ringkasan, rincian per jenis, dan daftar
 * indisipliner dijamin berasal dari satu sumber yang sama, jadi tidak mungkin
 * saling bertentangan di layar yang sama.
 *
 * Otorisasi (level "boleh dibuka atau tidak") TIDAK diulang di sini. Service ini
 * hanya membatasi DAFTAR sesuai viewer -- persis seperti
 * `ReportController::index()`. Penegakan ExamPolicy tetap di controller.
 */
class ViolationReportService
{
    /**
     * Karakter escape untuk pola `LIKE`, dinyatakan eksplisit di setiap query.
     */
    private const LIKE_ESCAPE = '\\';

    /**
     * Sesi yang punya catatan pelanggaran, dalam cakupan filter.
     *
     * Cakupan selalu memuat "sesi punya minimal satu catatan", karena halaman
     * ini adalah daftar indisipliner: sesi yang tidak pernah terdeteksi tidak
     * bisa punya baris di dalamnya.
     *
     * Dua `withCount` dipakai (bukan `with('violations')`) karena halaman ini
     * hanya butuh ANGKA per sesi, bukan isi log-nya; isi log punya barisnya
     * sendiri di `log()`. Memuat relasinya di sini akan menarik ribuan baris
     * ke memori hanya untuk menghitung angka yang bisa jadi subselect.
     *
     * @return Collection<int, ExamSession>
     */
    public function sessions(?User $viewer, ?int $examId, ?string $search): Collection
    {
        return $this->scopeSessions(ExamSession::query(), $viewer, $examId, $search)
            ->with([
                'user:id,name,username,class_name',
                'exam:id,title,max_violations',
            ])
            ->withCount([
                'violations as violations_logged',
                'violations as violations_counted' => fn (Builder $query): Builder => $query->where(function (Builder $q): void {
                    $q->where('counted', true)
                        ->orWhere(fn (Builder $q2) => $q2->whereNull('counted')->whereIn('violation_type', ViolationType::countedValues()));
                }),
            ])
            ->orderByDesc('id')
            ->get();
    }

    /**
     * Satu baris laporan per sesi.
     *
     * Bentuknya dipakai apa adanya oleh tabel HTML, jadi angka yang tampil di
     * layar berasal dari objek yang sama dengan angka yang dipakai kartu
     * ringkasan. Tidak ada hitung ulang di Blade.
     *
     * @param  Collection<int, ExamSession>  $sessions
     * @return Collection<int, array<string, mixed>>
     */
    public function rows(Collection $sessions): Collection
    {
        return $sessions->map(fn (ExamSession $session): array => $this->row($session));
    }

    /**
     * Angka-angka kartu ringkasan.
     *
     * `totalLogged` menghitung SEMUA baris log, termasuk yang berbobot 0
     * (klik kanan, copy, paste). Itu disengaja: kejadian itu benar-benar
     * terjadi dan memang dicatat, hanya tidak menambah counter. Kalau kartu
     * ini hanya menghitung berbobot 1, pengawas akan melihat "0" padahal ada
     * tujuh baris di tabel riwayat pada halaman yang sama.
     *
     * @param  Collection<int, ExamSession>  $sessions
     * @param  Collection<int, array{type: ViolationType, total: int, share: float}>  $breakdown
     * @return array{totalLogged: int, students: int, atThreshold: int, topType: ?array{type: ViolationType, total: int}}
     */
    public function statistics(Collection $sessions, Collection $breakdown): array
    {
        $top = $breakdown->first();

        return [
            'totalLogged' => (int) $sessions->sum(
                fn (ExamSession $session): int => (int) $session->getAttribute('violations_logged')
            ),
            /*
             * "Siswa terdeteksi" = jumlah SESI bermasalah, bukan jumlah orang.
             * Satu siswa yang mengulang ujian punya dua sesi dan dua catatan
             * terpisah; menyatukan keduanya jadi satu angka menutupi fakta
             * bahwa dua ujiannya sama-sama bermasalah.
             */
            'students' => $sessions->count(),
            'atThreshold' => $sessions->filter(
                fn (ExamSession $session): bool => $this->row($session)['atThreshold'] === true
            )->count(),
            'topType' => $top === null
                ? null
                : ['type' => $top['type'], 'total' => $top['total']],
        ];
    }

    /**
     * Rincian per jenis pelanggaran ("visualisasi", DESIGN_SYSTEM.md § 12).
     *
     * SENGAJA mengabaikan filter `type`. Kalau rinciannya ikut disaring,
     * begitu guru memilih satu jenis, baris lainnya hilang dan halaman ini
     * berhenti menjadi gambaran lengkap -- padahal itulah yang paling
     * dibutuhkan saat guru bertanya jenis apa yang paling sering muncul.
     *
     * @return Collection<int, array{type: ViolationType, total: int, share: float}>
     */
    public function breakdown(?User $viewer, ?int $examId, ?string $search): Collection
    {
        $counts = $this->scopeViolations(Violation::query(), $viewer, $examId, $search)
            ->select('violation_type')
            ->selectRaw('COUNT(*) AS total')
            ->groupBy('violation_type')
            ->pluck('total', 'violation_type');

        $grand = (int) $counts->sum();

        return collect(ViolationType::cases())
            ->map(function (ViolationType $type) use ($counts, $grand): array {
                $total = (int) ($counts[$type->value] ?? 0);

                return [
                    'type' => $type,
                    'total' => $total,
                    /*
                     * Pembagian dengan desimal, bukan bulat. `total / $grand`
                     * dengan dua bilangan bulat keluar dari aritmetika bulat
                     * di MariaDB dan hasilnya 0, jadi rinciannya selalu 0%.
                     * Bandingkan Catatan yang sama di
                     * `ReportService::averagePercentages()`.
                     */
                    'share' => $grand === 0 ? 0.0 : round($total * 100.0 / $grand, 1),
                ];
            })
            /*
             * Jenis yang tidak pernah terjadi disembunyikan: sembilan baris
             * dengan enam baris nol membuat halaman sulit dibaca dan tidak
             * menambah informasi apa pun.
             */
            ->filter(fn (array $row): bool => $row['total'] > 0)
            ->sortByDesc('total')
            ->values();
    }

    /**
     * Log historis: satu baris per kejadian, terbaru dulu (PRD § 2G).
     *
     * Dipaginasi, bukan `get()`. Log ini tumbuh tanpa batas selama ujian
     * berjalan, dan memuat semuanya ke memori untuk ditampilkan di tabel
     * paling bawah halaman akan membuat halaman rekap tidak bisa dibuka.
     *
     * @return LengthAwarePaginator<int, Violation>
     */
    public function log(
        ?User $viewer,
        ?int $examId,
        ?string $search,
        ?ViolationType $type,
        int $perPage = 50,
    ): LengthAwarePaginator {
        return $this->scopeViolations(Violation::query(), $viewer, $examId, $search)
            ->with([
                'session:id,user_id,exam_id',
                'session.user:id,name,username',
                'session.exam:id,title',
            ])
            ->when($type !== null, fn (Builder $query): Builder => $query->where('violation_type', $type->value))
            /*
             * `id` sebagai pengurutan kedua itu WAJIB, bukan hiasan. Tanpa
             * itu, beberapa baris dengan `occurred_at` yang sama (sistem bisa
             * mencatat dua kejadian dalam satu detik) datang dengan urutan
             * yang berbeda tiap request, sehingga baris yang sama muncul di
             * dua halaman berbeda dan halaman berikutnya terlihat seolah
             * punya isi lebih sedikit.
             */
            ->orderByDesc('occurred_at')
            ->orderByDesc('id')
            ->paginate($perPage)
            ->withQueryString();
    }

    /**
     * Ujian yang boleh dipakai sebagai filter.
     *
     * Hanya ujian yang benar-benar punya sesi, persis seperti daftar di
     * `ReportController::index()`: pilihan filter yang selalu kosong hanya
     * menambah beban baca.
     *
     * @return Collection<int, Exam>
     */
    public function filterableExams(?User $viewer): Collection
    {
        return Exam::query()
            ->with('subject:id,name')
            ->when($viewer?->isGuru() === true, fn (Builder $query): Builder => $query->where('created_by', $viewer->id))
            ->has('sessions')
            ->orderByDesc('start_time')
            ->get();
    }

    /**
     * Satu baris laporan; bentuk yang sama dipakai kartu dan tabel.
     *
     * @return array<string, mixed>
     */
    private function row(ExamSession $session): array
    {
        $logged = (int) $session->getAttribute('violations_logged');
        $counted = (int) $session->getAttribute('violations_counted');

        /*
         * `max_violations` dibaca lewat relasi yang sudah di-eager-load. Kalau
         * relasinya somehow tidak ada, ambangnya dianggap tidak terbatas:
         * lebih baik baris ini tidak diberi cap merah daripada diberi cap
         * berdasarkan angka tebakan.
         */
        $threshold = $session->exam?->max_violations;

        return [
            'session' => $session,
            'name' => $session->user?->name ?? '(Siswa terhapus)',
            'username' => $session->user?->username ?? '-',
            'class_name' => $session->user?->class_name ?? '-',
            'exam_title' => $session->exam?->title ?? '(Ujian terhapus)',
            'started_at' => $session->start_time,
            'submitted_at' => $session->submit_time,
            'percentage' => ResultStatus::percentage($session),
            'logged' => $logged,
            'counted' => $counted,
            /*
             * Sisanya dipisahkan supaya pengawas bisa membaca bedanya: lima
             * klik kanan bukan "lima pelanggaran" menurut counter, dan
             * kejadiannya tidak boleh hilang dari laporan.
             */
            'blocked' => max(0, $logged - $counted),
            'threshold' => $threshold,
            'atThreshold' => $threshold !== null && $counted >= $threshold,
        ];
    }

    /**
     * Cakupan sesi yang sama untuk semua pembacaan di halaman ini.
     *
     * @param  Builder<ExamSession>  $query
     * @return Builder<ExamSession>
     */
    private function scopeSessions(Builder $query, ?User $viewer, ?int $examId, ?string $search): Builder
    {
        return $query
            ->whereHas('violations')
            ->when($examId !== null, fn (Builder $q): Builder => $q->where('exam_id', $examId))
            ->when($viewer?->isGuru() === true, fn (Builder $q): Builder => $q->whereHas(
                'exam',
                fn (Builder $e): Builder => $e->where('created_by', $viewer->id)
            ))
            ->when($search !== null, fn (Builder $q): Builder => $q->whereHas(
                'user',
                /*
                 * `where(closure)` di dalam `whereHas` itu WAJIB, bukan
                 * gaya penulisan. Tanpa pembungkus itu, wheres yang kita
                 * tambahkan disambung dengan boolean `or` ke syarat relasi
                 * milik Eloquent:
                 *
                 *   exists (select * from users
                 *     where exam_sessions.user_id = users.id
                 *       or (name LIKE ?))          <-- selalu benar
                 *
                 * sehingga pencarian TIDAK PERNAH memfilter apa pun. Gejalanya
                 * tidak mencolok -- halamannya tetap 200, dan yang muncul
                 * justru daftar yang terlalu banyak. Pembungkus `where()`
                 * membuat syarat pencarian jadi satu grup yang di-AND-kan
                 * dengan syarat relasi.
                 */
                fn (Builder $u): Builder => $u->where(
                    function (Builder $u) use ($search): void {
                        foreach (['name', 'username'] as $column) {
                            $u->orWhereRaw(
                                sprintf('%s LIKE ? ESCAPE ?', $column),
                                ['%'.$this->likePattern($search).'%', self::LIKE_ESCAPE],
                            );
                        }
                    }
                )
            ));
    }

    /**
     * Cakupan yang sama, di atas tabel `violations`.
     *
     * Diturunkan dari `scopeSessions()` lewat `whereHas`, bukan dari
     * `whereIn('session_id', $ids)` hasil pemanggilan sebelumnya: yang kedua
     * mengikat halaman ini pada jumlah sesi yang kebetulan ada di memori, dan
     * `IN (...)` dengan ribuan id adalah query plan yang lambat.
     *
     * @param  Builder<Violation>  $query
     * @return Builder<Violation>
     */
    private function scopeViolations(Builder $query, ?User $viewer, ?int $examId, ?string $search): Builder
    {
        return $query->whereHas(
            'session',
            fn (Builder $session): Builder => $this->scopeSessions($session, $viewer, $examId, $search)
        );
    }

    /**
     * Escape wildcard LIKE supaya ketikan `%` atau `_` oleh pengguna dicari
     * sebagai teks biasa, bukan sebagai wildcard.
     *
     * Dua lapis yang wajib ada di sini, dan keduanya sudah teruji:
     *
     *  - **Escape-nya harus dinyatakan eksplisit** lewat klausa `ESCAPE`.
     *    MariaDB memakai `\` sebagai karakter escape bawaan, tapi SQLite tidak
     *    punya karakter escape bawaan sama sekali -- `\` di sana hanya
     *    karakter biasa. Tanpa klausa `ESCAPE`, pola `%\%\%` berarti "cari
     *    teks yang memuat dua garis miring" di MySQL dan "cari teks yang
     *    memuat dua karakter apa pun" di SQLite: hasil pencarian untuk
     *    kata `%` benar di produksi dan salah di test.
     *  - **Dari sisi SQL injection sudah aman** karena kedua nilainya tetap
     *    di-bind sebagai parameter. Yang belum aman adalah polanya: pola
     *    `%kata%` tanpa escape cocok dengan apa pun, jadi guru mengira dia
     *    sedang mencari satu nama dan sebenarnya sedang melihat semua.
     */
    private function likePattern(string $search): string
    {
        return str_replace(
            [self::LIKE_ESCAPE, '%', '_'],
            [self::LIKE_ESCAPE.self::LIKE_ESCAPE, self::LIKE_ESCAPE.'%', self::LIKE_ESCAPE.'_'],
            $search,
        );
    }
}
