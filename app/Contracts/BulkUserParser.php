<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Services\CsvUserParser;

/**
 * Kontrak pembaca berkas impor massal pengguna (tasklist 8.3).
 *
 * **Kenapa interface, bukan `fgetcsv()` langsung di service:** Tahap 2
 * (`.xlsx`) dijadwalkan setelah ini dan membutuhkan pengecualian aturan
 * stack (`maatwebsite/excel` atau `phpoffice/phpspreadsheet`). Kalau alur
 * pratinjau/validasi/pilih-baris memanggil `fgetcsv()` secara langsung,
 * setiap format tambahan akan menyalin ulang logika baris-per-baris — dan
 * dua salinan itu pasti akan menyimpang.
 *
 * Yang dijamin interface ini:
 *
 *  1. **Tidak pernah menyentuh database.** Parser hanya mengubah byte mentah
 *     menjadi array baris. Validasi dan penyimpanan milik service.
 *  2. **Melempar `RuntimeException` untuk format yang tidak bisa dibaca**,
 *     dengan pesan berbahasa Indonesia. Alur di atasnya tidak boleh
 *     menebak-nebak apa yang rusak; satu pesan yang bisa ditindaklanjuti
 *     lebih baik daripada menelan file lalu menyimpan 0 baris.
 *  3. **Baris kosong dilewati, bukan diteruskan sebagai baris kosong.**
 *     Berkas hasil ekspor Excel hampir selalu punya baris kosong di akhir;
 *     kalau diteruskan, baris itu akan gagal validasi dan mengotori
 *     pratinjau dengan pesan yang tidak berguna.
 *
 * @see CsvUserParser implementasi Tahap 1 (nol dependensi)
 */
interface BulkUserParser
{
    /**
     * Batas keras baris data per impor.
     *
     * Dipakai tiga hal sekaligus: menjaga halaman pratinjau tetap bisa
     * dirender, menjaga ukuran payload POST tetap masuk akal, dan memberi
     * pesan yang bisa ditindaklanjuti ketika berkas terlalu besar.
     *
     * Dihitung di sini, bukan per implementasi, supaya aturan validasi dan
     * pesan error di `ImportUserParseRequest` sama dengan yang benar-benar
     * diperiksa parser.
     */
    public const MAX_ROWS = 5000;

    /**
     * Batas ukuran berkas (kilobyte).
     *
     * 4 MB — bukan 2 MB — karena batas yang sebenarnya menghambat impor
     * adalah jumlah baris, bukan ukuran: 5.000 baris × isi kolom terlama
     * hanyalah sekitar 1,5 MB teks CSV. Angka ini harus tetap lebih kecil
     * dari `upload_max_filesize` di php.ini (8 MB di server), kalau tidak
     * PHP memotong berkasnya lebih dulu dan validasi gagal dengan pesan
     * "berkas tidak valid" yang menyesatkan.
     */
    public const MAX_KILOBYTES = 4096;

    /**
     * Ekstensi yang diterima parser ini (tanpa titik, huruf kecil).
     *
     * Dipakai `ImportUserParseRequest` untuk menyusun aturan `mimes` dan
     * pesan error, sehingga batasan format tidak ditulis dua kali.
     *
     * @return array<int, string>
     */
    public function extensions(): array;

    /**
     * Baca isi berkas menjadi baris mentah + header kolom.
     *
     * Bentuk kembalian:
     *
     *  - `header`  = daftar nama kolom dari baris pertama, sudah dinormalisasi
     *                (trim + lowercase). `[]` bila file tidak punya header.
     *  - `rows`    = array<int, array<int, string|null>>; indeks = nomor baris
     *                pada sumber ASLI (untuk CSV baris 1 = header sehingga
     *                baris data dimulai dari 2; untuk `.xlsx` nomor baris adalah
     *                nomor baris di spreadsheet, dan baris header bisa terletak
     *                di baris mana pun), supaya pesan galat bisa menunjuk nomor
     *                baris yang persis dilihat admin.
     *  - `skipped` = nomor baris yang dilewati karena kosong, supaya admin
     *                tahu file-nya memang dibaca sampai habis.
     *
     * @return array{header: array<int, string>, rows: array<int, array<int, string|null>>, skipped: array<int, int>}
     *
     * @throws \RuntimeException bila format tidak terbaca atau header tidak lengkap
     */
    public function parse(string $path, ?string $originalExtension = null): array;
}
