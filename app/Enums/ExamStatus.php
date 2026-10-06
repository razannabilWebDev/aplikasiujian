<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Siklus hidup ujian (PRD § 2E).
 *
 * TIDAK ada `Draft`. Status selalu diturunkan dari jadwal lewat
 * `fromSchedule()`, dan tidak ada alur di aplikasi yang menetapkan draft —
 * ujian yang baru dibuat sudah punya jadwal, dan "simpan sebagai draft"
 * belum pernah menjadi bagian PRD.
 *
 * Sebelumnya `Draft` masih jadi case enum, jadi tiga hal yang tidak pernah
 * terjadi tapi terlihat nyata: opsi filter "Draft" di daftar ujian yang
 * selalu mengembalikan 0 baris, cabang `match` berstatus "Draft" yang tak
 * terjangkau, dan default kolom `exams.status` di migrasi yang bernilai
 * `'draft'` — nilai di luar enum, sehingga `Exam::status` akan melempar
 * ValueError kalau baris seperti itu pernah lahir.
 *
 * Kalau nanti butuh draft sungguhan, itu FITUR baru (tombol terbitkan +
 * jadwal opsional), bukan sekadar memunculkan kembali case enum ini.
 */
enum ExamStatus: string
{
    case Scheduled = 'scheduled';
    case Ongoing = 'ongoing';
    case Finished = 'finished';

    public function label(): string
    {
        return match ($this) {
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
