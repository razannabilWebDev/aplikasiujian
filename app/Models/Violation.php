<?php

declare(strict_types=1);

namespace App\Models;

use App\Enums\ViolationType;
use Database\Factories\ViolationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable([
    'session_id',
    'violation_type',
    'description',
    'occurred_at',
    'ip_address',
])]
class Violation extends Model
{
    /** @use HasFactory<ViolationFactory> */
    use HasFactory;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'violation_type' => ViolationType::class,
            'occurred_at' => 'datetime',
        ];
    }

    public function session(): BelongsTo
    {
        return $this->belongsTo(ExamSession::class, 'session_id');
    }
}
