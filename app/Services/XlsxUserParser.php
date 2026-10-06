<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\BulkUserParser;
use App\Support\ImportRow;
use App\Support\UserProfileRules;
use DateTimeInterface;
use Exception;
use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;
use RuntimeException;

/**
 * Pembaca `.xlsx` untuk impor massal pengguna (tasklist 8.3, Tahap 2).
 *
 * **Ini satu-satunya kelas yang boleh tahu tentang
 * `phpoffice/phpspreadsheet`.** Library itu adalah pengecualian aturan stack
 * yang disetujui, dan seluruh bebannya sengaja dikurung di file ini: kelas
 * lain — termasuk yang akan ditambahkan untuk format berikutnya — hanya boleh
 * mengenal {@see BulkUserParser}. `BulkUserImportService`, dua Form Request,
 * dan dua view tidak boleh perlu disentuh untuk menambah format baru.
 *
 * Lima keputusan yang hanya berlaku untuk spreadsheet, bukan untuk CSV:
 *
 *  1. **Header tidak harus ada di baris 1.** Ini perbedaan paling penting
 *     dari CSV. Berkas spreadsheet yang dibuat manusia hampir selalu punya
 *     baris judul di atas header — "DATA SISWA KELAS X-A", catatan kaki,
 *     logo sekolah. Kalau parser memaksa baris 1 menjadi header, seluruh
 *     berkas gagal dengan pesan "kolom wajib belum ada", padahal berkasnya
 *     benar dan admin tidak melakukan apa pun yang salah. Karena itu baris
 *     header dicari dari nama kolomnya (lihat {@see self::findHeaderRow()}),
 *     bukan dari posisinya, dan nomor baris yang dikembalikan adalah nomor
 *     baris SEBENARNYA di spreadsheet — bukan indeks yang dimulai dari 2
 *     seperti di CSV. Konsekuensinya bagus: "baris 7" di pesan error berarti
 *     baris 7 di layar Excel admin.
 *
 *     Baris di atas header (judul, logo, catatan) dilewati tanpa pesan. Itu
 *     disengaja: isinya memang bukan data akun, dan melaporkannya sebagai
 *     "baris kosong dilewati" akan membuat admin berpikir berkasnya bermasalah
 *     padahal justru itu bentuk yang diharapkan.
 *  2. **Nilai sel diambil apa adanya (`getValue()`), bukan hasil format.**
 *     Kolom NIS yang berformat ribuan di Excel akan terbaca "24.001" kalau
 *     diformat — itu angka yang salah dan tidak akan pernah cocok dengan NIS
 *     aslinya. `getValue()` memberi 24001 yang benar. Prinsipnya sama dengan
 *     keputusan CSV di Catatan Teknis № 54: jangan menebak format angka pada
 *     kode yang tidak kehilangan informasi.
 *  3. **Float 24001.0 diratakan jadi 24001.** Excel menyimpan angka sebagai
 *     float, dan 24001.0 tidak sama dengan 24001 yang tersimpan di database.
 *     Yang lebih merepotkan, PHP menampilkan float sebagai `2.4E+4`, dan notasi
 *     ilmiah tidak akan pernah cocok dengan NIS mana pun.
 *  4. **Hanya `.xlsx`/`.xlsm` yang diterima.** Berkas `.xls` lama adalah
 *     format biner yang sama sekali berbeda dan jauh lebih rapuh untuk dibaca.
 *     Menolaknya dengan pesan yang menyuruh admin menyimpan ulang dari Excel
 *     jauh lebih berguna daripada gagal dengan galat pustaka.
 *  5. **Sheet yang dibaca adalah sheet yang sedang aktif.** Kalau workbook
 *     punya beberapa sheet, yang dibaca adalah yang terakhir ditinggalkan
 *     cursor — sesuai dengan yang dilihat admin. Baris kosong di atas header
 *     dilewati; baris kosong di bawah header dicatat sebagai dilewati.
 *
 * Format lain (`.ods`, `.xls`) sengaja tidak dikerjakan: satu parser per
 * format, dan menambah format berarti menambah satu kelas saja.
 */
