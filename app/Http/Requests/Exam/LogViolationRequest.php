<?php

declare(strict_types=1);

namespace App\Http\Requests\Exam;

use App\Enums\ViolationType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * Validasi laporan pelanggaran dari ruang ujian (skills/anti_cheat.md § 2).
 *
 * PENTING: request ini TIDAK menerima field waktu. `occurred_at` selalu
 * diisi dari jam server saat pencatatan, karena kalau client yang
 * menentukan jamnya maka log pelanggaran tidak bisa dipakai jadi bukti --
 * siswa cukup mengirim apa saja yang menguntungkan dirinya.
 */
class LogViolationRequest extends FormRequest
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
            'violation_type' => ['required', Rule::enum(ViolationType::class)],
            'description' => ['nullable', 'string', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'violation_type.required' => 'Jenis pelanggaran wajib diisi.',
            'violation_type.enum' => 'Jenis pelanggaran tidak dikenal.',
        ];
    }

    public function violationType(): ViolationType
    {
        return ViolationType::from((string) $this->validated('violation_type'));
    }

    public function description(): ?string
    {
        $description = $this->validated('description');

        return $description === null || $description === '' ? null : (string) $description;
    }
}
