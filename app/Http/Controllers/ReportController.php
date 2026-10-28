<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\SessionStatus;
use App\Enums\ViolationType;
use App\Http\Requests\Report\GradeEssayRequest;
use App\Http\Requests\Report\IssueReleaseTokenRequest;
use App\Http\Requests\Report\RejectLockRequest;
use App\Http\Requests\Report\ViolationReportRequest;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\StudentAnswer;
use App\Services\ExamSessionService;
use App\Services\ManualGradingService;
use App\Services\ReportService;
use App\Services\ViolationReportService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * Rekap Nilai & Pelanggaran (PRD § 2F, Fase 3B).
 *
 * Akses: Admin & Guru lewat route middleware. Kepemilikan ujian dijaga
 * `ExamPolicy` persis seperti `ExamController` — termasuk pada drilldown
 * per sesi, yang WAJIB dicek lewat `$session->exam`, bukan hanya lewat role.
 * Kalau hanya dicek role, guru bisa mengetik `/reports/sessions/99` dan
 * membaca nilai ujian milik guru lain.
 */
class ReportController extends Controller
{
    public function __construct(
        private readonly ReportService $reports,
        private readonly ManualGradingService $grading,
        private readonly ViolationReportService $violations,
        private readonly ExamSessionService $sessions,
    ) {}

    /**
     * Daftar ujian yang sudah punya sesi siswa — titik awal untuk memilih
     * ujian mana yang mau direkap.
     *
     * Ujian tanpa sesi sengaja TIDAK ditampilkan: rekap kosong tidak
     * memberi informasi apa pun, dan daftar ujian lengkap sudah ada di
     * `/exams`.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        $exams = Exam::query()
            ->with('subject:id,name')
            ->when($user->isGuru(), fn ($query) => $query->where('created_by', $user->id))
            ->has('sessions')
            ->withCount('sessions')
            ->orderByDesc('start_time')
            ->get();

        return view('reports.index', [
            'exams' => $exams,
            'averages' => $this->reports->averagePercentages(
                $exams->map(fn (Exam $exam): int => (int) $exam->getKey())->all(),
            ),
        ]);
    }

    /**
     * Laporan Pelanggaran (PRD § 2G, Fase 3 -- item 8.2).
     *
     * Tiga bagian PRD dijawab di sini: kartu ringkasan + rincian per jenis
     * ("visualisasi"), daftar sesi yang bermasalah ("daftar indisipliner"),
     * dan riwayat kejadian per waktu ("log historis").
     *
     * Otorisasi mislead level "boleh/tidak" ada di middleware
     * `role:admin,guru` yang melingkupi grup rute laporan; pembatasan
     * covariate per guru ditangani service lewat `$viewer`.
     */
    public function violations(ViolationReportRequest $request): View
    {
        $viewer = $request->user();
        $examId = $request->examId();
        $search = $request->search();

        $sessions = $this->violations->sessions($viewer, $examId, $search);
        $breakdown = $this->violations->breakdown($viewer, $examId, $search);

        return view('reports.violations', [
            'rows' => $this->violations->rows($sessions),
            'stats' => $this->violations->statistics($sessions, $breakdown),
            'breakdown' => $breakdown,
            // `type` sengaja TIDAK ikut menyaring kartu dan daftar
            // indisipliner -- hanya log historis. Alasannya di
            // `ViolationReportService::breakdown()`.
            'log' => $this->violations->log($viewer, $examId, $search, $request->type()),
            'exams' => $this->violations->filterableExams($viewer),
            'dropped' => $request->droppedFilters(),
            'examId' => $examId,
            'type' => $request->type(),
            'search' => $search,
        ]);
    }

    /**
     * Rekap nilai satu ujian: kartu ringkasan + tabel per siswa.
     */
    public function show(Request $request, Exam $exam): View
    {
        $this->authorize('view', $exam);

        $sessions = $this->reports->summaryFor($exam);

        return view('reports.show', [
            'exam' => $exam,
            'rows' => $this->reports->rows($sessions),
            'stats' => $this->reports->statistics($sessions),
        ]);
    }