final class XlsxUserParser implements BulkUserParser
{
    /**
     * Reader yang dipakai. Ditentukan eksplisit, bukan `IOFactory::load()`.
     *
     * `load()` mendeteksi format dari isi berkas, dan deteksi itu bisa keliru
     * — hasilnya pesan error dari pustaka yang tidak bisa dipahami admin.
     * Dengan reader yang ditentukan eksplisit, kegagalan berarti satu hal
     * saja: berkasnya memang bukan `.xlsx`.
     */
    private const READER = 'Xlsx';

    /**
     * Berapa nama kolom yang harus cocok sebelum satu baris dianggap header.
     *
     * Lihat {@see self::looksLikeHeader()} untuk kenapa bukan satu.
     */
    private const MIN_HEADER_MATCHES = 2;

    /**
     * Berapa baris pertama yang dibaca untuk mencari baris header.
     *
     * Pass pertama memuat hanya `HEADER_SEARCH_ROWS` baris pertama dari zip —
     * cukup untuk menemukan header (judul di atas header jarang lebih dari
     * beberapa baris) tanpa memuat seluruh workbook. Lihat {@see self::read()}.
     */
    private const HEADER_SEARCH_ROWS = 1000;

    /**
     * @return array<int, string>
     */
    public function extensions(): array
    {
        return ['xlsx', 'xlsm'];
    }

    /**
     * @return array{header: array<int, string>, rows: array<int, array<int, string|null>>, skipped: array<int, int>}
     */
    public function parse(string $path, ?string $originalExtension = null): array
    {
        try {
            return $this->read($path);
        } catch (RuntimeException $exception) {
            throw $exception;
        } catch (Exception $exception) {
            /*
             * Hanya `Exception`, BUKAN `Throwable` — lihat catatan di
             * {@see self::load()}. Galat dari pustaka berarti berkasnya
             * bermasalah; `Error` berarti koding kita yang salah.
             */
            throw new RuntimeException(
                'Berkas Excel tidak dapat dibaca. Simpan ulang berkasnya dari Excel '
                .'dengan format .xlsx, lalu unggah lagi.',
                previous: $exception,
            );
        }
    }

    /**
     * Baca workbook dalam DUA pass yang dibatasi baris.
     *
     * Kenapa dua pass, bukan satu `load()` penuh? `PhpSpreadsheet` memuat
     * SELURUH sel ke dalam memori — untuk 5.000 baris data itu bisa ratusan
     * megabita padahal file-nya cuma beberapa MB. Karena impor diizinkan
     * sampai {@see self::MAX_ROWS} baris, memuat lebih dari itu tidak pernah
     * berguna DAN berbahaya: kelebihan baris langsung ditolak dengan pesan
     * "melebihi batas" (lihat {@see self::readSheet()}).
     *
     *  1. **Pass 1 (probe):** baca `HEADER_SEARCH_ROWS` baris pertama untuk
     *     menemukan nomor baris header. Cukup kecil untuk muat murah di
     *     memori.
     *  2. **Pass 2 (bounded):** baca baris sampai
     *     `headerRow + MAX_ROWS + 1`. Ini menjamin tidak ada pemotongan
     *     senyap: kalau berkas punya lebih dari `MAX_ROWS` baris data, baris
     *     ke-`MAX_ROWS + 1` selalu terletak di dalam jendela ini, jadi
     *     pemeriksaan batas di {@see self::readSheet()} pasti terpicu.
     *
     * Satu-satunya kegagalan berjaga (*fail-safe*): kalau pass kedua menemukan
     * baris header yang BERBEDA dari pass pertama (berkas dengan lebih dari
     * 1000 baris judul yang tidak realistis), parser menolak dengan pesan
     * jujur daripada memotong data secara diam-diam.
     *
     * @return array{header: array<int, string>, rows: array<int, array<int, string|null>>, skipped: array<int, int>}
     *
     * @throws RuntimeException bila sheet kosong, header tidak ditemukan, atau
     *                          berkas melebihi batas baris
     */
    private function read(string $path): array
    {
        $probe = $this->load($path, $this->limitFilter(self::HEADER_SEARCH_ROWS));

        try {
            $sheet = $probe->getActiveSheet();
            $highestColumn = $sheet->getHighestDataColumn();

            if ($highestColumn === '') {
                throw new RuntimeException(
                    sprintf('Sheet "%s" kosong — tidak ada satu pun sel berisi data.', $sheet->getTitle()),
                );
            }

            $lastColumn = Coordinate::columnIndexFromString($highestColumn);

            $headerRow = $this->findHeaderRow($sheet, $sheet->getHighestDataRow(), $lastColumn);

            if ($headerRow === null) {
                throw new RuntimeException(
                    sprintf('Sheet "%s" kosong — tidak ada satu pun baris berisi data.', $sheet->getTitle()),
                );
            }
        } finally {
            $probe->disconnectWorksheets();
        }

        $spreadsheet = $this->load($path, $this->limitFilter($headerRow + self::MAX_ROWS + 1));

        try {
            return $this->readSheet($spreadsheet, $headerRow);
        } finally {
            $spreadsheet->disconnectWorksheets();
        }
    }

