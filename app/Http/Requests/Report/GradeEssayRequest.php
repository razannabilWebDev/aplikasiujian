<?php

declare(strict_types=1);

namespace App\Http\Requests\Report;

use App\Models\ExamSession;
use App\Models\StudentAnswer;
use App\Services\ManualGradingService;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * Validasi penilaian manual satu jawaban uraian (sub-tahap 3C).
 *
 * KUNCINYA BERUPAH-PUNAH DARI YANG BIASA, dan itu disengaja.
 *
 * Nama field-nya `answers[<id>]`, bukan `score`. Satu sesi bisa punya banyak
 * uraian yang belum dinilai, jadi satu halaman bisa merender lebih dari satu
 * form. Dengan kunci `score` polos, pesan galat tidak akan tahu form mana yang
 * salah dan `old()` akan mengisi SEMUA form dengan angka yang sama -- termasuk
 * form untuk soal yang tidak sedang dinilai. Kunci per-answer menjaga setiap
 * pesan dan setiap nilai lama menempel pada form asalnya.
 *
 * ⚠️ Cara membacanya penting, dan bukan hal yang bisa ditebak:
 *
 * JANGAN pakai `$request->input('answers[42]')` atau
 * `validated('answers[42]')`. Laravel TIDAK mengurai notasi kurung siku pada
 * kedua pemanggilan itu -- keduanya mengembalikan `null` untuk kunci
 * bertanda kurung, diam-diam, tanpa error. Akibatnya nilai uraian akan
 * terbaca `0` dan tersimpan sebagai 0: guru mengetik 8, dan yang tersimpan 0.
 * Itu kelas bug yang paling merusak di sistem penilaian, karena tidak ada
 * satu pun tanda kegagalan yang terlihat.
 *
 * Karena itu semua pembacaan nilai di sini lewat `answers` (array-nya) lalu
 * diindeks dengan `answerId()` yang eksplisit. Kunci error memakai notasi TITIK
 * (`answers.42`) karena begitulah cara Laravel mengunci pesan ke field tertentu
 * -- dan Blade membacanya dengan `$errors->has("answers.{$answer->id}")`.
 *
 * Dua hal yang divalidasi di sini dan BUKAN bisa diselesaikan service:
 *
 *  1. Batas atas mengikuti skor maksimum soal itu. Ini aturan domain, bukan
 *     sekadar sanitasi input: nilai di atas maksimum tidak bisa dijepit karena
 *     akan tersimpan sebagai nilai yang terlihat sah, sementara `max_score`
 *     sesi tidak bergerak sehingga rekap bisa menampilkan persentase di atas
 *     100%.
 *  2. Jawaban WAJIB milik sesi pada route. Tanpa cek ini, guru yang mengetik
 *     ID jawaban milik sesi lain akan menilai jawaban siswa yang salah --
 *     endpoint-nya sendiri sah, yang salah adalah jawaban yang diteruskan.
 */
class GradeEssayRequest extends FormRequest
{
    public function authorize(): bool
    {
        // Otorisasi sebenarnya ada di controller lewat `ExamPolicy` pada
        // `$session->exam`, sama seperti `showSession()`. `true` di sini hanya
        // karena Request ini tidak memegang sesi untuk diperiksa.
        return true;
    }

    /**
     * Primary key jawaban yang sedang dinilai, dari route.
     *
     * Dipisah dari `errorKey()` dan `score()` supaya ketiganya pasti
     * soal jawaban yang sama -- kalau salah satu salah baca, dampaknya
     * nilai yang salah tersimpan tanpa ada tanda kegagalan.
     */
    public function answerId(): int
    {
        $answer = $this->route('answer');

        return $answer instanceof StudentAnswer ? (int) $answer->getKey() : 0;
    }

    /**
     * Kunci pesan galat untuk jawaban ini, mis. `answers.42`.
     */
    public function errorKey(): string
    {
        return 'answers.'.$this->answerId();
    }

    /**
     * Nilai yang sudah divalidasi, sebagai float.
     *
     * Dijamin ada oleh rule `answers.* => required`, jadi `?? 0` di sini
     * hanya jaring pengaman untuk defensive coding, bukan jalur normal.
     */
    public function score(): float
    {
        $values = $this->validated('answers');

        return (float) ($values[$this->answerId()] ?? 0);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'answers' => ['required', 'array'],
            'answers.*' => ['required', 'numeric', 'min:0'],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $session = $this->route('session');
                $answer = $this->route('answer');

                if (! $session instanceof ExamSession || ! $answer instanceof StudentAnswer) {
                    $validator->errors()->add($this->errorKey(), 'Jawaban tidak ditemukan.');

                    return;
                }

                /*
                 * Dari mana pun jawaban ini berasal, ia harus milik sesi yang
                 * sedang dibuka. Dicek lewat `session_id` langsung ke database,
                 * bukan lewat `$session->answers()` -- supaya jawaban milik
                 * sesi lain yang tidak terlihat di query tetap tertangkap.
                 */
                if ((int) $answer->session_id !== (int) $session->getKey()) {
                    throw ValidationException::withMessages([
                        $this->errorKey() => 'Jawaban ini bukan bagian dari sesi yang sedang dinilai.',
                    ]);
                }

                $answer->loadMissing(['question' => fn (BelongsTo $question): BelongsTo => $question->withTrashed()]);
                $question = $answer->question;

                /*
                 * Dua kondisi yang berbeda butuh dua pesan yang berbeda.
                 * `question()` tanpa `withTrashed()` akan mengembalikan `null`
                 * untuk keduanya, dan pesan "dihapus" yang salah menyesatkan
                 * guru: soal soft-delete masih ada, dia hanya tidak lagi
                 * masuk hitungan nilai.
                 */
                if ($question !== null && $question->trashed()) {
                    $validator->errors()->add(
                        $this->errorKey(),
                        'Soal ini sudah dihapus dari Bank Soal, jadi tidak lagi dihitung dalam nilai.'
                    );

                    return;
                }

                if ($question === null) {
                    $validator->errors()->add($this->errorKey(), 'Soal sudah dihapus, penilaian tidak bisa dilanjutkan.');

                    return;
                }

                $max = app(ManualGradingService::class)->maxPoints($session, $question);

                $values = $this->input('answers');
                $submitted = is_array($values) ? ($values[$this->answerId()] ?? null) : null;

                /*
                 * `$submitted` boleh null di sini: kalau rule `numeric` sudah
                 * gagal, pesan "harus berupa angka" yang tepat sudah sampai
                 * ke guru -- bukan "tidak boleh lebih dari N poin" untuk nilai
                 * yang belum ada.
                 */
                if ($submitted !== null && (float) $submitted > $max) {
                    $validator->errors()->add($this->errorKey(), "Nilai tidak boleh lebih dari {$max} poin.");
                }
            },
        ];
    }

    /**
     * Pesan yang lebih jelas untuk kasus umum, supaya guru melihat penyebabnya
     * dan bukan hanya "validasi gagal".
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'answers.required' => 'Nilai belum diisi.',
            'answers.array' => 'Nilai belum diisi.',
            'answers.*.required' => 'Nilai belum diisi.',
            'answers.*.numeric' => 'Nilai harus berupa angka.',
            'answers.*.min' => 'Nilai tidak boleh negatif.',
        ];
    }
}
