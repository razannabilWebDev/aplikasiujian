<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\Subject\StoreSubjectRequest;
use App\Http\Requests\Subject\UpdateSubjectRequest;
use App\Models\Subject;
use App\Models\User;
use App\Services\SubjectService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kelola Mata Pelajaran (tasklist 8.5). Akses: Admin saja (middleware
 * `role:admin` di routes + SubjectPolicy). Guru & siswa tidak pernah sampai
 * ke sini — mapel untuk keduanya hanya muncul sebagai pilihan dropdown di
 * Bank Soal & Kelola Ujian, yang mengisi daftarnya sendiri.
 *
 * Menghapus mapel hanya mungkin kalau belum dipakai soal/ujian
 * (`SubjectPolicy::delete`); kalau sudah terpakai, tombolnya tidak dirender
 * dan kolom "Pakai" menjelaskan kenapa.
 */
class SubjectController extends Controller
{
    public function __construct(private readonly SubjectService $subjects) {}

    /**
     * Daftar mata pelajaran + pencarian (nama/kode).
     */
    public function index(Request $request): View
    {
        // Flash agar helper old() mengembalikan nilai pencarian setelah
        // submit form GET (x-input merender nilainya lewat old()).
        $request->flash();

        $search = trim((string) $request->query('q', ''));

        $subjects = Subject::query()
            ->when($search !== '', fn (Builder $query) => $query->search($search))
            // Jumlah soal & ujian per baris. Dipakai `withCount` (subselect
            // di SQL) supaya 15 baris tidak menembak 30 query `count()`
            // — dan angka itu juga menentukan boleh/tidaknya mapel dihapus.
            // `teachers_count` ikut: angka pengampu per mapel di kolom
            // "Pengampu", tetap satu query (PRD § 4H).
            ->withCount(['questions', 'exams', 'teachers'])
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        // Jumlah mapel yang terpakai dihitung dari SELURUH data (bukan hasil
        // filter) supaya kartu ringkasan tidak berubah saat admin mengetik.
        $summary = [
            'total' => Subject::query()->count(),
            'used' => Subject::query()
                ->where(function (Builder $query): void {
                    $query->whereHas('questions')->orWhereHas('exams');
                })
                ->count(),
        ];

        return view('subjects.index', [
            'subjects' => $subjects,
            'summary' => $summary,
        ]);
    }

    /**
     * Form tambah mata pelajaran.
     */
    public function create(): View
    {
        $this->authorize('create', Subject::class);

        return $this->form(null);
    }

    /**
     * Simpan mata pelajaran baru.
     */
    public function store(StoreSubjectRequest $request): RedirectResponse
    {
        $this->authorize('create', Subject::class);

        $subject = $this->subjects->create($request->validated());

        return redirect()
            ->route('subjects.index')
            ->with('success', "Mata pelajaran {$subject->name} berhasil ditambahkan.");
    }

    /**
     * Form ubah mata pelajaran.
     */
    public function edit(Subject $subject): View
    {
        $this->authorize('update', $subject);

        return $this->form($subject);
    }

    /**
     * Simpan perubahan mata pelajaran.
     */
    public function update(UpdateSubjectRequest $request, Subject $subject): RedirectResponse
    {
        $this->authorize('update', $subject);

        $this->subjects->update($subject, $request->validated());

        return redirect()
            ->route('subjects.index')
            ->with('success', 'Mata pelajaran berhasil diperbarui.');
    }

    /**
     * Hapus mata pelajaran yang belum dipakai soal/ujian.
     */
    public function destroy(Subject $subject): RedirectResponse
    {
        $this->authorize('delete', $subject);

        $name = $subject->name;

        $this->subjects->delete($subject);

        return redirect()
            ->route('subjects.index')
            ->with('success', "Mata pelajaran {$name} dihapus.");
    }

    /**
     * Data bersama untuk form tambah/ubah.
     */
    private function form(?Subject $subject): View
    {
        /*
         * Guru pengampu (PRD § 4H): daftar pilihan = guru AKTIF saja
         * (guru nonaktif tidak boleh di-assign ulang), terurut nama supaya
         * daftar checkbox stabil. Setelah validasi gagal, old() menang atas
         * data tersimpan supaya centang yang barusan dipilih tidak hilang.
         */
        $teachers = User::query()
            ->where('role', UserRole::Guru)
            ->where('is_active', true)
            ->orderBy('name')
            ->get(['id', 'name']);

        $assignedTeacherIds = $subject === null
            ? []
            : $subject->teachers()->pluck('users.id')->all();

        return view('subjects.form', [
            'subject' => $subject,
            'teachers' => $teachers,
            'assignedTeacherIds' => $assignedTeacherIds,
        ]);
    }
}
