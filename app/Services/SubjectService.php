<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\UserRole;
use App\Models\Subject;
use App\Models\User;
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
 *  - Guru pengampu (PRD § 4H) disinkronkan lewat pivot `teacher_subjects`;
 *    penetapannya hanya Admin. Pivot hanya membuka jalur "salin ujian
 *    se-mapel" (`ExamPolicy::duplicate`), bukan hak kelola data guru lain.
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
        $subject = Subject::query()->create([
            'name' => trim((string) $validated['name']),
            'code' => SubjectCode::normalize($validated['code'] ?? ''),
            'description' => $this->nullableString($validated['description'] ?? null),
        ]);

        $this->syncTeachers($subject, $validated['teacher_ids'] ?? null);

        return $subject;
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

        $this->syncTeachers($subject, $validated['teacher_ids'] ?? null);

        return $subject;
    }

    /**
     * Sinkronkan guru pengampu mapel (PRD § 4H).
     *
     * `null` (field tidak dikirim) = tidak menyentuh pivot sama sekali —
     * penting supaya pemanggil yang hanya mengubah nama/kode tidak ikut
     * melepas penetapan yang sudah ada. Array (boleh kosong) = daftar
     * pengampu final; kosong berarti melepas semua.
     *
     * Keamanan divalidasi dua lapis: Form Request menolak ID bukan guru/
     * nonaktif, dan di sini daftar disaring LAGI sebelum masuk pivot
     * (defense in depth — klien nakal tidak pernah dipercaya).
     *
     * @param  mixed  $teacherIds  array<int, int>|null
     */
    private function syncTeachers(Subject $subject, mixed $teacherIds): void
    {
        if (! is_array($teacherIds)) {
            return;
        }

        $ids = User::query()
            ->whereKey(array_values(array_filter(
                array_map('intval', $teacherIds),
                static fn (int $id): bool => $id > 0,
            )))
            ->where('role', UserRole::Guru)
            ->where('is_active', true)
            ->pluck('id')
            ->all();

        $subject->teachers()->sync($ids);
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
