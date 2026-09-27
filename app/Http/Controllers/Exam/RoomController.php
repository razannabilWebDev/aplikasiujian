<?php

declare(strict_types=1);

namespace App\Http\Controllers\Exam;

use App\Http\Controllers\Controller;
use App\Models\ExamSession;
use Illuminate\View\View;

/**
 * Halaman ruang ujian (PRD § 2A).
 *
 * Route-nya dijaga middleware `exam.active`, jadi sebelum controller ini
 * jalan sudah dipastikan: sesi milik siswa ini, sesi belum final, dan
 * waktu belum habis. Controller tidak perlu mengulang aturan itu.
 *
 * Yang TIDAK boleh keluar dari sini: `questions.correct_answer`. Kunci
 * jawaban hanya dibaca auto-grading di sisi server (Fase 3).
 */
class RoomController extends Controller
{
    public function show(ExamSession $session): View
    {
        $session->load([
            'exam.subject:id,name',
            // `answers.question` di-eager-load: satu soal dibaca per baris
            // jawaban, tanpa ini halaman ini kena N+1 query.
            'answers.question:id,type,text,image_path,options_json,category,subject_id',
        ]);

        $answers = $session->answers
            ->sortBy('position')
            ->values();

        $exam = $session->exam;

        /*
         * Bobot per soal ada di tabel pivot `exam_questions`, bukan di
         * `student_answers`. Satu `pluck` untuk seluruh soal lebih murah
         * daripada relasi pivot per baris jawaban.
         */
        $points = $exam->questionsPivot()->pluck('points', 'question_id');

        $total = $answers->count();
        $answered = $answers->whereNotNull('answer')->count();
        $doubtful = $answers->where('is_doubtful', true)->count();

        return view('exam.room', [
            'session' => $session,
            'exam' => $exam,
            'answers' => $answers,
            'points' => $points,
            'total' => $total,
            'answered' => $answered,
            'doubtful' => $doubtful,
        ]);
    }
}
