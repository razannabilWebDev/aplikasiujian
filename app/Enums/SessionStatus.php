<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Status pengerjaan ujian oleh seorang siswa.
 */
enum SessionStatus: string
{
    /** Sedang berjalan — jawaban masih boleh di-auto-save */
    case Ongoing = 'ongoing';

    /** Siswa menekan tombol "Selesai Ujian" */
    case Submitted = 'submitted';

    /** Auto-submit paksa: habis waktu atau kena batas pelanggaran (PRD § 2B) */
    case AutoSubmitted = 'auto_submitted';

    /** Waktu habis tanpa interaksi, dipicu oleh scheduler/jobs */
    case Expired = 'expired';

    public function label(): string
    {
        return match ($this) {
            self::Ongoing => 'Sedang Berjalan',
            self::Submitted => 'Dikumpulkan',
            self::AutoSubmitted => 'Dikumpulkan Otomatis',
            self::Expired => 'Waktu Habis',
        };
    }

    /**
     * Sesi yang masih boleh menerima auto-save jawaban.
     */
    public function isActive(): bool
    {
        return $this === self::Ongoing;
    }

    /**
     * Sudah final → auto-grading boleh dijalankan.
     */
    public function isFinished(): bool
    {
        return $this !== self::Ongoing;
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
