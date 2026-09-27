<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Enums\ExamStatus;
use App\Enums\QuestionType;
use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Data contoh untuk ruang ujian, supaya Fase 1 bisa diuji tanpa harus
 * membuat soal dan ujian lewat UI terlebih dulu.
 *
 * Idempoten: pakai `updateOrCreate` berdasarkan kode/kunci stabil, jadi
 * `db:seed` boleh dijalankan berkali-kali tanpa menggandakan data.
 */
class ExamSeeder extends Seeder
{
    public function run(): void
    {
        $guru = User::query()->where('username', 'guru')->firstOrFail();

        $matematika = Subject::query()->where('code', 'MTK')->firstOrFail();
        $fisika = Subject::query()->where('code', 'FIS')->firstOrFail();

        $questionIds = $this->seedQuestions($guru, $matematika, $fisika);

        $this->seedExam($guru, $matematika, $questionIds);
    }

    /**
     * @return array<int, int> id soal, urut
     */
    private function seedQuestions(User $guru, Subject $matematika, Subject $fisika): array
    {
        /*
         * `options_json` memakai label sebagai key dan teks sebagai value.
         * `correct_answer` menyimpan label ASLI -- bukan label yang tampil
         * setelah pengacakan, karena ExamSessionService yang menerapkan
         * `option_map` saat sesi dibuat.
         *
         * Soal uraian sengaja ada di paket yang sama, bukan di ujian terpisah.
         * Dua alasan:
         *  1. Jalur `<textarea>` di ruang ujian adalah salah satu bagian paling
         *     rawan (auto-save debounce, flush saat blur, konflik dengan blokir
         *     `paste` di 1B3), dan tidak ada cara mengujinya tanpa soal uraian
         *     di data demo.
         *  2. Bertempa dengan pilihan ganda memaksa `random_questions` dan
         *     `random_options` benar-benar diujibersama: `option_map` hanya
         *     berlaku untuk soal yang punya opsi, dan uraian harus tetap bisa
         *     menangani `option_map` kosong tanpa error.
         *
         * `type` memakai nilai enum, bukan string bebas, supaya seeder ikut
         * gagal cepat kalau nama casing di enum berubah.
         */
        $blueprint = [
            [
                'subject' => $matematika,
                'text' => 'Hasil dari 15 + 6 x 2 - 4 x 3 adalah ...',
                'options' => ['A' => '24', 'B' => '33', 'C' => '42', 'D' => '45'],
                'correct' => 'A',
                'category' => 'Bilangan Bulat',
            ],
            [
                'subject' => $matematika,
                'text' => 'Nilai x yang memenuhi persamaan 3x + 7 = 22 adalah ...',
                'options' => ['A' => '3', 'B' => '5', 'C' => '7', 'D' => '15'],
                'correct' => 'B',
                'category' => 'Persamaan Linear',
            ],
            [
                'subject' => $matematika,
                'text' => 'Keliling lingkaran dengan jari-jari 14 cm adalah ... (pi = 22/7)',
                'options' => ['A' => '44 cm', 'B' => '66 cm', 'C' => '88 cm', 'D' => '154 cm'],
                'correct' => 'C',
                'category' => 'Geometri',
            ],
            [
                'subject' => $fisika,
                'text' => 'Benda bermassa 2 kg percepatan 3 m/s2. Gaya yang bekerja adalah ...',
                'options' => ['A' => '3 N', 'B' => '5 N', 'C' => '6 N', 'D' => '9 N'],
                'correct' => 'C',
                'category' => 'Mekanika',
            ],
            [
                'subject' => $fisika,
                'text' => 'Besaran yang memiliki satuan joule adalah ...',
                'options' => ['A' => 'Gaya', 'B' => 'Daya', 'C' => 'Energi', 'D' => 'Tekanan'],
                'correct' => 'C',
                'category' => 'Besaran dan Satuan',
            ],
            [
                'subject' => $fisika,
                'text' => 'Benda jatuh bebas dari ketinggian 45 m. Jika g = 10 m/s2, waktu jatuhnya adalah ...',
                'options' => ['A' => '1 s', 'B' => '3 s', 'C' => '5 s', 'D' => '9 s'],
                'correct' => 'B',
                'category' => 'GLB',
            ],

            // --- Soal uraian (3 butir) -----------------------------------
            // Tanpa `options` dan tanpa `correct`. Kunci jawaban untuk soal
            // uraian tidak bisa ditulis sebagai satu label, jadi penilaiannya
            // tidak mungkin otomatis -- itu pekerjaan auto-grading Fase 3,
            // dan sengaja TIDAK dikejar di sini.
            [
                'subject' => $matematika,
                'type' => QuestionType::Essay,
                'text' => 'Jelaskan urutan pengerjaan hitungan 15 + 6 x 2 - 4 x 3, '
                    .'termasuk mengapa perkalian harus dilakukan lebih dulu.',
                'category' => 'Bilangan Bulat',
            ],
            [
                'subject' => $matematika,
                'type' => QuestionType::Essay,
                'text' => 'Sebuah lingkaran jari-jarinya 14 cm. Jelaskan langkah '
                    .'menentukan keliling dan luasnya (pi = 22/7).',
                'category' => 'Geometri',
            ],
            [
                'subject' => $fisika,
                'type' => QuestionType::Essay,
                'text' => 'Benda bermassa 2 kg ditarik dengan gaya 6 N. Jelaskan '
                    .'besaran percepatan benda itu menurut hukum II Newton, '
                    .'beserta satu alasan bila gaya tersebut justru memperlambat '
                    .'gerak benda.',
                'category' => 'Mekanika',
            ],
        ];

        $ids = [];

        foreach ($blueprint as $item) {
            // DefaultBlueprint: pilihan ganda. Item uraian menimpanya dengan
            // `type` eksplisit dan tanpa kunci `options`/`correct`.
            $type = $item['type'] ?? QuestionType::MultipleChoice;

            $question = Question::query()->updateOrCreate(
                ['text' => $item['text']],
                [
                    'subject_id' => $item['subject']->id,
                    'created_by' => $guru->id,
                    'type' => $type,
                    // Soal uraian Wajib menyimpan null di kedua kolom ini. Kalau
                    // `options_json` terisi, `option_map` ikut ter-*expand* dan
                    // auto-save akan memperlakukan jawaban bebas sebagai label
                    // pilihan -- gejalanya 422 yang sangat membingungkan.
                    'options_json' => $item['options'] ?? null,
                    'correct_answer' => $item['correct'] ?? null,
                    'category' => $item['category'],
                    'default_points' => 10,
                ],
            );

            $ids[] = $question->id;
        }

        return $ids;
    }

    /**
     * @param  array<int, int>  $questionIds
     */
    private function seedExam(User $guru, Subject $subject, array $questionIds): void
    {
        $exam = Exam::query()->updateOrCreate(
            ['title' => 'Ujian Contoh Matematika'],
            [
                'subject_id' => $subject->id,
                'created_by' => $guru->id,
                'description' => 'Ujian demo untuk mencoba ruang ujian dan fitur anti-cheat.',
                'duration_minutes' => 30,
                // Jendela dibuka sekarang supaya `isOpenForStudent()` langsung true.
                'start_time' => now()->subMinutes(5),
                'end_time' => now()->addDays(1),
                'token' => 'DEMO01',
                'max_violations' => 3,
                // Schema tidak punya kolom jumlah soal, jadi acakan hanya
                // mengacak URUTAN, bukan mengambil sebagian soal.
                'random_questions' => true,
                'random_options' => true,
                'show_score' => true,
                'status' => ExamStatus::Ongoing,
            ],
        );

        foreach ($questionIds as $position => $questionId) {
            ExamQuestion::query()->updateOrCreate(
                ['exam_id' => $exam->id, 'question_id' => $questionId],
                ['position' => $position + 1, 'points' => 10],
            );
        }
    }
}
