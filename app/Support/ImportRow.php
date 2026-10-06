<?php

declare(strict_types=1);

namespace App\Support;

/**
 * Bentuk kanonik satu baris impor massal pengguna (tasklist 8.3).
 *
 * **Kenapa diekstrak:** `CsvUserParser` (Tahap 1) dan `XlsxUserParser`
 * (Tahap 2) punya cara berbeda membaca baris — `fgetcsv()` untuk teks, sel
 * spreadsheet untuk Excel — tapi KEDUA-duanya harus memutuskan dua hal yang
 * sama persis: apakah satu baris itu kosong, dan seperti apa nama kolomnya
 * setelah dinormalisasi.
 *
 * Kalau dua aturan itu ditulis dua kali, mereka pasti akan menyimpang.
 * Dan akibatnya bukan kosmetik: header yang dinormalisasi berbeda antara
 * CSV dan `.xlsx` berarti kolom `NIS` dikenali di CSV tapi tidak di Excel,
 * atau sebaliknya — dengan pesan error yang sama sekali tidak menyebut
 * nama kolom yang bermasalah.
 *
 * Tidak ada state; seluruh method murni dan statis.
 */
final class ImportRow
{
    private function __construct() {}

    /**
     * Apakah satu baris kosong?
     *
     * Null, string kosong, dan string berisi spasi semuanya dianggap kosong.
     * Baris kosong wajib DILEWATI, bukan diteruskan: berkas hasil ekspor
     * Excel hampir selalu punya baris kosong di akhir, dan baris seperti itu
     * akan gagal validasi lalu memenuhi pratinjau dengan pesan yang tidak
     * berguna.
     *
     * @param  array<int, string|null>  $cells
     */
    public static function isBlank(array $cells): bool
    {
        foreach ($cells as $cell) {
            if ($cell !== null && trim($cell) !== '') {
                return false;
            }
        }

        return true;
    }

    /**
     * Normalisasi baris pertama menjadi daftar nama kolom.
     *
     * Aturan yang dipakai — identik untuk CSV dan `.xlsx`:
     *
     *  1. `trim` + huruf kecil. Admin sering mengetik `Nama`, `NAMA`, atau
     *     ` nama ` di Excel; semuanya harus sampai ke kolom yang sama.
     *  2. BOM dibuang dari sel pertama. Yang ini hanya berlaku untuk CSV
     *     (`.xlsx` adalah ZIP biner dan tidak pernah punya BOM) — tapi
     *     penanganan ini disimpan di sini supaya kedua format dijamin identik,
     *     dan `ltrim` memakai daftar karakter eksplisit (bukan `trim`)
     *     supaya spasi biasa di sekitar nama kolom tetap ikut dibersihkan.
     *  3. Kolom kosong di ujung dibuang. Excel suka menambah kolom kosong
     *     yang tidak pernah diisi; membiarkannya membuat `header` punya
     *     indeks lebih panjang daripada baris data.
     *
     * @param  array<int, string|null>  $row
     * @return array<int, string>
     */
    public static function normalizeHeader(array $row): array
    {
        $header = [];

        foreach ($row as $cell) {
            $name = $cell === null ? '' : ltrim($cell, "\xEF\xBB\xBF");
            $header[] = mb_strtolower(trim($name));
        }

        while ($header !== [] && end($header) === '') {
            array_pop($header);
        }

        return $header;
    }
}
