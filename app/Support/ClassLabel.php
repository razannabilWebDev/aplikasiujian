<?php

declare(strict_types=1);

namespace App\Support;

use App\Services\ClassTagService;

/**
 * Normalisasi label kelas untuk penandaan Bank Soal & Ujian (PRD § 2D).
 *
 * Label kelas ditik bebas oleh guru ("x-a", "X-A", " X  A ", "XI IPA 1").
 * Tanpa normalisasi, "X-A" dan "x-a" menjadi dua kelas BERBEDA: filter
 * `?class=X-A` hanya akan menemukan satu dari keduanya, dan checkbox di form
 * akan menampilkan keduanya sebagai pilihan terpisah. Guru lalu tidak tahu
 * label mana yang sebenarnya duplikat.
 *
 * Aturan normalisasi: trim, rapatkan spasi dalam, uppercase. Uppercase
 * dipilih karena seluruh data kelas yang sudah ada di sistem ini memakai
 * huruf kapital ("X-A", "X-B" di `users.class_name`), jadi ini menyamakan
 * bentuk tanpa mengubah kosakata.
 *
 * Kelas ini murni (tanpa akses database) supaya aturan ini bisa diuji
 * tanpa database. Query "label apa saja yang sudah dikenal" ada di
 * {@see ClassTagService}.
 */
final class ClassLabel
{
    /**
     * Batas panjang yang sama dengan `users.class_name`.
     */
    public const MAX_LENGTH = 50;

    /**
     * Label kelas yang muncul saat belum ada satu pun kelas.
     */
    public const EMPTY_HINT = 'Semua kelas';

    /**
     * Ubah satu input mentah menjadi label kanonik, atau null bila kosong.
     *
     * Mengembalikan null (bukan string kosong) penting: pivot tidak boleh
     * pernah menyimpan baris dengan label kosong, karena baris seperti itu
     * tidak akan pernah tampil di mana pun dan diam-diam ikut ter-filter.
     */
    public static function normalize(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $label = mb_strtoupper(self::squeeze($value));

        return $label === '' ? null : $label;
    }

    /**
     * Normalisasi daftar label lalu buang duplikat dan urutkan, supaya
     * `sync()` menulis baris yang stabil dan checkbox tampil dalam urutan
     * yang sama di mana pun.
     *
     * Menerima juga input "X-A, X-B" dari satu field teks — daftar dipisah
     * koma.|label kosong diabaikan, bukan disimpan sebagai label.
     *
     * @return array<int, string>
     */
    public static function normalizeMany(mixed $value): array
    {
        if (is_string($value)) {
            $value = explode(',', $value);
        }

        if (! is_array($value)) {
            return [];
        }

        $labels = [];

        foreach ($value as $item) {
            if (! is_string($item)) {
                continue;
            }

            foreach (explode(',', $item) as $candidate) {
                $label = self::normalize($candidate);

                if ($label !== null) {
                    $labels[$label] = true;
                }
            }
        }

        $result = array_keys($labels);
        sort($result, SORT_STRING);

        return $result;
    }

    /**
     * Gabungkan beberapa daftar label jadi satu daftar unik dan terurut —
     * dipakai untuk menyusun checkbox di form: label dari siswa yang sudah
     * terdaftar + label yang sudah pernah dipakai guru.
     *
     * @param  array<int, string|null>  ...$groups
     * @return array<int, string>
     */
    public static function merge(array ...$groups): array
    {
        $labels = [];

        foreach ($groups as $group) {
            foreach (self::normalizeMany($group) as $label) {
                $labels[$label] = true;
            }
        }

        $result = array_keys($labels);
        sort($result, SORT_STRING);

        return $result;
    }

    /**
     * Rapikan spasi: trim kedua ujung, lalu rapatkan spasi dalam. Tanpa ini
     * "X  A" dan "X A" akan jadi dua kelas yang berbeda.
     */
    private static function squeeze(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }
}