    /**
     * Filter baca yang hanya memuat baris `1..$maxRow`.
     *
     * Dipakai oleh kedua pass {@see self::read()}. Nilai sel di luar jendela
     * tidak pernah dimuat ke memori.
     */
    private function limitFilter(int $maxRow): IReadFilter
    {
        return new class($maxRow) implements IReadFilter
        {
            public function __construct(private readonly int $maxRow) {}

            public function readCell($columnAddress, $row, $worksheetName = ''): bool
            {
                return $row <= $this->maxRow;
            }
        };
    }

    /**
     * @throws RuntimeException bila berkas bukan `.xlsx` yang bisa dibuka
     */
    private function load(string $path, ?IReadFilter $filter = null): Spreadsheet
    {
        if (! is_file($path) || ! is_readable($path)) {
            throw new RuntimeException('Berkas tidak dapat dibaca.');
        }

        try {
            $reader = IOFactory::createReader(self::READER);

            // Nilai saja, tanpa gaya/tanggal format: memori jauh lebih kecil
            // dan header/data dibaca dari nilai sel, bukan dari formatnya.
            $reader->setReadDataOnly(true);

            if ($filter !== null) {
                $reader->setReadFilter($filter);
            }

            return $reader->load($path);
        } catch (Exception $exception) {
            /*
             * Sengaja `Exception`, bukan `Throwable`.
             *
             * Menangkap `Throwable` di sini berarti capturing `Error` juga —
             * termasuk "class not found" dan salah ketik nama kelas. Itu
             * kesalahan KITA, bukan kesalahan berkas admin, tapi ia akan
             * disamarkan jadi "simpan ulang dari Excel sebagai .xlsx" dan
             * admin akan sia-sia mengikuti petunjuk itu sementara koding kita
             * yang salah tidak pernah terlihat di log.
             *
             * `PhpOffice\PhpSpreadsheet\Exception` extends `\Exception`, jadi
             * kegagalan pustaka yang sebenarnya tetap tertangkap di sini.
             */
            throw new RuntimeException(
                'Berkas Excel tidak dapat dibuka. Berkas .xls yang lawas harus dibuka '
                .'di Excel lalu disimpan ulang sebagai .xlsx — atau ekspor ulang datanya '
                .'sebagai CSV.',
                previous: $exception,
            );
        }
    }

