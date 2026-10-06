<?php

declare(strict_types=1);

namespace App\Services;

use App\Models\Subject;
use App\Support\SubjectCode;

/**
 * Logika bisnis CRUD Mata Pelajaran (PRD § 2H, item 8.5) — Controller tipis.
 *
 * Aturan yang hidup di sini:
 *
 *  - `code` SELALU dinormalisasi (huruf besar + trim) lewat `SubjectCode`,
 *    konsisten dengan validasi di Form Request.
 *  - Mata pelajaran yang sudah dipakai `questions` atau `exams` **tidak
 *    dihapus diam-diam**. Penghapusan hanya boleh saat benar-benar belum
 *    terpakai; selain itu controller menolak lewat `SubjectPolicy::delete`.
 *    Subject sengaja TIDAK memakai soft delete: kolom status akan membuat
 *    dropdown ("buat ujian"/"buat soal") ikut menawarkan mapel nonaktif
 *    kecuali semua query diubah — dan query itu tersebar di bank soal,
 *    impor, dan kelola ujian.
 */
final class SubjectService
{
    /**
     * Tambah mata pelajaran baru.
     *
     * @param  array<string, mixed>  $validated
     */
    public function create(array $validated): Subject
    {
        return Subject::query()->create([
            'name' => trim((string) $validated['name']),
            'code' => SubjectCode::normalize($validated['code'] ?? ''),
            'description' => $this->nullableString($validated['description'] ?? null),
        ]);
    }

    /**
     * Perbarui mata pelajaran.
     *
     * @param  array<string, mixed>  $validated
     */
    public function update(Subject $subject, array $validated): Subject
    {
        $subject->update([
            'name' => trim((string) $validated['name']),
            'code' => SubjectCode::normalize($validated['code'] ?? ''),
            'description' => $this->nullableString($validated['description'] ?? null),
        ]);

        return $subject;
    }

    /**
     * Hapus mata pelajaran. Pemanggil WAJIB sudah lolos `SubjectPolicy::delete`
     * yang menolak mapel terpakai, jadi tidak ada baris `questions`/`exams`
     * yang tertinggal menunjuk ke id yang hilang.
     */
    public function delete(Subject $subject): void
    {
        $subject->delete();
    }

    private function nullableString(mixed $value): ?string
    {
        $value = is_string($value) ? trim($value) : null;

        return $value === '' ? null : $value;
    }
}
