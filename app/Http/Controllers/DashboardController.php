<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\SessionStatus;
use App\Enums\UserRole;
use App\Models\Exam;
use App\Models\ExamSession;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    /**
     * Dasbor Admin & Guru.
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        if ($user->role === UserRole::Admin) {
            return view('dashboard.admin');
        }

        return view('dashboard.guru', [
            'questionCount' => $user->questions()->count(),
            'examCount' => $user->exams()->count(),
        ]);
    }

    /**
     * Dasbor Siswa.
     *
     * Angka di sini dihitung dari database, bukan placeholder. Rata-rata
     * nilai sengaja bernilai null -- bukan 0 -- selama auto-grading belum
     * ada (Fase 3), supaya "belum dinilai" tidak terbaca sebagai "nilai 0".
     *
     * PENTING: `violation_count` SENGAJA tidak diambil di query ini.
     * Keputusan "siswa tidak diberi tahu tentang pelanggaran" tidak hanya
     * berlaku di ruang ujian, tapi di seluruh halaman siswa -- termasuk
     * dasbor ini. Kalau kolomnya masih di-select, hanya perlu satu
     * `$sessions->sum('violation_count')` lagi untuk membocorkannya ke
     * layar. Angkanya tetap ada di tabel `violations` dan hanya dibaca
     * laporan pengawas di Fase 3.
     */
    public function student(Request $request): View
    {
        $student = $request->user();

        $openExams = Exam::query()
            ->openForStudent()
            ->count();

        $sessions = ExamSession::query()
            ->where('user_id', $student->id)
            ->get(['status', 'score']);

        $finished = $sessions
            ->filter(fn (ExamSession $session) => $session->status->isFinished());

        /*
         * `score` masih null semua karena auto-grading ditahan di Fase 3.
         * Jadi rata-rata dihitung hanya dari sesi yang benar-benar sudah
         * dinilai, dan hasilnya null (bukan 0) kalau belum ada satu pun.
         */
        $scored = $finished->filter(fn (ExamSession $session) => $session->score !== null);

        $average = $scored->isEmpty()
            ? null
            : round($scored->avg(fn (ExamSession $session) => (float) $session->score), 1);

        $ongoing = $sessions->filter(
            fn (ExamSession $session) => $session->status === SessionStatus::Ongoing,
        )->count();

        return view('dashboard.siswa', [
            'openExamCount' => $openExams,
            'ongoingCount' => $ongoing,
            'finishedCount' => $finished->count(),
            'averageScore' => $average,
        ]);
    }
}
