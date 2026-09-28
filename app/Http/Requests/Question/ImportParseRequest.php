<?php

declare(strict_types=1);

namespace App\Http\Requests\Question;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi unggah dokumen Word untuk Import Soal (PRD § 2C).
 *
 * Hanya BENTUK file yang dicek di sini; isi dokumen diproses oleh
 * App\Services\WordQuestionParser yang otomatis menyaring teksnya.
 */
class ImportParseRequest extends FormRequest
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
            'subject_id' => ['required', 'integer', Rule::exists('subjects', 'id')],
            'category' => ['nullable', 'string', 'max:80'],
            'file' => ['required', 'file', 'mimes:docx', 'max:5120'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'subject_id.required' => 'Mata pelajaran wajib dipilih.',
            'subject_id.exists' => 'Mata pelajaran tidak ditemukan.',
            'category.max' => 'Kategori terlalu panjang (maksimal 80 karakter).',
            'file.required' => 'Pilih berkas .docx terlebih dahulu.',
            'file.file' => 'Berkas tidak valid.',
            'file.mimes' => 'Berkas harus berformat .docx (Microsoft Word).',
            'file.max' => 'Ukuran berkas maksimal 5 MB.',
        ];
    }
}
