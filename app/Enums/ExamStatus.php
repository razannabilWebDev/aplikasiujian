<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Siklus hidup ujian (PRD § 2E).
 */
enum ExamStatus: string
{
    case Draft = 'draft';
    case Scheduled = 'scheduled';
    case Ongoing = 'ongoing';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
            self::Draft => 'Draft',
            self::Scheduled => 'Terjadwal',
            self::Ongoing => 'Berlangsung',
            self::Finished => 'Selesai',
        };
    }

    /**
     * Status derived dari jam server — dipakai untuk refresh tampilan
     * tanpa harus menulis ulang kolom `status` secara berkala.
     */
    public static function fromSchedule(
        \DateTimeInterface $startTime,
        \DateTimeInterface $endTime,
        ?\DateTimeInterface $now = null,
    ): self {
        $now ??= now();

        return match (true) {
            $now < $startTime => self::Scheduled,
            $now > $endTime => self::Finished,
            default => self::Ongoing,
        };
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