    /**
     * Detail jawaban satu siswa pada satu sesi (PRD § 2F — "Detail Jawaban
     * Siswa").
     *
     * Diotorisasi lewat ujian pada sesi, bukan lewat sesinya sendiri, supaya
     * tidak ada jalur bypass ketika ID sesi ditebak.
     */
    public function showSession(Request $request, ExamSession $session): View
    {
        $session->load(['exam', 'user']);

        /*
         * Peta `{question_id => points}` diambil sekali di sini, lalu
         * diteruskan ke Blade. Diambil lewat pivot langsung (bukan
         * `exam.questions`) supaya yang ter-query hanya satu kolom per soal —
         * `exam.questions` akan memuat seluruh model Question beserta
         * relasinya, padahal halaman ini hanya butuh angka bobotnya.
         */
        $petaPoin = $this->grading->pointsMap($session);

        $this->authorize('view', $session->exam);

        // Urutan `position` dipakai, bukan `id`: posisi soal sudah diacak per
        // siswa (random_questions), jadi urutan aktual yang dilihat siswa
        // adalah posisinya. `withTrashed()` supaya soal yang di-soft-delete
        // dari Bank Soal setelah ujian tetap bisa ditampilkan.
        $session->load([
            // Callback pada relasi NESTED menerima objek relasinya (bukan
            // Builder), jadi tipe parameter-nya `BelongsTo`.
            'answers.question' => fn (BelongsTo $question) => $question->withTrashed(),
        ]);

        /*
         * `ResultStatus::fromSession()` membaca agregat `answers_ungraded`.
         * Tanpa withCount di sini, atributnya null dan status sesi selalu
         * jatuh ke Lulus/Remidial/Tanpa KKM — padahal sesi dengan soal
         * uraian yang belum dinilai seharusnya tampil "Perlu Dinilai Manual".
         *
         * Ketiga agregat `violations_*` ditambahkan di sini supaya blok
         * "Pelanggaran" di drilldown memakai angka yang PERSIS sama dengan
         * kartu ringkasan di `/reports/violations`. Semuanya dihitung dari
         * tabel `violations`, bukan dari kolom `violation_count` -- lihat
         * alasan panjangnya di `ViolationReportService`.
         */
        $session->loadCount([
            'answers as answers_total',
            'answers as answers_ungraded' => fn (Builder $query): Builder => $query->whereNull('is_correct'),
            'violations as violations_logged',
            'violations as violations_counted' => fn (Builder $query): Builder => $query->where(function (Builder $q): void {
                $q->where('counted', true)
                    ->orWhere(fn (Builder $q2) => $q2->whereNull('counted')->whereIn('violation_type', ViolationType::countedValues()));
            }),
        ]);

        $session->loadCount([
            'releaseTokens as unused_release_tokens_count' => fn ($q) => $q->whereNull('used_at')->whereNull('revoked_at')->where('expires_at', '>', now()),
        ]);

        return view('reports.session', [
            'session' => $session,
            'exam' => $session->exam,
            'answers' => $session->answers->sortBy('position')->values(),
            // Log historis (PRD § 2G). Dimuat di sini, bukan di Blade, supaya
            // satu sesi dengan ratusan catatan tidak memicu query per baris
            // di dalam `@foreach`. Urutannya ditanggun Blade lewat `sortBy`.
            'violations' => $session->violations()->orderByDesc('occurred_at')->orderByDesc('id')->get(),
            'petaPoin' => $petaPoin,
        ]);
    }

