<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\BulkUserParser;
use App\Support\ImportRow;
use RuntimeException;

/**
 * Pembaca CSV untuk impor massal pengguna (tasklist 8.3, Tahap 1).
 *
 * **Nol dependensi baru** — hanya `fgetcsv()` bawaan PHP, sesuai aturan
 * stack. Tahap 2 (`.xlsx`) menambah kelas lain yang mengimplementasikan
 * {@see BulkUserParser}, tanpa menyentuh alur pratinjau/validasi.
 *
 * Tiga keputusan teknis yang tidak bisa dilewati:
 *
 *  1. **Delimiter dideteksi, bukan dipatok koma.** Berkas ekspor Excel
 *     memakai koma, tetapi berkas buatan sendiri atau sistem lain sering
 *     memakai titik koma — terutama di locale yang memakai koma sebagai
 *     pemisah desimal. `fgetcsv()` dengan delimiter yang salah akan membaca
 *     satu baris utuh sebagai satu kolom, lalu semua baris gagal validasi
 *     tanpa pesan yang berguna.
 *  2. **BOM UTF-8 dibuang.** `fgetcsv()` TIDAK melompati BOM, sehingga
 *     header pertama terbaca sebagai `"\u{FEFF}nama"` dan kolom `nama`
 *     dianggap tidak ada — padahal berkasnya benar. Ini penyebab kegagalan
 *     impor CSV paling umum pada berkas yang dibuat di Windows.
 *  3. **Angka dari Excel tetap dibiarkan mentah.** `fgetcsv()` selalu
 *     mengembalikan string, dan Excel sering menulis `24001.0`. Parser ini
 *     tidak menebak bentuk angka: normalisasinya dilakukan di lapisan
 *     validasi, yang memang harus tetap menangani NIS berformat non-angka.
 */
final class CsvUserParser implements BulkUserParser
{
    /**
     * Kandidat pemisah kolom, diuji berurutan. Koma lebih dulu karena itu
     * default RFC 4180; titik koma menyusul karena eksport Excel di locale
     * yang memakai koma sebagai desimal otomatis mengganti pemisah kolomnya.
     *
     * @var array<int, string>
     */
    private const DELIMITERS = [',', ';', "\t", '|'];

    // Batas MAX_ROWS & MAX_KILOBYTES diwarisi dari BulkUserParser supaya
    // aturan validasi, pesan error, dan parser tidak punya angka yang
    // bisa berbeda satu sama lain.

    /**
     * @return array<int, string>
     */
    public function extensions(): array
    {
        return ['csv', 'txt'];
    }

    /**
     * @return array{header: array<int, string>, rows: array<int, array<int, string|null>>, skipped: array<int, int>}
     */
    public function parse(string $path, ?string $originalExtension = null): array
    {
        $handle = @fopen($path, 'rb');

        if ($handle === false) {
            throw new RuntimeException('Berkas tidak dapat dibuka untuk dibaca.');
        }

        try {
            $delimiter = $this->detectDelimiter($handle);

            /*
             * `detectDelimiter()` mencoba beberapa delimiter dan setiap
             * percobaan mengulang handle sampai habis. Setelah percobaan
             * terakhir, handle sudah menunjuk EOF — jadi tanpa rewind di
             * sini, pembacaan header langsung mengembalikan null dan
             * seluruh berkas terasa "kosong".
             */
            rewind($handle);

            $header = $this->normalizeHeader($this->readRow($handle, $delimiter) ?? []);

            if ($header === []) {
                throw new RuntimeException(
                    'Berkas kosong, atau baris pertamanya tidak terbaca sebagai header kolom.'
                );
            }

            return ['header' => $header, ...$this->readRows($handle, $delimiter)];
        } finally {
            fclose($handle);
        }
    }

    /**
     * Baca seluruh baris data setelah header.
     *
     * @param  resource  $handle
     * @return array{rows: array<int, array<int, string|null>>, skipped: array<int, int>}
     */
    private function readRows($handle, string $delimiter): array
    {
        $rows = [];
        $skipped = [];

        // Nomor baris pada berkas ASLI: header adalah baris 1, jadi data
        // mulai dari 2. Menyamakan nomor ini dengan yang terlihat admin di
        // Excel membuat pesan galat bisa langsung ditindaklanjuti.
        $lineNumber = 1;

        while (true) {
            $lineNumber++;
            $row = $this->readRow($handle, $delimiter);

            if ($row === null) {
                break;
            }

            if (ImportRow::isBlank($row)) {
                $skipped[] = $lineNumber;

                continue;
            }

            $rows[$lineNumber] = array_values($row);

            if (count($rows) > self::MAX_ROWS) {
                throw new RuntimeException(
                    'Berkas melebihi batas '.self::MAX_ROWS.' baris data. '
                    .'Pecah menjadi beberapa berkas, lalu impor satu per satu.'
                );
            }
        }

        if ($rows === []) {
            throw new RuntimeException(
                'Tidak ada baris data di berkas ini — hanya ada baris header.'
            );
        }

        return ['rows' => $rows, 'skipped' => $skipped];
    }

    /**
     * Pilih delimiter dengan membandingkan rata-rata jumlah kolom pada
     * beberapa baris pertama.
     *
     * Bobot rata-rata, bukan sekadar "coba sampai `count($row)` cocok",
     * karena nama yang mengandung koma ("Doe, John") bisa membuat tebakan
     * yang salah tampak benar.
     *
     * @param  resource  $handle
     */
    private function detectDelimiter($handle): string
    {
        $best = self::DELIMITERS[0];
        $bestScore = -1.0;

        foreach (self::DELIMITERS as $delimiter) {
            $score = $this->scoreDelimiter($handle, $delimiter);

            if ($score > $bestScore) {
                $best = $delimiter;
                $bestScore = $score;
            }
        }

        return $best;
    }

    /**
     * @param  resource  $handle
     * @return float Skor -1 bila delimiter ini tidak memisahkan kolom sama sekali
     */
    private function scoreDelimiter($handle, string $delimiter): float
    {
        rewind($handle);

        $lines = 0;
        $separators = 0;

        while ($lines < 5) {
            $row = fgetcsv($handle, 0, $delimiter);

            if ($row === false || $row === null) {
                break;
            }

            $lines++;
            $separators += max(0, count($row) - 1);
        }

        return $separators === 0 ? -1.0 : $separators / $lines;
    }

    /**
     * @param  resource  $handle
     * @return array<int, string|null>|null null = sudah di akhir berkas
     */
    private function readRow($handle, string $delimiter): ?array
    {
        $row = fgetcsv($handle, 0, $delimiter);

        if ($row === false || $row === null) {
            return null;
        }

        return $row;
    }

    /**
     * @param  array<int, string|null>  $row
     * @return array<int, string>
     */
    private function normalizeHeader(array $row): array
    {
        return ImportRow::normalizeHeader($row);
    }

    /**
     * @param  array<int, string|null>  $row
     */
    private function isBlank(array $row): bool
    {
        return ImportRow::isBlank($row);
    }
}
