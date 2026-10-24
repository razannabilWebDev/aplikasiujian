<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Http\Requests\Exam\JoinExamRequest;
use App\Models\Exam;
use App\Models\ExamSession;
use App\Services\ExamSessionService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\View\View;

/**
 * Pintu masuk ruang ujian untuk siswa (PRD § 2E).
 *
 * Alurnya sengaja eksplisit: siswa mengetik kode token yang diberikan
 * pengawas, server mencocokkannya, baru sesi dibuat. Daftar ujian yang
 * tampil HANYA informatif -- tidak ada tombol "Mulai" di tiap baris,
 * karena kalau tombolnya ada maka token tidak lagi jadi syarat akses
 * dan seluruh proteksi PRD § 2E tidak berarti.
 */
class EntryController extends Controller
{
    public function __construct(private readonly ExamSessionService $sessions) {}

    /**
     * Daftar ujian yang sedang terbuka + riwayat sesi siswa sendiri.
     */
    public function index(Request $request): View
    {
        $student = $request->user();

        /*
         * Lazy enforcement sub-tahap 1C: tutup sesi "diam" yang basi
         * (milik siswa mana pun) sebelum daftar ujian dirender. Command
         * terjadwal `exam:enforce-idle` tetap penutup utama; pemanggilan
         * di sini adalah jaring pengaman supaya sesi selalu tertutup
         * walau cron belum dikonfigurasi. Aman karena `submit()` idempoten
         * (tidak menimpa status final) dan request siswa yang hidup selalu
         * menyegarkan `last_heartbeat_at` di middleware `exam.active`.
         */
        $this->sessions->closeIdleSessions();

        /*
         * `withCount` bersyarat, bukan `with('sessions')`. Kalau seluruh
         * sesi di-eager-load, halaman ini membesar seiring bertambahnya
         * jumlah siswa -- padahal yang direndered tetap cuma angka milik
         * siswa yang sedang login.
         */
        $exams = Exam::query()
            ->openForStudent()
            ->forStudent($student)
            ->with('subject:id,name')
            ->withCount([
                'questions',
                'sessions as student_sessions_count' => fn ($query) => $query
                    ->where('user_id', $student->id),
            ])
            ->orderBy('end_time')
            ->get();

        /*
         * `with('exam:...')` memuat `show_score` + `passing_score` di samping
         * `title`. Ketiganya wajib: `show_score` jadi gerbang
         * `ExamSession::scoreVisibleToStudent()` (PRD § 2F) dan `passing_score`
         * dipakai `ResultStatus::fromSession()` untuk memutuskan Lulus atau
         * Remidial. Select list yang hanya `id,title` tidak error --
         * `show_score` cuma dibaca `null` dan hasilnya "nilai tidak pernah
         * muncul" tanpa jejak apa pun.
         */
        $sessions = ExamSession::query()
            ->with('exam:id,title,show_score,passing_score')
            ->withCount([
                'answers',
                'answers as answered_answers_count' => fn ($query) => $query
                    ->whereNotNull('answer'),
                // Dipakai `ResultStatus::fromSession()` untuk membedakan
                // "Perlu Dinilai Manual" dari "Lulus"/"Remidial". Tanpa ini
                // agregatnya 0 dan sesi beruraian yang belum dinilai akan
                // terbaca sudah tuntas.
                'answers as answers_ungraded' => fn ($query) => $query
                    ->whereNull('is_correct'),
            ])
            ->where('user_id', $student->id)
            ->latest('id')
            ->get();

        return view('exam.index', [
            'exams' => $exams,
            'sessions' => $sessions,
        ]);
    }

    /**
     * Verifikasi token lalu mulai (atau lanjutkan) sesi ujian.
     *
     * `start()` bersifat idempoten: siswa yang menekan dua kali, atau
     * me-refresh di tengah, tetap memakai `deadline` yang dikunci pada
     * sesi pertama.
     */
    public function start(JoinExamRequest $request): RedirectResponse
    {
        $exam = Exam::query()
            ->where('token', $request->string('token')->toString())
            ->first();

        /*
         * Satu jalur penolakan untuk "token tidak ada" maupun "ujian sudah
         * ditutup". Kalau keduanya dibedakan, token yang bisa dipindai
         * akan terlihat dari perbedaan balasannya.
         */
        if ($exam === null || ! Gate::allows('join', $exam)) {
            return back()
                ->withInput()
                ->withErrors([
                    'token' => 'Kode token tidak ditemukan atau ujian sudah tidak berlaku.',
                ]);
        }

        $session = $this->sessions->start($request->user(), $exam);

        $session->refresh();

        if ($session->status->isLocked()) {
            $this->sessions->finalizeIfExpiredLocked($session);
            $session->refresh();

            if ($session->status->isFinished()) {
                return redirect()->route('student.exams')->with('error', 'Waktu ujian Anda sudah habis saat sesi terkunci.');
            }

            return redirect()->route('exam.locked', $session);
        }

        if ($session->status->isFinished()) {
            return redirect()->route('student.exams')->with('error', 'Ujian ini sudah selesai.');
        }

        return to_route('exam.room', $session);
    }
}

