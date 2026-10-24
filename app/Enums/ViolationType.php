<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Jenis pelanggaran yang dilaporkan dari ruang ujian (PRD § 2B & 3G).
 *
 * Bobot `weight` membagi dua kelompok yang TIDAK boleh dicampur:
 *
 *  - Bobot 0 (blokir ringan, sub-tahap 1B3a + upaya cetak/ambil gambar):
 *    klik kanan, copy, cut, paste, penyorotan teks, serta upaya
 *    PrintScreen/Cetak. Semuanya dicegah sejauh mungkin di sisi client dan
 *    hanya dicatat di log. TIDAK PERNAH menaikkan `violation_count`.
 *    `selection_blocked` kini LEGACY -- tidak lagi dipancarkan sejak
 *    2026-10-22; case-nya dipertahankan hanya agar log lama tetap terbaca.
 *  - Bobot 1 (deteksi, sub-tahap 1B3b): pindah tab, keluar layar penuh,
 *    membuka alat pengembang, dan jendela kehilangan fokus. Semuanya tidak
 *    bisa dicegah -- hanya bisa diamati -- jadi bobotnya 1.
 *
 * Auto-submit 3-strike sudah DIMATIKAN (lihat
 * `ExamSessionService::logViolation()`): tidak ada lagi kondisi apa pun
 * yang menutup sesi karena pelanggaran. Yang tersisa hanyalah
 * `deadline` habis dan client diam terlalu lama (sub-tahap 1C).
 */
enum ViolationType: string
{
    case TabSwitch = 'tab_switch';
    case FullscreenExit = 'fullscreen_exit';

    /**
     * Halaman ujian tidak terlihat terlalu lama (fallback iOS / peramban
     * tanpa Fullscreen API). Dipisahkan dari `TabSwitch` karena jenis ini
     * ikut menghitung ambang kunci, sedangkan `TabSwitch` hanya audit.
     */
    case VisibilityExit = 'visibility_exit';
    case RightClick = 'right_click';
    case Copy = 'copy';
    case TextCut = 'text_cut';
    case Paste = 'paste';

    /**
     * LEGACY: tidak lagi dikirim `guard.js` sejak 2026-10-22.
     *
     * `selectstart` terpicu juga saat siswa sekadar mengklik teks untuk
     * menempatkan kursor, sehingga jenis ini membanjiri laporan dengan
     * false positive. Pencegahan seleksi tetap berjalan di client
     * (`preventDefault()` + `user-select: none`), hanya pencatatannya
     * yang dihentikan.
     *
     * Case ini TIDAK boleh dihapus tanpa membersihkan baris lama di
     * tabel `violations`: `Violation::violation_type` di-cast ke enum
     * ini, jadi baris historis akan melempar `ValueError` saat laporan
     * dibuka.
     */
    case SelectionBlocked = 'selection_blocked';
    case Devtools = 'devtools';
    case WindowBlur = 'window_blur';

    /**
     * Upaya mengambil gambar layar (PrintScreen) atau mencetak ruang
     * ujian (Ctrl+P / menu peramban / `beforeprint`).
     *
     * Bobot 0 karena peramban TIDAK bisa memblokir tangkapan layar level
     * OS — `preventDefault()` hanya menahan jalur keyboard di dalam
     * peramban, dan cetak dibuat kosong lewat `@media print`. Fungsinya
     * sama seperti blokir 1B3a: mencegah sejauh mungkin + meninggalkan
     * jejak untuk pengawas, tanpa menggerakkan `violation_count`.
     */
    case ScreenshotAttempt = 'screenshot_attempt';

    public function label(): string
    {
        return match ($this) {
            self::TabSwitch => 'Pindah Tab',
            self::FullscreenExit => 'Keluar Layar Penuh',
            self::VisibilityExit => 'Halaman Ujian Tidak Terlihat',
            self::RightClick => 'Klik Kanan',
            self::Copy => 'Copy',
            self::TextCut => 'Memotong Teks',
            self::Paste => 'Paste',
            self::SelectionBlocked => 'Menyorot Teks',
            self::Devtools => 'Alat Pengembang',
            self::WindowBlur => 'Jendela Kehilangan Fokus',
            self::ScreenshotAttempt => 'Upaya Ambil Gambar / Cetak Layar',
        };
    }

    /**
     * Bobot pelanggaran terhadap `exam_sessions.violation_count`.
     *
     * Bobot 0 TIDAK berarti "tidak dicatat" -- barisnya tetap tersimpan di
     * tabel `violations` supaya pengawas bisa reviewingnya di Fase 3.
     */
    public function weight(): int
    {
        return match ($this) {
            self::TabSwitch, self::FullscreenExit, self::VisibilityExit,
            self::WindowBlur, self::Devtools => 1,
            self::RightClick, self::Copy, self::TextCut, self::Paste,
            self::SelectionBlocked, self::ScreenshotAttempt => 0,
        };
    }

    /**
     * Pelanggaran berbobot 0 tidak menambah `violation_count`.
     *
     * Sisa method ini (`countsTowardLimit()`) sengaja diturunkan
     * dari `weight()` dan bukan punya daftar sendiri, supaya tidak pernah
     * ada jenis yang masuk `weight() => 0` tapi masih ikut menambah counter.
     */
    public function countsTowardLimit(): bool
    {
        return $this->weight() > 0;
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * Nilai `violation_type` yang menambah `exam_sessions.violation_count`.
     *
     * DITURUNKAN dari `cases()` + `countsTowardLimit()`, bukan ditulis ulang
     * sebagai daftar konstanta. Tanpa penurunan itu, ada dua daftar yang
     * bisa menyimpang diam-diam: satu di service yang menaikkan
     * `violation_count` (`ExamSessionService::logViolation()` memakai
     * `countsTowardLimit()` per kasus) dan satu lagi di laporan. Kalau
     * keduanya menyimpang, gejalanya bukan error -- hanya angka meleset
     * di halaman laporan, dan tidak ada test yang gagal.
     *
     * Daftar ini dipakai laporan pelanggaran (Fase 3) untuk menghitung
     * ulang dari tabel `violations`, bukan mempercayai kolom
     * `exam_sessions.violation_count`.
     *
     * @return array<int, string>
     */
    public static function countedValues(): array
    {
        $values = [];

        foreach (self::cases() as $case) {
            if ($case->countsTowardLimit()) {
                $values[] = $case->value;
            }
        }

        return $values;
    }
}
