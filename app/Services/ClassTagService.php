<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Exam;
use App\Models\Question;
use App\Models\User;
use App\Support\ClassLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Penandaan kelas untuk Bank Soal & Ujian (PRD § 2D "Kategorisasi:
 * pencarian dan pengelompokan berdasarkan Mata Pelajaran, Kelas, atau Bab").
 *
 * Dipisah dari `QuestionBankService` dan `ExamManagementService` karena
 * keduanya dipakai di empat titik yang butuh daftar label yang sama
 * (dua daftar + dua form). Kalau query itu ditulis di tiap controller,
 * "kelas yang tersedia" bisa berbeda antar halaman — dan guru akan melihat
 * checkbox yang berbeda untuk data yang sama.
 *
 * Sumber daftar label adalah `users.class_name` (kelas yang sudah benar
 * dipakai siswa) ditambah label yang sudah pernah dipakai guru di pivot.
 * Tidak ada tabel master: begitu guru mengetik "XI IPA 1" sekali, label itu
 * otomatis muncul sebagai checkbox di form berikutnya.
 */
final class ClassTagService
{
    /**
     * Semua label kelas yang sudah dikenal di sistem, terurut.
     *
     * Kosong berarti belum ada kelas sama sekali — pemanggil wajib
     * menampilkan field teks bebas tanpa daftar centang, bukan daftar
     * kosong yang membuat guru mengira tidak ada kelas yang boleh dipilih.
     *
     * @return array<int, string>
     */
    public function knownLabels(): array
    {
        return ClassLabel::merge(
            $this->labelsFromStudents(),
            $this->labelsFromQuestions(),
            $this->labelsFromExams(),
        );
    }

    /**
     * Label milik satu soal/ujian yang sudah dimuat eager
     * (`with('classTags')`).
     *
     * @return array<int, string>
     */
    public function labelsOf(Model $owner): array
    {
        return ClassLabel::normalizeMany(
            $owner->classTags->pluck('class_name')->all(),
        );
    }

    /**
     * Gabungkan dua sumber input form jadi satu daftar label.
     *
     * Form mengirim kelas dari DUA tempat: checkbox `class_names[]` untuk
     * label yang sudah dikenal, dan `new_classes` berupa teks yang dipisah
     * koma untuk label yang belum pernah dipakai. Keduanya harus ikut
     * tersimpan — kalau hanya checkbox yang diproses, kelas yang baru saja
     * diketik guru akan hilang begitu form disubmit, lalu checkbox-nya
     * tidak pernah menampilkan kembali kelas yang barusan disimpan.
     *
     * @param  array<string, mixed>  $validated
     * @return array<int, string>
     */
    public function rawLabels(array $validated): array
    {
        $checked = $validated['class_names'] ?? [];
        $typed = $validated['new_classes'] ?? '';

        return array_merge(
            is_array($checked) ? $checked : [],
            [is_string($typed) ? $typed : ''],
        );
    }

    /**
     * Tulis penandaan kelas sebuah soal.
     *
     * Nol label = berlaku untuk semua kelas. Baris lama dihapus dulu lalu
     * ditulis ulang (bukan `attach`) supaya kelas yang dibuang guru benar
     *-benar hilang, bukan menumpuk diam-diam.
     *
     * Penulisan dibungkus transaksi karena tanpa itu ada celah nyata: guru
     * menekan "Ubah", baris lama terhapus, lalu proses mati sebelum baris
     * baru masuk — penandaan kelas hilang tanpa jejak. Data pivot kelas
     * bukan nilai ujian, jadi tidak ada risiko angka ujian ikut hilang.
     *
     * @param  array<int, string>|string|null  $raw
     */
    public function syncQuestionClasses(Question $question, mixed $raw): void
    {
        $this->rewrite($question->classTags(), $raw);
    }

    /**
     * Tulis penandaan kelas sebuah ujian. Aturan dan risikonya sama dengan
     * {@see self::syncQuestionClasses()}.
     *
     * @param  array<int, string>|string|null  $raw
     */
    public function syncExamClasses(Exam $exam, mixed $raw): void
    {
        $this->rewrite($exam->classTags(), $raw);
    }

    /**
     * Saring daftar soal berdasarkan kelas.
     *
     * Parameter dinormalisasi dengan aturan yang sama seperti saat menyimpan.
     * Kalau tidak, `?class=x-a` mengembalikan nol hasil tanpa pesan apa pun,
     * dan guru mengira filternya rusak — bukan salahnya huruf besar.
     *
     * Soal TANPA tag ikut ikutan, karena nol tag berarti "berlaku untuk semua
     * kelas" (lihat ClassLabel::EMPTY_HINT). Kalau `whereHas` polos, tabel
     * menampilkan soal kosong itu sebagai "Semua kelas" lalu filter kelas
     * menyembunyikannya — dua pernyataan yang saling meniadakan di layar yang
     * sama.
     *
     * @param  Builder<Question>  $query
     */
    public function filterQuestions(Builder $query, mixed $raw): void
    {
        $label = ClassLabel::normalize($raw);

        if ($label === null) {
            return;
        }

        $query->where(function (Builder $outer) use ($label): void {
            $outer
                ->whereHas(
                    'classTags',
                    static fn ($sub) => $sub->where('question_classes.class_name', $label),
                )
                ->orWhereDoesntHave('classTags');
        });
    }

    /**
     * Saring daftar ujian berdasarkan kelas. Semantik "tanpa tag = untuk semua
     * kelas" sama seperti {@see self::filterQuestions()}.
     *
     * @param  Builder<Exam>  $query
     */
    public function filterExams(Builder $query, mixed $raw): void
    {
        $label = ClassLabel::normalize($raw);

        if ($label === null) {
            return;
        }

        $query->where(function (Builder $outer) use ($label): void {
            $outer
                ->whereHas(
                    'classTags',
                    static fn ($sub) => $sub->where('exam_classes.class_name', $label),
                )
                ->orWhereDoesntHave('classTags');
        });
    }

    /**
     * Satu-satunya tempat yang menulis ulang baris pivot.
     *
     * @param  HasMany<Model, Model>  $relation
     */
    private function rewrite(HasMany $relation, mixed $raw): void
    {
        $labels = ClassLabel::normalizeMany($raw);

        DB::transaction(function () use ($relation, $labels): void {
            $relation->delete();

            foreach ($labels as $label) {
                $relation->create(['class_name' => $label]);
            }
        });
    }

    /**
     * @return array<int, string>
     */
    private function labelsFromStudents(): array
    {
        return User::query()
            ->whereNotNull('class_name')
            ->where('class_name', '!=', '')
            ->distinct()
            ->orderBy('class_name')
            ->pluck('class_name')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function labelsFromQuestions(): array
    {
        return DB::table('question_classes')
            ->distinct()
            ->orderBy('class_name')
            ->pluck('class_name')
            ->all();
    }

    /**
     * @return array<int, string>
     */
    private function labelsFromExams(): array
    {
        return DB::table('exam_classes')
            ->distinct()
            ->orderBy('class_name')
            ->pluck('class_name')
            ->all();
    }
}
