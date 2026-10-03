<?php

namespace Tests\Unit;

use App\Support\Poin;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Angka poin adalah satu-satunya angka yang dipakai guru untuk menghitung
 * remidial, jadi pemformatannya diuji langsung, bukan hanya lewat render
 * halaman. Kilat yang harus terkunci: nol di akhir bilangan bulat tidak
 * boleh hilang.
 */
class PoinTest extends TestCase
{
    /**
     * @return array<string, array{int|float|string|null, string}>
     */
    public static function angkaPoin(): array
    {
        return [
            // Balada dari `rtrim(number_format($n, 0, ',', ''), '0')`:
            // 10 tampil "1", 100 tampil "1", 1000 tampil "1".
            'nol di akhir bulat tidak hilang' => [10, '10'],
            'puluhan tidak dipangkas' => [20, '20'],
            'ratus tidak dipangkas' => [100, '100'],
            'nol tetap nol' => [0, '0'],

            // Ribuan memakai titik sesuai konvensi Indonesia. Titik inilah
            // yang membuat `rtrim` polos berbahaya: "1.000" akan dirender
            // "1" kalau pemformatan ini memakai rtrim tanpa penjaga.
            'ribuan memakai titik' => [1000, '1.000'],
            'campuran ribuan dan nol' => [1010, '1.010'],

            // Desimal tetap dipertahankan dan koma mengikuti konvensi Indonesia.
            'desimal memakai koma' => [10.5, '10,5'],
            'desimal kecil' => [0.25, '0,25'],
            'pembulatan ke bawah' => [9.99, '9,99'],

            // String dari kolom `decimal(8,2)` harus dicetak tanpa eksponen.
            'string dari database' => ['20.00', '20'],
            'string desimal dari database' => ['20.50', '20,5'],

            // Tidak ada nilai -> tanda hubung, bukan nol yang mengarang nilai.
            'null jadi tanda hubung' => [null, '—'],
            'string kosong jadi tanda hubung' => ['', '—'],
        ];
    }

    #[DataProvider('angkaPoin')]
    public function test_format_tidak_mengubah_nilai_yang_tersimpan(int|float|string|null $masuk, string $harapan): void
    {
        $this->assertSame($harapan, Poin::format($masuk));
    }

    public function test_nol_di_akhir_bilangan_bulat_tidak_pernah_hilang(): void
    {
        $harapan = [
            10 => '10', 20 => '20', 30 => '30', 100 => '100', 110 => '110',
            200 => '200', 1000 => '1.000', 1010 => '1.010', 5000 => '5.000',
        ];

        foreach ($harapan as $nilai => $teks) {
            $this->assertSame(
                $teks,
                Poin::format($nilai),
                sprintf('Poin %d salah diformat menjadi "%s".', $nilai, Poin::format($nilai)),
            );
        }
    }
}
