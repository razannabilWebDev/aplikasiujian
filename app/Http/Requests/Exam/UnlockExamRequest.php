<?php

declare(strict_types=1);

namespace App\Http\Requests\Exam;

use Illuminate\Foundation\Http\FormRequest;

class UnlockExamRequest extends FormRequest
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
            'token' => ['required', 'string', 'max:20'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'token.required' => 'Masukkan token pelepasan dari pengawas.',
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('token')) {
            $this->merge([
                'token' => strtoupper(trim((string) $this->input('token'))),
            ]);
        }
    }
}
