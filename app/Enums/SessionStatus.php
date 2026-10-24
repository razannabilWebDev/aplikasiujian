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

    /**
     * Sesi dihentikan sementara karena pelanggaran layar penuh.
     *
     * BUKAN status final: jawaban tetap tersimpan, sesi menunggu token
     * pelepasan dari guru pemilik ujian. Karena itu `isFinished()` tidak
     * boleh menganggapnya selesai, dan `acceptsAutoSave()` tetap false.
     */
    case LockedByViolation = 'locked_by_violation';

    /** Siswa menekan tombol "Selesai Ujian" */
    case Submitted = 'submitted';

    /** Auto-submit paksa: habis waktu atau client diam terlalu lama */
    case AutoSubmitted = 'auto_submitted';

    /** Waktu habis tanpa interaksi, dipicu oleh scheduler/jobs */
    case Expired = 'expired';

    /** Guru pemilik ujian menolak membuka kunci dan menutup sesi */
    case Terminated = 'terminated';

    public function label(): string
    {
        return match ($this) {
            self::Ongoing => 'Sedang Berjalan',
            self::LockedByViolation => 'Dihentikan Sementara',
            self::Submitted => 'Dikumpulkan',
            self::AutoSubmitted => 'Dikumpulkan Otomatis',
            self::Expired => 'Waktu Habis',
            self::Terminated => 'Dihentikan Pengawas',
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
     * Sesi terkunci karena pelanggaran dan menunggu token guru.
     */
    public function isLocked(): bool
    {
        return $this === self::LockedByViolation;
    }

    /**
     * Sudah final → auto-grading boleh dijalankan dan jawaban ditolak.
     *
     * PENTING: `LockedByViolation` TIDAK termasuk. Kalau ia dianggap
     * final, `ExamSessionService::submit()` akan menilainya sebelum guru
     * memutuskan, dan tombol "Tolak" di laporan kehilangan maknanya.
     */
    public function isFinished(): bool
    {
        return match ($this) {
            self::Ongoing, self::LockedByViolation => false,
            self::Submitted, self::AutoSubmitted, self::Expired, self::Terminated => true,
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
