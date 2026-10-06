<?php

declare(strict_types=1);

namespace App\Http\Requests\Report;

use App\Enums\ViolationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Str;

/**
 * Filter halaman Laporan Pelanggaran (Fase 3, item 8.2).
 *
 * Bentuk filternya adalah query string pada GET, bukan POST dari form yang
 * menyimpan state. Konsekuensinya tidak bisa sama dengan form create/update:
 *
 *  - Nilai yang tidak dikenali DIBUANG, bukan ditolak dengan 422. Form filter
 *    dibaca guru dari URL yang bisa dia ketik sendiri atau paste dari chat;
 *    membalannya dengan redirect plus error akan membuat halaman yang sedang
 *    dibaca hilang, dan URL-nya jadi tidak bisa dibagikan. Jadi `?exam=abc` berarti
 *    "tanpa filter ujian", dan `droppedFilters()` memberi tahu halaman agar
 *    bisa menampilkan peringatan -- diam-diam mengganti filter dengan
 *    "semua" akan menampilkan LEBIH BANYAK data dari yang diminta, dan itu
 *    harus terlihat oleh orang yang membacanya.
 *  - Panjang pencarian dipangkas ke 60 karakter, bukan ditolak. Sengaja:
 *    tidak ada alasan menahan halaman yang sedang dibaca demi error.
 *
 * `exam` sengaja TIDAK dicek dengan `exists:exams,id`. Alasannya, `?exam=999999`
 * dan `?exam=<id milik guru lain>` sama-sama harus menghasilkan laporan kosong,
 * dengan alasan yang persis sama: filter dijawab oleh cakupan sesi yang sudah
 * membatasi tampilan ke milik viewer. Kalau id-asing dibedakan dari id-yang-ada,
 * halaman ini berubah jadi pemeriksa keberadaan id -- dan itu membocorkan
 * sesuatu yang tidak perlu bocor. Filter yang dijawab dengan "kosong" juga
 * tidak mungkin menampilkan LEBIH BANYAK data dari yang diminta, jadi tidak ada
 * peringatan yang perlu ditampilkan di sini.
 *
 * Aturan validasi di `rules()` tetap ditulis lengkap walau `prepareForValidation()`
 * sudah menjamin nilainya. Itu penjaga terakhir, bukan jalur yang diharapkan
 * dilewati: kalau suatu saat service dipanggil tanpa HTTP, aturan ini masih
 * berlaku.
 */
class ViolationReportRequest extends FormRequest
{
    /**
     * Panjang maksimum kata kunci pencarian.
     */
    public const SEARCH_LIMIT = 60;

    /**
     * Label filter yang dibuang karena nilainya tidak dikenali.
     *
     * @var array<int, string>
     */
    private array $dropped = [];

    public function authorize(): bool
    {
        /*
         * Akses admin/guru dijaga middleware `role:admin,guru` yang melingkupi
         * seluruh grup rute laporan. `true` di sini hanya karena Request ini
         * tidak memegang model apa pun untuk diperiksa; authorize() yang salah
         * akan membuka halaman, bukan membuka satu baris data, jadi
         * penjaganya memang belong ke lapisan yang lebih luar.
         */
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    protected function prepareForValidation(): void
    {
        /** @var array<string, mixed> $input */
        $input = $this->query();

        $exam = $input['exam'] ?? null;
        $type = $input['type'] ?? null;

        $merged = [
            'exam' => $this->positiveInt($exam, 'Ujian'),
            'q' => $this->trimmedSearch($input['q'] ?? null),
            'type' => $this->knownType($type),
        ];

        $this->merge($merged);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'exam' => ['nullable', 'integer', 'min:1'],
            'q' => ['nullable', 'string', 'max:'.self::SEARCH_LIMIT],
            'type' => ['nullable', 'string'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'exam.integer' => 'Filter ujian harus berupa angka.',
            'exam.min' => 'Filter ujian harus berupa angka.',
            'q.max' => 'Kata kunci pencarian maksimal '.self::SEARCH_LIMIT.' karakter.',
        ];
    }

    /**
     * ID ujian yang difilter, atau null bila tidak difilter.
     */
    public function examId(): ?int
    {
        $value = $this->validated('exam');

        return $value === null ? null : (int) $value;
    }

    /**
     * Jenis pelanggaran yang difilter pada log historis, atau null.
     *
     * Sengaja memakai `tryFrom()`, bukan `from()`: `from()` melempar
     * `ValueError` untuk nilai yang tidak dikenal, dan filter yang tidak
     * dikenal harus berakhir sebagai "tanpa filter" -- bukan sebagai 500.
     * `prepareForValidation()` sudah menyaring, jadi nilai yang sampai ke sini
     * selalu kasus yang sah.
     */
    public function type(): ?ViolationType
    {
        $value = $this->validated('type');

        if ($value === null) {
            return null;
        }

        return ViolationType::tryFrom((string) $value);
    }

    /**
     * Kata kunci pencarian, sudah dipangkas dan sudah di-escape wildcard-nya
     * oleh service. Null berarti tanpa pencarian.
     */
    public function search(): ?string
    {
        $value = $this->validated('q');

        return $value === null ? null : (string) $value;
    }

    /**
     * @return array<int, string>
     */
    public function droppedFilters(): array
    {
        return $this->dropped;
    }

    /**
     * Terima hanya bilangan bulat positif; selain itu menjadi null dan dicatat.
     */
    private function positiveInt(mixed $value, string $label): ?int
    {
        if ($value === null || $value === '') {
            return null;
        }

        $int = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($int === false) {
            $this->dropped[] = $label;

            return null;
        }

        return $int;
    }

    private function trimmedSearch(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : Str::limit($trimmed, self::SEARCH_LIMIT, '');
    }

    private function knownType(mixed $value): ?string
    {
        if ($value === null || $value === '') {
            return null;
        }

        $type = is_string($value) ? ViolationType::tryFrom($value) : null;

        if ($type === null) {
            $this->dropped[] = 'Jenis pelanggaran';

            return null;
        }

        return $type->value;
    }
}
