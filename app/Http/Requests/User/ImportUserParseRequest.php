<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Contracts\BulkUserParser;
use App\Services\BulkUserImportService;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Validasi unggah berkas untuk impor massal pengguna (tasklist 8.3).
 *
 * **Hanya bentuk file yang dicek di sini.** Isi berkas dibaca oleh
 * {@see BulkUserImportService} yang mengembalikan pesan per kolom
 * dan per baris — pola yang sama seperti impor soal dari Word (2C).
 * Menumpuk validasi isi berkas di Form Request akan memaksa satu pesan error
 * untuk 500 baris, dan baris yang benar tidak akan pernah terlihat.
 *
 * Ekstensi yang diterima diambil dari parser yang terikat di container, bukan
 * ditulis ulang di sini: `mimes` yang berbeda dari parser yang dipakai berarti
 * berkas ditolak padahal bisa dibaca — atau sebaliknya, berkas yang tidak bisa
 * dibaca lolos ke parser lalu gagal dengan pesan teknis.
 */
class ImportUserParseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'file' => [
                'required',
                'file',
                'mimes:'.implode(',', $this->parserExtensions()),
                'max:'.$this->maxKilobytes(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        $accepted = strtoupper(implode(', ', array_map(
            fn (string $extension): string => '.'.$extension,
            $this->parserExtensions(),
        )));

        return [
            'file.required' => 'Pilih berkas terlebih dahulu.',
            'file.file' => 'Berkas tidak valid.',
            'file.mimes' => 'Berkas harus berformat '.$accepted.' agar bisa dibaca.',
            'file.max' => 'Ukuran berkas maksimal '.($this->maxKilobytes() / 1024).' MB.',
        ];
    }

    /**
     * Parser aktif, diambil dari container supaya selalu sama dengan yang
     * dipakai `BulkUserImportService`.
     *
     * @return array<int, string>
     */
    private function parserExtensions(): array
    {
        return app(BulkUserParser::class)->extensions();
    }

    private function maxKilobytes(): int
    {
        return BulkUserParser::MAX_KILOBYTES;
    }
}