    /**
     * @param  Spreadsheet|null  $spreadsheet
     * @param  int|null  $expectedHeaderRow  nomor baris header dari pass 1
     *                                       ({@see self::read()}); null saat
     *                                       dipanggil tanpa jendela terbatas
     * @return array{header: array<int, string>, rows: array<int, array<int, string|null>>, skipped: array<int, int>}
     *
     * @throws RuntimeException bila sheet kosong, header bergeser dari pass 1,
     *                          atau tidak punya baris data
     */
    private function readSheet(Spreadsheet $spreadsheet, ?int $expectedHeaderRow = null): array
    {
        $sheet = $spreadsheet->getActiveSheet();
        $title = $sheet->getTitle();

        $highestRow = $sheet->getHighestDataRow();
        $highestColumn = $sheet->getHighestDataColumn();

        if ($highestColumn === '') {
            throw new RuntimeException(
                sprintf('Sheet "%s" kosong — tidak ada satu pun sel berisi data.', $title),
            );
        }

        $lastColumn = Coordinate::columnIndexFromString($highestColumn);

        $headerRow = $this->findHeaderRow($sheet, $highestRow, $lastColumn);

        if ($expectedHeaderRow !== null && $headerRow !== $expectedHeaderRow) {
            /*
             * Pass 1 menemukan header di baris X, pass 2 (jendela lebih lebar)
             * menemukannya di baris yang berbeda. Artinya judul di atas header
             * lebih dari `HEADER_SEARCH_ROWS` baris — berkas yang sangat tidak
             * realistis. Menolak dengan pesan jujur lebih baik daripada
             * memotong data secara diam-diam (lihat {@see self::read()}).
             */
            throw new RuntimeException(
                sprintf(
                    'Berkas ini tidak dapat dibaca: baris header tidak ditemukan secara konsisten '
                    .'di 1000 baris pertama sheet "%s". Perbaiki berkasnya agar baris header '
                    .'berada di dekat awal sheet, lalu unggah ulang.',
                    $title,
                ),
            );
        }

        if ($headerRow === null) {
            throw new RuntimeException(
                sprintf('Sheet "%s" kosong — tidak ada satu pun baris berisi data.', $title),
            );
        }

        $header = ImportRow::normalizeHeader($this->rowValues($sheet, $headerRow, $lastColumn));

        if ($header === []) {
            throw new RuntimeException(
                sprintf(
                    'Baris %d di sheet "%s" kosong. Baris header harus berisi nama kolom, '
                    .'misalnya: name, username, role, class_name, email.',
                    $headerRow,
                    $title,
                ),
            );
        }

        $rows = [];
        $skipped = [];

        /*
         * Memindai baris yang dimuat (jendela pass 2 = header + MAX_ROWS + 1),
         * berhenti begitu baris data melewati batas.
         *
         * Kenapa bukan `toArray()` lalu dipotong? Karena membangun array untuk
         * seluruh rentang terpakai membuang memori tanpa guna; yang di atas
         * hanya menyimpan baris yang memang berisi data, lalu keluar begitu
         * batas terlampaui. Baris di luar jendela tidak pernah dimuat oleh
         * {@see self::read()}, jadi berkas yang luar biasa besar hanya
         * membuat permintaan lambat, bukan membuat proses kehabisan memori.
         */
        for ($row = $headerRow + 1; $row <= $highestRow; $row++) {
            $cells = $this->rowValues($sheet, $row, $lastColumn);

            if (ImportRow::isBlank($cells)) {
                $skipped[] = $row;

                continue;
            }

            $rows[$row] = array_values($cells);

            if (count($rows) > self::MAX_ROWS) {
                throw new RuntimeException(
                    'Berkas melebihi batas '.self::MAX_ROWS.' baris data. '
                    .'Pecah menjadi beberapa berkas, lalu impor satu per satu.',
                );
            }
        }

        if ($rows === []) {
            throw new RuntimeException(
                sprintf(
                    'Sheet "%s" hanya punya baris header — tidak ada baris data untuk diimpor.',
                    $title,
                ),
            );
        }

        return ['header' => $header, 'rows' => $rows, 'skipped' => $skipped];
    }

