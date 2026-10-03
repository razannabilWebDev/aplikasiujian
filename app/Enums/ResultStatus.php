<?php

declare(strict_types=1);

namespace App\Enums;

use App\Models\ExamSession;

/**
 * Status hasil satu sesi siswa pada rekap nilai (PRD § 2F,
 * `skills/scoring_report.md` § 2, DESIGN_SYSTEM.md § 13).
 *
 * Berbeda dari `ExamStatus` (siklus hidup ujian) dan `SessionStatus`
 * (siklus pengerjaan), enum ini menggambarkan KONDISI NILAI: apakah sudah
 * dinilai, masih menunggu penilaian uraian, dan lantai belum/telah
 * dicapai. Dipakai di rekap guru (Fase 3B) dan di baris nilai halaman
 * siswa (Fase 3E).
 *
 * Urutan pemeriksaan di `fromSession()` itu penting dan tidak boleh
 * ditukar: `NotGraded` menang atas `AwaitingManual` (sesi yang belum dinilai
 * sama sekali belum bisa tahu apakah uraiannya masih tertinggal), dan
 * `AwaitingManual` menang atas `NoKkm` (menunggu penilaian manual adalah
 * masalah yang lebih mendesak daripada KKM yang belum diisi).
 */
enum ResultStatus: string
{
    /** Sesi belum final, jadi auto-grading belum pernah jalan */
    case NotGraded = 'not_graded';

    /** Sudah dinilai, tapi masih ada soal uraian yang nilainya null */
    case AwaitingManual = 'awaiting_manual';

    /** KKM belum ditetapkan guru, jadi Lulus/Remidial tidak bisa diputuskan */
    case NoKkm = 'no_kkm';

    /** Persentase >= KKM */
    case Lulus = 'lulus';

    /** Persentase < KKM */
    case Remidial = 'remidial';

    public function label(): string
    {
        return match ($this) {
            self::NotGraded => 'Belum Dinilai',
            self::AwaitingManual => 'Perlu Dinilai Manual',
            self::NoKkm => 'Tanpa KKM',
            self::Lulus => 'Lulus',
            self::Remidial => 'Remidial',
        };
    }

    /**
     * Varian badge `x-badge` (§ 18) yang sesuai.
     *
     * Pemetaan semantik WAJIB konsisten: hijau = sukses, amber = perlu
     * perhatian, abu = netral/tidak bisa diputuskan. Teks label selalu
     * ikut — § 24 melarang makna hanya lewat warna.
     */
    public function badgeVariant(): string
    {
        return match ($this) {
            self::Lulus => 'success',
            self::Remidial, self::AwaitingManual => 'warning',
            self::NotGraded, self::NoKkm => 'neutral',
        };
    }

    public static function fromSession(ExamSession $session): self
    {
        if ($session->score === null) {
            return self::NotGraded;
        }

        /*
         * Ada soal uraian yang belum dinilai manual (sub-tahap berikutnya).
         * Dicek lewat agregat `answers_ungraded`, bukan dengan memuat seluruh
         * jawaban ke memori.
         *
         * Panggil WAJIB menyertakan agregat itu lewat `withCount()`;
         * tanpa itu atributnya `null`, jumlah ditafsirkan 0, dan sesi
         * beruraian yang belum dinilai akan salah tampil sebagai Lulus atau
         * Remidial.
         */
        if ((int) ($session->getAttribute('answers_ungraded') ?? 0) > 0) {
            return self::AwaitingManual;
        }

        // `passing_score` juga harus ikut ter-select di relasi `exam`.
        $kkm = $session->exam?->passing_score;

        if ($kkm === null || (float) $session->max_score <= 0.0) {
            return self::NoKkm;
        }

        return self::percentage($session) >= (float) $kkm
            ? self::Lulus
            : self::Remidial;
    }

    /**
     * Persentase nilai terhadap seluruh poin paket (0–100), atau null bila
     * belum dinilai / belum ada poin sama sekali.
     *
     * Pembagi WAJIB `max_score` (seluruh paket), bukan jumlah poin yang
     * sudah dinilai. Kalau pembaginya poin yang sudah dinilai, sesi dengan
     * uraian tertinggal akan terlihat 100% padahal separuh soal belum
     * dinilai — angka yang terlihat sukses itu lebih berbahaya daripada
     * angka yang terlihat rendah.
     */
    public static function percentage(ExamSession $session): ?float
    {
        if ($session->score === null || (float) $session->max_score <= 0.0) {
            return null;
        }

        return round(((float) $session->score / (float) $session->max_score) * 100, 1);
    }
}
