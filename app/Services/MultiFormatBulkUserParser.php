<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\BulkUserParser;
use RuntimeException;

/**
 * Parser multi-format untuk impor massal pengguna (tasklist 8.3, Tahap 2).
 *
 * **Satu kelas, banyak format.** Daripada memperbarui `CsvUserParser`, Form
 * Request, Service, dan Controller tiap kali menambah format baru, semua kode
 * di atas bertumpu pada {@see BulkUserParser} yang sama. Kelas ini hanya
 * bertugas memilih parser yang tepat berdasarkan ekstensi berkas yang
 * diunggah — bukan membaca isi berkas itu sendiri.
 *
 * **Ekstensi dari mana?** Berkas upload di server tidak punya ekstensi di
 * nama temp-nya (`/tmp/php1234`), sehingga kita TIDAK boleh bergantung pada
 * path. Kita terpaksa mengandalkan ekstensi asli (`originalExtension`) yang
 * dikirim oleh klien dan sudah divalidasi oleh `ImportUserParseRequest`.
 * Validasi `mimes` di Form Request memastikan ekstensi yang diterima memang
 * berada dalam daftar {@see extensions()}.
 */
final class MultiFormatBulkUserParser implements BulkUserParser
{
    /**
     * @param  array<BulkUserParser>  $parsers
     */
    public function __construct(private readonly array $parsers) {}

    /**
     * @return array<string>
     */
    public function extensions(): array
    {
        $extensions = [];

        foreach ($this->parsers as $parser) {
            foreach ($parser->extensions() as $extension) {
                $extensions[] = mb_strtolower(trim($extension));
            }
        }

        $extensions = array_values(array_unique($extensions));
        sort($extensions);

        return $extensions;
    }

    /**
     * @return array{header: array<int, string>, rows: array<int, array<int, string|null>>, skipped: array<int, int>}
     *
     * @throws RuntimeException
     */
    public function parse(string $path, ?string $originalExtension = null): array
    {
        $extension = $this->resolveExtension($path, $originalExtension);

        foreach ($this->parsers as $parser) {
            $supported = array_map(
                static fn (string $ext): string => mb_strtolower(trim($ext)),
                $parser->extensions(),
            );

            if (in_array($extension, $supported, true)) {
                return $parser->parse($path, $originalExtension);
            }
        }

        throw new RuntimeException(
            'Berkas tidak dapat dibaca: format '.$extension.' tidak didukung. '
            .'Pilih berkas yang sesuai dengan format yang diizinkan.'
        );
    }

    private function resolveExtension(string $path, ?string $originalExtension = null): string
    {
        $extension = null;

        if ($originalExtension !== null && $originalExtension !== '') {
            $extension = mb_strtolower(ltrim(trim($originalExtension), '.'));
        }

        if (($extension === null || $extension === '') && $path !== '') {
            $extension = mb_strtolower(pathinfo($path, PATHINFO_EXTENSION));
        }

        if ($extension === null || $extension === '') {
            throw new RuntimeException('Berkas tidak memiliki ekstensi yang dikenal.');
        }

        return $extension;
    }
}
