<?php

declare(strict_types=1);

namespace App\Http\Requests\Subject;

use App\Enums\UserRole;
use App\Models\User;
use App\Support\SubjectCode;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * Validasi pembuatan mata pelajaran (PRD § 2H, item 8.5).
 *
 * Hanya Admin yang sampai ke sini (middleware `role:admin` + SubjectPolicy),
 * jadi request ini fokus pada bentuk input, bukan otorisasi.
 *
 * `code` dinormalisasi (huruf besar + trim) sebelum validasi supaya "mtk" dan
 * " MTK " dianggap sama. Tanpa ini, `subjects.code` yang `unique` bisa diisi
 * dua varian dari satu kode yang sama.
 */
class StoreSubjectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:100', Rule::unique('subjects', 'name')],
            'code' => ['required', 'string', 'max:20', Rule::unique('subjects', 'code')],
            'description' => ['nullable', 'string', 'max:1000'],
            /*
             * Guru pengampu (PRD § 4H). nullable = boleh kosong (belum ada
             * guru ditetapkan); keanggotaan role & status aktif divalidasi
             * di `after()` — `exists` saja tidak cukup karena siswa juga
             * punya baris di `users`.
             */
            'teacher_ids' => ['nullable', 'array', 'max:50'],
            'teacher_ids.*' => ['integer', Rule::exists('users', 'id')],
        ];
    }

    /**
     * @return array<int, \Closure>
     */
    public function after(): array
    {
        return [
            function (Validator $validator): void {
                $this->assertTeachersAreGuru($validator);
            },
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'name.required' => 'Nama mata pelajaran wajib diisi.',
            'name.max' => 'Nama mata pelajaran maksimal 100 karakter.',
            'name.unique' => 'Nama mata pelajaran ini sudah dipakai.',
            'code.required' => 'Kode mata pelajaran wajib diisi.',
            'code.max' => 'Kode mata pelajaran maksimal 20 karakter.',
            'code.unique' => 'Kode mata pelajaran ini sudah dipakai.',
            'description.max' => 'Deskripsi maksimal 1000 karakter.',
            'teacher_ids.array' => 'Daftar guru pengampu tidak sah.',
            'teacher_ids.max' => 'Maksimal 50 guru pengampu per mata pelajaran.',
            'teacher_ids.*.integer' => 'Daftar guru pengampu berisi nilai tidak sah.',
            'teacher_ids.*.exists' => 'Ada guru pengampu yang tidak ditemukan.',
        ];
    }

    /**
     * Hanya guru aktif boleh jadi pengampu — ID siswa atau akun nonaktif
     * yang dikirim lewat Inspect Element ditolak dengan pesan jelas.
     */
    private function assertTeachersAreGuru(Validator $validator): void
    {
        $ids = array_values(array_filter(
            array_map('intval', (array) $this->input('teacher_ids', [])),
            static fn (int $id): bool => $id > 0,
        ));

        if ($ids === []) {
            return;
        }

        $invalid = User::query()
            ->whereKey($ids)
            ->where(function (Builder $query): void {
                $query->where('role', '!=', UserRole::Guru->value)
                    ->orWhere('is_active', '!=', true);
            })
            ->count();

        if ($invalid > 0) {
            $validator->errors()->add(
                'teacher_ids',
                'Guru pengampu hanya boleh akun guru yang aktif.',
            );
        }
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => SubjectCode::normalize($this->input('code'))]);
        }
    }
}