    /**
     * Keluarkan token pelepasan untuk sesi yang terkunci.
     */
    public function issueReleaseToken(IssueReleaseTokenRequest $request, ExamSession $session): RedirectResponse
    {
        $this->authorize('view', $session->exam);
        abort_unless(Gate::allows('manageLock', $session), 403);

        if (! $session->status->isLocked()) {
            return back()->with('error', 'Sesi ini tidak terkunci.');
        }

        try {
            $result = $this->sessions->issueReleaseToken($session, $request->user(), $request->validated('reason'));
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()
            ->with('release_token', $result['token'])
            ->with('release_token_expires_at', $result['expires_at'])
            ->with('status', 'Token pelepasan berhasil dibuat.');
    }

    /**
     * Tolak membuka kunci dan nilai ulang sesi.
     */
    public function rejectLock(RejectLockRequest $request, ExamSession $session): RedirectResponse
    {
        $this->authorize('view', $session->exam);
        abort_unless(Gate::allows('manageLock', $session), 403);

        if (! $session->status->isLocked()) {
            return back()->with('error', 'Sesi ini tidak terkunci.');
        }

        $this->sessions->rejectLock($session);

        return back()->with('status', 'Sesi dihentikan dan dinilai dari jawaban yang tersimpan.');
    }


    /**
     * Nilai manual satu jawaban uraian (sub-tahap 3C).
     *
     * POST, bukan PATCH: halaman ini adalah Blade tanpa JavaScript, jadi
     * penilaian dikirim sebagai submit form biasa. Yang lebih penting dari
     * pilihan method-nya: penilaian boleh MENIMPA nilai yang sudah pernah
     * diisi, karena guru harus bisa memperbaiki angka yang salah ketik tanpa
     * jalur khusus.
     *
     * Otorisasi lewat ujian pada sesi, persis seperti `showSession()` --
     * memeriksa session-nya saja akan membuka jalan nilai memukul sesi siswa
     * lain milik ujian orang lain.
     *
     * Validasi batas atas angka ada di `GradeEssayRequest`, dan aturan
     * domain di `ManualGradingService`. Keduanya sengaja tidak menggandakan
     * satu sama lain: service adalah penjaga terakhir yang tetap berlaku
     * walau dipanggil dari command atau console, bukan hanya dari HTTP.
     *
     * Redirect-nya ke `$session` secara EKSPLISIT, bukan `back()`. Alasannya
     * teknis: kalau browser mengirim tanpa header `Referer` (bookmark, tombol
     * "Kembali" di sebagian peramban, atau request dari tab lain), `back()`
     * mendarat di `/` dan guru kehilangan halaman tempat penilaiannya
     * dikerjakan. Tujuan yang benar diketahui dari route, jadi tidak perlu
     * menebak dari header yang bisa saja tidak ada.
     */
    public function updateEssay(GradeEssayRequest $request, ExamSession $session, StudentAnswer $answer): RedirectResponse
    {
        $this->authorize('view', $session->exam);

        // Penjaga kedua: jawaban yang diteruskan harus milik sesi yang
        // diotorisasi. `GradeEssayRequest` sudah menolak dengan pesan 422,
        // tapi service tidak boleh pernah dipanggil dengan pasangan yang
        // tidak saling dikenal -- defense in depth, bukan pengulangan.
        abort_unless((int) $answer->session_id === (int) $session->getKey(), 404);

        try {
            $this->grading->gradeEssay($answer, $request->score());
        } catch (DomainException $exception) {
            // Pesannya aman ditampilkan: teksnya ditulis di service, bukan
            // dari input pengguna.
            return redirect()
                ->route('reports.session', $session)
                ->withInput()
                ->withErrors([$request->errorKey() => $exception->getMessage()]);
        }

        return redirect()
            ->route('reports.session', $session)
            ->with('status', 'Penilaian uraian tersimpan.');
    }

    /**
     * Ekspor CSV rekap nilai (`skills/scoring_report.md` § 2).
     */
    public function export(Request $request, Exam $exam): StreamedResponse
    {
        $this->authorize('view', $exam);

        return $this->reports->csvFor($exam);
    }
}
