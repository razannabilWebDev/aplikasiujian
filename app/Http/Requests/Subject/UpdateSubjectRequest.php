<?php

declare(strict_types=1);

namespace App\Http\Requests\Subject;

use App\Support\SubjectCode;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi perubahan mata pelajaran (PRD § 2H, item 8.5).
 *
 * Aturan `unique` meng-`ignore` baris yang sedang diedit, supaya menyimpan
 * ulang tanpa mengubah nama/kode tidak ditolak sebagai duplikat.
 */
class UpdateSubjectRequest extends FormRequest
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
        $subjectId = $this->route('subject')?->id;

        return [
            'name' => [
                'required', 'string', 'max:100',
                Rule::unique('subjects', 'name')->ignore($subjectId),
            ],
            'code' => [
                'required', 'string', 'max:20',
                Rule::unique('subjects', 'code')->ignore($subjectId),
            ],
            'description' => ['nullable', 'string', 'max:1000'],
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
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('code')) {
            $this->merge(['code' => SubjectCode::normalize($this->input('code'))]);
        }
    }
}
