<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ResultStatus;
use App\Enums\SessionStatus;
use App\Enums\UserRole;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Subject;
use App\Models\User;
use App\Models\Violation;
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
            return view('dashboard.admin', [
                'userCount' => User::query()->count(),
                'subjectCount' => Subject::query()->count(),
                'ongoingExamCount' => Exam::query()
                    ->where('start_time', '<=', now())
                    ->where('end_time', '>=', now())
                    ->count(),
                'violationCount' => Violation::query()->count(),
            ]);
        }

        /*
         * Dua daftar ujian di bawah mengikuti cakupan akses guru:
         * hanya ujian yang DIA buat sendiri (`created_by`), sama persis
         * dengan `ExamController::index()`. Menampilkan ujian milik guru
         * lain di dasbor berarti membocorkan jadwal yang belum tentu
         * boleh ia lihat -- kartu "Cakupan akses" di atas halaman ini
         * berjanji sebaliknya.
         *
         * Batas 5 entri adalah keputusan tampilan, bukan paginasi:
         * "terakhir dilaksanakan" diambil dari `end_time` terbesar yang
         * masih lewat, "mendatang" dari `start_time` terkecil yang masih
         * di depan. Keduanya memakai jadwal (bukan kolom `status` yang
         * bisa basi) -- rujukannya `ExamStatus::fromSchedule()`.
         *
         * `subject` dan `classTags` di-eager-load karena keduanya dirender
         * per baris; tanpa `with()`, 5 baris kartu = 10 query ekstra
         * (N+1) hanya untuk menampilkan nama mapel dan badge kelas.
         */
        $recentExams = $user->exams()
            ->with(['subject:id,name', 'classTags'])
            ->where('end_time', '<', now())
            ->orderByDesc('end_time')
            ->limit(5)
            ->get();

        $upcomingExams = $user->exams()
            ->with(['subject:id,name', 'classTags'])
            ->where('start_time', '>', now())
            ->orderBy('start_time')
            ->limit(5)
            ->get();

        return view('dashboard.guru', [
            'questionCount' => $user->questions()->count(),
            'examCount' => $user->exams()->count(),
            'recentExams' => $recentExams,
            'upcomingExams' => $upcomingExams,
        ]);
    }

    /**
     * Dasbor Siswa.
     *
     * Rata-rata nilai di sini mengikuti `exams.show_score` (PRD § 2F,
     * "Visibilitas Nilai") dengan aturan SEMUA-ATAU-TIDAK-SATU: kalau satu
     * saja sesi yang sudah selesai disembunyikan angkanya, rata-rata ikut
     * disembunyikan. Alasannya, rata-rata dengan basis parsial ("dari 2 dari 3
     * ujian") tetap membingungkan dan bisa dipakai menebak angka yang
     * sengaja ditahan.
     *
     * Rata-rata dihitung dari PERSENTASE, bukan `score` mentah: ujian punya
     * `max_score` berbeda-beda, jadi `40/90` dan `8/10` dirata-rata mentah
     * menghasilkan "24" yang tidak merepresentasikan apa pun. Rekap guru
     * sudah memakai persentase, jadi dasbor memakai metrik yang sama.
     *
     * `violation_count` SENGAJA tidak diambil di query ini. Keputusan "siswa
     * tidak diberi tahu tentang pelanggaran" tidak hanya berlaku di ruang
     * ujian, tapi di seluruh halaman siswa -- termasuk dasbor ini. Kalau
     * kolomnya masih di-select, hanya perlu satu
     * `$sessions->sum('violation_count')` lagi untuk membocorkannya ke
     * layar. Angkanya tetap ada di tabel `violations` dan hanya dibaca
     * laporan pengawas di Fase 3.
     */
    public function student(Request $request): View
    {
        $student = $request->user();

        /*
         * `forStudent()` WAJIB ikut di sini, bukan hanya di daftar ujian.
         * Kartu "Ujian Tersedia" memakai angka yang sama dengan yang dilihat
         * siswa di `Exam\EntryController`. Kalau hanya daftar yang difilter,
         * dasbor menampilkan angka yang lebih besar dari jumlah ujian yang
         * benar-benar bisa dibuka — dan siswa yang teliti tidak pernah
         * menemukan di mana angka itu salah.
         */
        $openExams = Exam::query()
            ->openForStudent()
            ->forStudent($student)
            ->count();

        /*
         * Select list ini SENGAJA dibatasi -- `violation_count` tidak boleh ikut
         * terbawa (lihat catatan Method di atas) -- tapi karena itu `id` dan
         * `exam_id` WAJIB ada di dalamnya.
         *
         * `exam_id` adalah kunci asing yang dipakai Laravel untuk mencocokkan
         * relasi `belongsTo` saat eager loading. Kalau kolom ini tidak di-select,
         * `with('exam:...')` tetap "berhasil" -- `relationLoaded()`
         * bernilai true -- tapi relasinya berisi null, karena tidak ada yang
         * bisa dicocokkan. Akibatnya `show_score` selalu terbaca null dan
         * `scoreVisibleToStudent()` selalu false: kartu rata-rata menampilkan
         * "Nilai belum dipublikasikan guru" untuk SETIAP siswa, tanpa error
         * dan tanpa jejak apa pun. Gejalanya terlihat seperti fitur yang
         * bekerja, bukan seperti bug.
         *
         * `max_score` dipakai `ResultStatus::percentage()`, dan `show_score`
         * pada relasi `exam` dipakai `ExamSession::scoreVisibleToStudent()`.
         */
        $sessions = ExamSession::query()
            ->with('exam:id,show_score')
            ->where('user_id', $student->id)
            ->get(['id', 'exam_id', 'status', 'score', 'max_score']);

        $finished = $sessions
            ->filter(fn (ExamSession $session) => $session->status->isFinished());

        $scored = $finished->filter(fn (ExamSession $session) => $session->isGraded());

        /*
         * Dua kondisi yang sengaja dibedakan agar view bisa memberi penjelasan
         * yang tepat, bukan dua kali "—" tanpa konteks:
         *   - `$averageHidden` = ada nilai yang EMASIH disembunyikan guru
         *   - `$averageScore === null` tanpa itu = memang belum ada nilai
         */
        $averageHidden = $scored->contains(
            fn (ExamSession $session) => ! $session->scoreVisibleToStudent(),
        );

        $visible = $scored->filter(fn (ExamSession $session) => $session->scoreVisibleToStudent());

        $percentages = $visible
            ->map(fn (ExamSession $session) => ResultStatus::percentage($session))
            ->filter(fn (?float $persentase) => $persentase !== null)
            ->values();

        $average = $averageHidden || $percentages->isEmpty()
            ? null
            : round($percentages->avg(), 1);

        $ongoing = $sessions->filter(
            fn (ExamSession $session) => $session->status === SessionStatus::Ongoing,
        )->count();

        return view('dashboard.siswa', [
            'openExamCount' => $openExams,
            'ongoingCount' => $ongoing,
            'finishedCount' => $finished->count(),
            'averageScore' => $average,
            'averageHidden' => $averageHidden,
        ]);
    }
}
