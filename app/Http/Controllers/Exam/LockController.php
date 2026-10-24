<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exam\UnlockExamRequest;
use App\Models\ExamSession;
use App\Services\ExamSessionService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class LockController extends Controller
{
    public function __construct(private readonly ExamSessionService $sessions) {}

    public function show(Request $request, ExamSession $session): View|RedirectResponse
    {
        if ($session->user_id !== $request->user()?->id) {
            abort(403);
        }

        $this->sessions->finalizeIfExpiredLocked($session);
        $session->refresh();

        if ($session->isExpired() && ! $session->status->isFinished()) {
            $this->sessions->submit($session, \App\Enums\SessionStatus::AutoSubmitted);
            $session->refresh();
        }

        if ($session->status->isFinished()) {
            return redirect()->route('student.exams')->with('error', 'Sesi ujian sudah selesai.');
        }

        if (! $session->status->isLocked()) {
            return redirect()->route('exam.room', $session);
        }

        $session->loadMissing('exam:id,title');

        return view('exam.locked', [
            'session' => $session,
            'exam' => $session->exam,
            'remainingSeconds' => $session->remainingSeconds(),
        ]);
    }

    public function unlock(UnlockExamRequest $request, ExamSession $session): RedirectResponse
    {
        if ($session->user_id !== $request->user()?->id) {
            abort(403);
        }

        if ($session->isExpired() && ! $session->status->isFinished()) {
            $this->sessions->submit($session, \App\Enums\SessionStatus::AutoSubmitted);
            $session->refresh();
        }

        if ($session->status->isFinished()) {
            return redirect()->route('student.exams')->with('error', 'Waktu ujian sudah habis saat sesi terkunci.');
        }

        if (! $session->status->isLocked()) {
            return redirect()->route('exam.room', $session);
        }

        $result = $this->sessions->consumeReleaseToken($session, $request->validated('token'));

        if ($result === 'ok') {
            return redirect()->route('exam.room', $session)->with('status', 'Sesi dilanjutkan. Jawaban Anda tetap tersimpan.');
        }

        if ($result === 'expired') {
            return back()->withErrors(['token' => 'Waktu ujian sudah habis saat sesi terkunci.']);
        }

        return back()->withErrors(['token' => 'Token tidak valid atau sudah kedaluwarsa.']);
    }

    public function status(Request $request, ExamSession $session): JsonResponse
    {
        if ($session->user_id !== $request->user()?->id) {
            abort(403);
        }

        $this->sessions->finalizeIfExpiredLocked($session);
        $session->refresh();

        if ($session->isExpired() && ! $session->status->isFinished()) {
            $this->sessions->submit($session, \App\Enums\SessionStatus::AutoSubmitted);
            $session->refresh();
        }

        return response()->json([
            'locked' => $session->status->isLocked(),
            'finished' => $session->status->isFinished(),
            'active' => $session->status->isActive(),
            'released' => $session->status->isActive(),
            'remaining_seconds' => $session->remainingSeconds(),
            'redirect_room' => $session->status->isActive() ? route('exam.room', $session) : null,
            'redirect_exams' => $session->status->isFinished() ? route('student.exams') : null,
        ]);
    }
}
