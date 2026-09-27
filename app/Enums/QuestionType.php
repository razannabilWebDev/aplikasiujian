<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Jenis butir soal.
 */
enum QuestionType: string
{
    case MultipleChoice = 'multiple_choice';
    case Essay = 'essay';

    public function label(): string
    {
        return match ($this) {
            self::MultipleChoice => 'Pilihan Ganda',
            self::Essay => 'Uraian',
        };
    }

    /**
     * Auto-grading hanya mungkin untuk pilihan ganda (PRD § 3F).
     */
    public function isAutoGraded(): bool
    {
        return $this === self::MultipleChoice;
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