    /**
     * Cari baris header: baris pertama yang **terbaca sebagai daftar nama
     * kolom**, bukan sekadar baris pertama yang tidak kosong.
     *
     * Kenapa bukan yang kedua? Karena berkas spreadsheet yang dibuat manusia
     * hampir selalu punya baris judul di atas header — "DATA SISWA KELAS
     * X-A", nomor revisi, logo. Kalau baris pertama yang tidak kosong langsung
     * dianggap header, baris judul itulah yang jadi header, seluruh baris data
     * dianggap kolom tak dikenal, dan berkas gagal dengan pesan "kolom wajib
     * belum ada" padahal isinya benar dan admin tidak melakukan apa pun yang
     * salah.
     *
     * Kalau tidak ada baris yang terbaca sebagai header, baris pertama yang
     * tidak kosong dikembalikan sebagai tebakan. Itu penting: pesannya
     * ("kolom wajib belum ada di baris header: ...") tetap menunjuk baris yang
     * paling mungkin dimaksud, bukan baris pertama yang kebetulan berisi teks.
     *
     * @return int|null null bila tidak ada baris berisi data sama sekali
     */
    private function findHeaderRow(Worksheet $sheet, int $highestRow, int $lastColumn): ?int
    {
        $fallback = null;

        for ($row = 1; $row <= $highestRow; $row++) {
            $cells = $this->rowValues($sheet, $row, $lastColumn);

            if (ImportRow::isBlank($cells)) {
                continue;
            }

            $fallback ??= $row;

            if ($this->looksLikeHeader($cells)) {
                return $row;
            }
        }

        return $fallback;
    }

    /**
     * Apakah satu baris terbaca sebagai baris header?
     *
     * Ambang dua, bukan satu. Satu baris judul bisa saja mengandung kata yang
     * kebetulan sama dengan nama kolom — "Nama" di A1, atau "DAFTAR NAMA"
     * yang setelah normalisasi masih contient sel persis `nama`. Dengan
     * ambang dua, baris seperti itu tidak salah dipilih sebagai header,
     * sedangkan header yang benar selalu cocok di minimal dua kolom — termasuk
     * header yang tidak lengkap (biasanya salah satu kolom opsional yang
     * hilang), karena itu justru kasus yang paling perlu pesan yang tepat.
     */
    private function looksLikeHeader(array $cells): bool
    {
        $names = ImportRow::normalizeHeader($cells);

        $matches = 0;

        foreach (UserProfileRules::IMPORT_COLUMNS as $column) {
            if (in_array($column, $names, true)) {
                $matches += 1;
            }
        }

        return $matches >= self::MIN_HEADER_MATCHES;
    }

    /**
     * Nilai satu baris sebagai daftar string|null, dari kolom A sampai kolom
     * terakhir yang terpakai.
     *
     * Baris yang pendek tidak dipadatkan: indeks sel harus tetap cocok dengan
     * indeks di `header`, karena `BulkUserImportService` memetakan lewat
     * `array_flip($header)`. Baris yang lebih panjang dipangkas oleh
     * `array_values()` di pemanggil.
     *
     * @return array<int, string|null>
     */
    private function rowValues(Worksheet $sheet, int $row, int $lastColumn): array
    {
        $values = [];

        for ($column = 1; $column <= $lastColumn; $column++) {
            $coordinate = Coordinate::stringFromColumnIndex($column).$row;
            $values[] = $this->stringify($sheet->getCell($coordinate)->getValue());
        }

        return $values;
    }

    /**
     * Ubah nilai sel apa pun menjadi string|null.
     *
     * Semua sel menghasilkan string; nilai yang tidak masuk kategori mana pun
     * (gambar, objek aneh) menjadi null dan diperlakukan sebagai sel kosong —
     * bukan error, karena isi sel seperti itu jelas bukan data akun.
     */
    private function stringify(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        // Teks kaya (rich text) di Excel — harus diambil teksnya, bukan nama
        // kelas objeknya.
        if ($value instanceof RichText) {
            $value = $value->getPlainText();
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('Y-m-d');
        }

        if (is_bool($value)) {
            return $value ? 'TRUE' : 'FALSE';
        }

        if (is_int($value)) {
            return (string) $value;
        }

        if (is_float($value)) {
            /*
             * 24001.0 harus jadi 24001. Selain itu, PHP menampilkan float
             * sebagai 2.4E+4, dan notasi ilmiah tidak akan pernah cocok dengan
             * NIS mana pun.
             */
            if (is_finite($value) && floor($value) === $value && abs($value) < (float) PHP_INT_MAX) {
                return (string) (int) $value;
            }

            $formatted = rtrim(rtrim(number_format($value, 6, '.', ''), '0'), '.');

            return $formatted === '' || $formatted === '-' ? '0' : $formatted;
        }

        if (is_scalar($value)) {
            return (string) $value;
        }

        return null;
    }
}
