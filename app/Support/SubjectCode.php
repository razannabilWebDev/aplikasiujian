<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Normalisasi kode mata pelajaran (keputusan 8.5).
 *
 * `subjects.code` unik dan dipakai sebagai identitas singkat di seeder &
 * tampilan (MTK, BID, FIS). Tanpa normalisasi, "mtk", "Mtk", dan " MTK "
 * lolos validasi `unique` sebagai tiga baris berbeda untuk satu mapel yang
 * sama. Semua jalur tulis (Form Request) melewati helper ini.
 */
final class SubjectCode
{
    public static function normalize(mixed $value): string
    {
        return mb_strtoupper(trim(is_string($value) ? $value : ''));
    }
}
