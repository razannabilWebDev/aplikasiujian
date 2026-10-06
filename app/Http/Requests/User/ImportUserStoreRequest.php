<?php

declare(strict_types=1);

namespace App\Http\Requests\User;

use App\Contracts\BulkUserParser;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\ValidationException;

/**
 * Validasi saat menyimpan baris impor yang dipilih (tasklist 8.3).
 *
 * Sengaja **tidak ada field data baris** di sini. Formulir hanya boleh
 * mengirim nomor baris yang dicentang; isi baris diambil kembali dari session
 * pratinjau di sisi server (`BulkUserImportService::import()`).
 *
 * Kalau field data ikut diterima di sini, dua hal rusak sekaligus:
 * validasi `unique` akan dijalankan atas nilai yang dikirim klien (jadi bisa
 * ditipu), dan admin bisa mengubah baris yang ditampilkan berbeda dari yang
 * disimpan. Pratinjau yang menampilkan isi berbeda dari yang tersimpan adalah
 * kegagalan yang paling merusak kepercayaan.
 *
 * **Dua bentuk kiriman nomor baris, satu hasil.** Pratinjau yang dipaginasi
 * (tasklist 8.3, perluasan kapasitas) mengirim pilihan lewat satu field
 * `rows_compact` berbentuk rentang (`"2-4,10,12-15"`) — satu variabel POST,
 * jadi jumlah baris yang dipilih tidak lagi dibatasi `max_input_vars` PHP.
 * Halaman yang berjalan tanpa JavaScript tetap mengirim `rows[]` per checkbox
 * halaman aktif. `prepareForValidation()` menggabungkan keduanya menjadi satu
 * larik `rows`, sehingga `BulkUserImportService::import()` tidak perlu tahu
 * bentuk mana yang datang.
 */
class ImportUserStoreRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $compact = $this->input('rows_compact');

        if (! is_string($compact) || trim($compact) === '') {
            // Tidak ada pilihan lintas halaman — hanya checkbox halaman aktif.
            return;
        }

        $expansion = $this->expandCompact(trim($compact));

        if (! $expansion['ok']) {
            throw ValidationException::withMessages([
                'rows_compact' => 'Format pilihan baris tidak dikenal. Muat ulang pratinjau, lalu pilih barisnya lagi.',
            ]);
        }

        if ($expansion['overflow']) {
            throw ValidationException::withMessages([
                'rows_compact' => 'Pilihan melebihi batas '.BulkUserParser::MAX_ROWS.' baris. Pilih ulang barisnya.',
            ]);
        }

        $merged = array_values(array_unique(array_merge(
            array_map('intval', (array) $this->input('rows', [])),
            $expansion['lines'],
        )));

        if ($merged === []) {
            throw ValidationException::withMessages([
                'rows_compact' => 'Pilihan baris tidak dikenal. Muat ulang pratinjau, lalu pilih barisnya lagi.',
            ]);
        }

        if (count($merged) > BulkUserParser::MAX_ROWS) {
            throw ValidationException::withMessages([
                'rows_compact' => 'Pilihan melebihi batas '.BulkUserParser::MAX_ROWS.' baris. Pilih ulang barisnya.',
            ]);
        }

        $this->merge(['rows' => $merged]);
        $this->request->remove('rows_compact');
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'rows' => ['required', 'array', 'min:1', 'max:'.BulkUserParser::MAX_ROWS],
            'rows.*' => ['required', 'integer', 'min:2'],
            // `max` di sini menjaga penyerang yang mengirim `rows_compact`
            // sepanjang apa pun (bukan ekspansinya): satu field tetap satu
            // variabel POST, tapi string raksasa tetap harus ditolak.
            'rows_compact' => ['nullable', 'string', 'max:100000'],
            // Satu kata sandi awal untuk seluruh impor, bukan per baris.
            'password' => ['required', 'string', 'min:6'],
        ];
    }

    /**
     * `rows_compact` dilepas di {@see prepareForValidation()}, jadi
     * `validated()` tidak pernah memuatnya.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'rows.required' => 'Pilih minimal satu baris yang valid untuk disimpan.',
            'rows.array' => 'Pilihan baris tidak valid.',
            'rows.min' => 'Pilih minimal satu baris yang valid untuk disimpan.',
            'rows.max' => 'Pilihan melebihi batas '.BulkUserParser::MAX_ROWS.' baris.',
            'rows.*.integer' => 'Nomor baris tidak valid.',
            'rows.*.min' => 'Nomor baris tidak valid.',
            'password.required' => 'Tentukan kata sandi awal untuk akun yang diimpor.',
            'password.min' => 'Kata sandi awal minimal 6 karakter.',
        ];
    }

    /**
     * Ubah string rentang `"2-4,10,12-15"` menjadi daftar nomor baris.
     *
     * Return `['ok' => bool, 'overflow' => bool, 'lines' => array<int, int>]`.
     * `ok = false` berarti formatnya bukan rentang yang dikenal (`"2-a"`,
     * `"1-5"` karena baris data dimulai dari 2, `"4-2"`, kosong di tengah).
     * `overflow = true` berarti formatnya sah tapi jumlahnya melewati
     * {@see BulkUserParser::MAX_ROWS} — dibedakan dari `ok = false` supaya
     * pesannya bisa menunjuk penyebab yang benar.
     *
     * Ekspansi berhenti lebih dulu begitu lewat batas, jadi string
     * `"1-1000000000"` tidak pernah mengalokasikan satu miliar entri.
     *
     * @return array{ok: bool, overflow: bool, lines: array<int, int>}
     */
    private function expandCompact(string $compact): array
    {
        if (! preg_match('/^\d+(?:-\d+)?(?:,\d+(?:-\d+)?)*$/', $compact)) {
            return ['ok' => false, 'overflow' => false, 'lines' => []];
        }

        $lines = [];

        foreach (explode(',', $compact) as $part) {
            if (str_contains($part, '-')) {
                [$start, $end] = array_map('intval', explode('-', $part, 2));

                if ($start < 2 || $end < $start) {
                    return ['ok' => false, 'overflow' => false, 'lines' => []];
                }

                for ($line = $start; $line <= $end; $line++) {
                    $lines[] = $line;

                    if (count($lines) > BulkUserParser::MAX_ROWS) {
                        return ['ok' => true, 'overflow' => true, 'lines' => []];
                    }
                }
            } else {
                $line = (int) $part;

                if ($line < 2) {
                    return ['ok' => false, 'overflow' => false, 'lines' => []];
                }

                $lines[] = $line;

                if (count($lines) > BulkUserParser::MAX_ROWS) {
                    return ['ok' => true, 'overflow' => true, 'lines' => []];
                }
            }
        }

        return ['ok' => true, 'overflow' => false, 'lines' => $lines];
    }
}
