<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Sanitasi HTML teks soal (dipakai editor Bank Soal, dan kelak Import Word —
 * tasklist 9.2, Catatan Teknis № 31).
 *
 * Prinsip "whitelist ketat":
 *   1. Semua tag di luar daftar izin di-*strip* tapi TEKS di dalamnya
 *      dipertahankan (`strip_tags`) — konten tidak pernah hilang, hanya
 *      markup berbahaya (script, iframe, img onerror, style, dsb.) yang
 *      dibuang.
 *   2. Tag yang diizinkan dibersihkan dari SEMUA atribut (class, style,
 *      id, href, src, on*, ...). Editor soal hanya butuh tag polos.
 *
 * Karena sanitizer ini dipakai untuk menulis (saat simpan) SEKALIGUS
 * membaca ({!! !!} pada halaman bank), begitu pagar pertama lolos, pagar
 * kedua tetap menyaring data lama yang mungkin belum tersanitasi.
 */
final class HtmlSanitizer
{
    /**
     * Tag yang diizinkan tersisa di teks soal.
     */
    private const ALLOWED_TAGS = '<b><strong><i><em><u><s><sub><sup><ul><ol><li><p><br>';

    /**
     * Panjang maksimal teks soal (sinkron dengan validasi Form Request).
     */
    public const MAX_LENGTH = 5000;

    /**
     * Bersihkan HTML mentah menjadi HTML yang aman untuk disimpan.
     */
    public static function sanitize(?string $html): string
    {
        $html ??= '';

        // 1. Buang SELURUH blok yang isinya bukan teks soal: style (CSS mso
        //    bawaan Word), script, head, title, xml, template, dan komentar.
        //    `strip_tags` (langkah 2) hanya membuang TAG-nya — isinya yang
        //    berupa CSS/JS mentah akan bocor ke teks kalau dibiarkan.
        $clean = preg_replace(
            '#<(style|script|head|title|xml|template)\b[^>]*>.*?</\1\s*>#is',
            '',
            $html,
        ) ?? $html;

        $clean = preg_replace('#<!--.*?-->#s', '', $clean) ?? $clean;

        // 2. Buang tag di luar whitelist (img, a, iframe, ...). Teks di
        //    dalamnya tetap dipertahankan — konten tidak pernah hilang.
        $clean = strip_tags($clean, self::ALLOWED_TAGS);

        // 3. Buang SEMUA atribut dari tag whitelist. Pola membutuhkan huruf
        //    tepat setelah `<`, jadi teks seperti "a < 3" tidak tersentuh.
        $clean = preg_replace('/<([a-zA-Z][a-zA-Z0-9]*)\b[^>]*>/', '<$1>', $clean) ?? $clean;

        // 4. Ratakan spasi ganda & tab (bawaan Word suka menyelipkannya),
        //    tapi biarkan baris baru tetap utuh.
        $clean = preg_replace('/[ \t]{2,}/', ' ', $clean) ?? $clean;

        return mb_substr(trim($clean), 0, self::MAX_LENGTH);
    }

    /**
     * Render teks soal ({!! !!}) — pertahanan berlapis terhadap data lama
     * yang tersimpan sebelum sanitasi diterapkan.
     */
    public static function display(?string $html): string
    {
        return self::sanitize($html);
    }
}
