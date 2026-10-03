<?php

namespace App\Support;

/**
 * Format angka poin/skor untuk ditampilkan di layar.
 *
 * Semua angka nilai di aplikasi ini berformat Indonesia: koma sebagai
 * pemisah desimal dan titik sebagai pemisah ribuan ("10,5", "1.250").
 * Angka dari database bertipe `decimal(8,2)` sehingga selalu punya dua
 * desimal yang perlu disembunyikan kalau angkanya bulat.
 *
 * Kenapa helper ini ada, bukan `rtrim(number_format($nilai, 0, ',', ''), '0')`
 * yang ditulis ulang di tiap Blade:
 *
 *  - Versi `number_format(..., 0, ...)` tidak menghasilkan desimal sama
 *    sekali, sehingga `rtrim(..., '0')` yang dimaksud untuk membuang ",00"
 *    ikut memakan nol di akhir bilangan bulat. Skor 10 tampil sebagai
 *    "1 poin", 20 sebagai "2 poin", 100 sebagai "1 poin". Guru yang memakai
 *    halaman ini untuk menghitung remidial akan salah baca.
 *
 *  - Aturan itu tersebar di beberapa view, jadi tidak ada satu pun tempat
 *    yang mengunci perilakunya dan tidak ada tempat yang bisa diperbaiki
 *    sekali untuk semuanya.
 *
 * Format poin di layar sengaja BEDA dari format angka di CSV: CSV memakai
 * titik desimal supaya spreadsheet di locale Inggris bisa membacanya sebagai
 * angka, sementara layar memakai konvensi Indonesia. Yang dijaga di sini
 * hanya kesesuaian angkanya, bukan kesamaan string-nya.
 */
final class Poin
{
    /**
     * Format satu nilai poin untuk tampilan layar.
     *
     * `null` menghasilkan tanda hubung, bukan `0`. Pemanggil di view sudah
     * mengarahkan kasus "belum dinilai" dengan `@if`, jadi tanda hubung hanya
     * muncul kalau ada pemanggil baru yang lupa — dan saat itu tanda hubung
     * jauh lebih jujur daripada angka nol yang mengarang nilai.
     */
    public static function format(int|float|string|null $value): string
    {
        if ($value === null || $value === '') {
            return '—';
        }

        $angka = number_format((float) $value, 2, ',', '.');

        /*
         * Buang nol di ujung bagian desimal saja: "10,00" -> "10,",
         * "10,50" -> "10,5", "10,05" -> "10,05" (tidak berubah).
         *
         * `\d*?` yang malas membuat pola ini hanya menyentuh digit paling
         * kanan, sehingga desimal yang tidak nol tidak ikut terkikis.
         * Koma yang tersisa dilepas setelahnya karena "10," bukan angka
         * yang bisa dibaca.
         *
         * Koma desimal juga yang membatasi penghapusan ini: `\d*?` tidak
         * pernah menyeberangi koma, jadi nol di belakang titik pemisah
         * ribuan aman — berbeda dengan `rtrim` polos yang tetap memakan
         * nol di belakang titik itu.
         */
        $angka = preg_replace('/,(\d*?)0+$/', ',$1', $angka) ?? $angka;

        return rtrim($angka, ',');
    }
}
