<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exam;

use App\Enums\SessionStatus;
use App\Http\Controllers\Controller;
use App\Http\Requests\Exam\LogViolationRequest;
use App\Http\Requests\Exam\RecordExitRequest;
use App\Http\Requests\Exam\SaveAnswerRequest;
use App\Models\ExamSession;
use App\Models\Violation;
use App\Services\ExamSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Endpoint JSON ruang ujian siswa (PRD Fase 1 § 2A/§ 2B).
 *
 * Semua route di class ini berada di dalam grup middleware `web` dan
 * sudah dilewati `role:siswa` + `exam.active`, jadi:
 *   - session auth aktif,
 *   - CSRF terlindungi (PRD § 4),
 *   - kepemilikan sesi dan sisa waktu sudah divalidasi.
 *
 * Controller ini sengaja tipis: seluruh aturan bisnis ada di
 * ExamSessionService, supaya aturan yang sama berlaku untuk auto-save,
 * log pelanggaran, dan submit.
 */
class SessionController extends Controller
{
    public function __construct(private readonly ExamSessionService $sessions) {}

    /**
     * Heartbeat: bukti client masih hidup sekaligus titik resinkronisasi
     * timer dengan server (PRD § 4 -- frontend countdown tidak boleh
     * dipercayai begitu saja karena bisa dimanipulasi lewat Inspect
     * Element).
     *
     * Catatan `last_heartbeat_at` sudah diperbarui oleh middleware
     * `exam.active`, jadi method ini tidak perlu menulis ulang.
     */
    public function heartbeat(ExamSession $session): JsonResponse
    {
        return $this->state($session, 'Sesi aktif.');
    }

    /**
     * Auto-save satu jawaban.
     */
    public function answer(SaveAnswerRequest $request, ExamSession $session): JsonResponse
    {
        $answer = $this->sessions->saveAnswer(
            $session,
            $request->questionId(),
            $request->answerLabel(),
            $request->isDoubtful(),
        );

        return $this->state($session, 'Saved', [
            'question_id' => $answer->question_id,
            'answer' => $answer->answer,
            'is_doubtful' => $answer->is_doubtful,
        ]);
    }

    /**
     * Catat satu pelanggaran dari client.
     *
     * Endpoint ini TIDAK LAGI bisa menutup sesi, apa pun nilainya. Dulu,
     * mencapai jatah `max_violations` akan memicu auto-submit; sekarang
     * `logViolation()` hanya menaikkan counter, dan peran `max_violations`
     * menjadi ambang tandai di laporan pengawas (Fase 3). Lihat
     * ExamSessionService::logViolation() untuk alasannya.
     */
    public function violation(LogViolationRequest $request, ExamSession $session): JsonResponse
    {
        $this->sessions->logViolation(
            $session,
            $request->violationType(),
            $request->description(),
        );

        $session->refresh();

        return $this->state($session, 'Pelanggaran tercatat.');
    }

    /**
     * Kumpulkan ujian atas pilihan siswa.
     *
     * Sesi yang baru menjadi final langsung dinilai oleh
     * `ExamSessionService::submit()` → `grade()` (auto-grading Fase 3,
     * PRD § 2F). Nilai TIDAK dikirim dalam payload `state` di sini:
     * visibilitas nilai ke siswa diatur oleh kolom `show_score` pada
     * sub-tahap hasil/rekap berikutnya.
     */
    public function submit(ExamSession $session): JsonResponse
    {
        $this->sessions->submit($session, SessionStatus::Submitted);

        $session->refresh();

        return $this->state($session, 'Ujian dikumpulkan.');
    }

    /**
     * Catat peristiwa keluar layar penuh atau halaman tidak terlihat.
     */
    public function exit(RecordExitRequest $request, ExamSession $session): JsonResponse
    {
        $validated = $request->validated();

        $result = $this->sessions->recordExit(
            $session,
            $validated['strategy'],
            $validated['reason'] ?? '',
            $validated['duration_ms'] ?? null,
            $validated['device_type'] ?? null
        );

        $session->refresh();

        return response()->json(array_merge([
            'success' => true,
            'message' => match ($result['action'] ?? 'none') {
                'warning' => 'Perhatian: keluar dari layar penuh. Jika terulang, sesi akan dihentikan.',
                'locked' => 'Sesi dihentikan karena pelanggaran aturan layar penuh.',
                default => 'Peristiwa tercatat.',
            },
            'state' => [
                'status' => $session->status->value,
                'is_finished' => $session->status->isFinished(),
                'is_locked' => $session->status->isLocked(),
                'remaining_seconds' => $session->remainingSeconds(),
                'violation_count' => $session->violation_count,
            ],
        ], $result));
    }

    /**
     * Perbarui durasi peristiwa keluar untuk audit.
     */
    public function exitDuration(Request $request, ExamSession $session, Violation $violation): JsonResponse
    {
        abort_unless((int) $session->user_id === (int) $request->user()?->id, 403);

        if ((int) $violation->session_id !== (int) $session->id) {
            abort(404);
        }

        $validated = $request->validate([
            'duration_ms' => ['required', 'integer', 'min:0', 'max:86400000'],
        ]);

        $this->sessions->updateExitDuration($session, $violation, (int) $validated['duration_ms']);

        return response()->json(['success' => true]);
    }

    /**
     * Bentuk respons seragam untuk semua endpoint di atas.
     *
     * Field state selalu ikut dikirim karena timer dan indikator navigasi
     * di frontend perlu yang terbaru -- semuanya berasal dari server,
     * bukan dari perhitungan browser.
     *
     * `remaining_violations` sengaja tetap ada di payload meski tidak
     * pernah ditampilkan ke siswa (keputusan produk: siswa tidak diberi
     * tahu jatahnya). Field ini berguna untuk assert di test, dan
     * menghapusnya hanya demi menyembunyikan satu angka di satu tempat
     * tidak menambah keamanan apa pun.
     *
     * @param  array<string, mixed>  $extra
     */
    private function state(ExamSession $session, string $message, array $extra = []): JsonResponse
    {
        return response()->json(array_merge([
            'success' => true,
            'message' => $message,
            'timestamp' => now()->toIso8601String(),
            'state' => [
                'status' => $session->status->value,
                'is_finished' => $session->status->isFinished(),
                'is_locked' => $session->status->isLocked(),
                'remaining_seconds' => $session->remainingSeconds(),
                'violation_count' => $session->violation_count,
                'remaining_violations' => $session->remainingViolationAllowance(),
                'client_alive' => $session->isClientAlive(),
            ],
        ], $extra));
    }
}
