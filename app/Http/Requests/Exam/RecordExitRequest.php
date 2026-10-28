<?php

declare(strict_types=1);

namespace App\Http\Requests\Exam;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class RecordExitRequest extends FormRequest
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
            'strategy' => ['required', Rule::in(['fullscreen', 'visibility'])],
            'reason' => ['nullable', 'string', 'max:50'],
            'duration_ms' => ['nullable', 'integer', 'min:0', 'max:86400000'],
            'device_type' => ['nullable', Rule::in(['desktop', 'mobile', 'tablet'])],
        ];
    }
}
