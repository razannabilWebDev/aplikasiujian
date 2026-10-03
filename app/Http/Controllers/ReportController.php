<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Report\GradeEssayRequest;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\StudentAnswer;
use App\Services\ManualGradingService;
use App\Services\ReportService;
use DomainException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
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
         */
        $session->loadCount([
            'answers as answers_total',
            'answers as answers_ungraded' => fn (Builder $query): Builder => $query->whereNull('is_correct'),
        ]);

        return view('reports.session', [
            'session' => $session,
            'exam' => $session->exam,
            'answers' => $session->answers->sortBy('position')->values(),
            'petaPoin' => $petaPoin,
        ]);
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
