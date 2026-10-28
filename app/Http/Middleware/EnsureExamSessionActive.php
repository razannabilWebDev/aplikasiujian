<?php

declare(strict_types=1);

namespace App\Http\Middleware;

use App\Enums\SessionStatus;
use App\Models\ExamSession;
use App\Services\ExamSessionService;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Gerbang wajib untuk semua endpoint ruang ujian.
 *
 * Dipakai sebagai `->middleware('exam.active')` pada route yang punya
 * parameter `{session}`. Urutan pemeriksaan penting dan disengaja:
 *
 *   1. Kepemilikan  -- siswa A tidak boleh menyentuh sesi siswa B sama sekali.
 *   2. Status      -- sesi yang sudah final menolak jawaban baru.
 *   3. Deadline    -- sumber kebenaran waktu ada di server (PRD § 4).
 *
 * Setelah lolos, heartbeat dicoret supaya "client masih hidup" terbukti
 * dari adanya request, bukan dari klaim yang dikirim browser.
 *
 * Balasan penolakan punya DUA bentuk, dipilih dari path request:
 *
 *   - `api/*` -> JSON, karena yang meminta adalah `fetch()` di browser.
 *   - HTML    -> redirect ke daftar ujian disertai flash message.
 *
 * Middleware yang sama dipakai untuk endpoint JSON maupun untuk halaman
 * ruang ujian, supaya tidak ada request HTTP yang bisa melewatinya hanya
 * karena bentuk responsnya berbeda.
 */
class EnsureExamSessionActive
{
    public function __construct(private readonly ExamSessionService $sessions) {}

    public function handle(Request $request, Closure $next): Response
    {
        $session = $request->route('session');

        if (! $session instanceof ExamSession) {
            return $this->deny($request, 404, 'Sesi ujian tidak ditemukan.');
        }

        // 1. Kepemilikan. Dicek sebelum status agar siswa lain tidak bisa
        //   lebih dulu memperlalukan status sesi yang bukan miliknya.
        if ($session->user_id !== $request->user()?->id) {
            return $this->deny($request, 403, 'Sesi ujian ini bukan milik Anda.');
        }

        // 2. Sesi terkunci menunggu token guru.
        if ($session->status->isLocked()) {
            $this->sessions->finalizeIfExpiredLocked($session);

            if ($session->fresh()?->status->isFinished()) {
                return $this->deny($request, 409, 'Waktu ujian Anda sudah habis saat sesi terkunci.');
            }

            if ($request->is('api/*') || $request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Sesi dihentikan karena pelanggaran aturan layar penuh. Hubungi pengawas untuk meminta token.',
                    'locked' => true,
                    'redirect' => route('exam.locked', $session),
                ], 423);
            }

            return redirect()->route('exam.locked', $session)->with('error', 'Sesi dihentikan karena pelanggaran aturan layar penuh.');
        }

        // 3. Sesi sudah final (submitted / auto_submitted / expired / terminated).
        if ($session->status->isFinished()) {
            return $this->deny($request, 409, 'Ujian ini sudah selesai.');
        }

        // 4. Deadline. Kalau sudah lewat, sesi ditutup paksa di sini --
        //    bukan menunggu siswa menekan tombol apa pun.
        if ($session->isExpired()) {
            $this->sessions->submit($session, SessionStatus::AutoSubmitted);

            return $this->deny($request, 403, 'Waktu ujian Anda sudah habis.');
        }

        $session->markHeartbeat();

        return $next($request);
    }

    /**
     * Tolak request dengan bentuk yang sesuai jenis pemanggilnya.
     *
     * Halaman HTML tidak boleh diberi 403 mentah: siswa yang telat menekan
     * tombol "Mulai", atau sekadar me-refresh setelah waktu habis, akan
     * melihat halaman error Laravel tanpa ada tujuan lain. Redirect ke
     * daftar ujian + flash message jauh lebih bisa ditindaklanjuti, dan
     * flash message di sana dirender sebagai toast oleh `app.js`.
     */
    private function deny(Request $request, int $status, string $message): Response
    {
        if ($request->is('api/*') || $request->expectsJson()) {
            abort($status, $message);
        }

        return to_route('student.exams')->with('error', $message);
    }
}
