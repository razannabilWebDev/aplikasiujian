<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\ExamStatus;
use App\Http\Requests\Exam\StoreExamRequest;
use App\Http\Requests\Exam\UpdateExamRequest;
use App\Models\Exam;
use App\Models\Question;
use App\Models\Subject;
use App\Services\ClassTagService;
use App\Services\ExamManagementService;
use App\Support\ClassLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kelola Ujian (PRD § 2E). Akses: Admin & Guru (role middleware di routes),
 * kepemilikan dijaga ExamPolicy (guru hanya ujian buatannya sendiri).
 */
class ExamController extends Controller
{
    public function __construct(
        private readonly ExamManagementService $exams,
        private readonly ClassTagService $classTags,
    ) {}

    /**
     * Daftar ujian + filter (status efektif, mata pelajaran, kelas tujuan).
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        // Flash agar helper old() mengembalikan nilai filter setelah submit
        // form GET (x-input dan <select> merender nilainya lewat old()).
        $request->flash();

        $exams = Exam::query()
            ->with('subject:id,name')
            // Badge kelas tujuan dirender per baris tabel daftar ujian.
            ->with('classTags')
            ->withCount(['questions', 'sessions'])
            // `ExamPolicy::delete()` dijalankan per baris oleh
            // `@can('delete', $exam)`. Tanpa ini tiap baris menembak satu
            // query `exists` ke `exam_sessions`. `withExists()` menjawabnya
            // sebagai subselect di SQL: nol query tambahan, dan nol baris
            // tambahan (beda dengan `with('sessions')` yang akan menarik
            // seluruh sesi). `sessions_count` di `withCount()` tetap
            // dipakai untuk angka pada tabel.
            ->withExists(['sessions as has_sessions'])
            ->when(
                $user->isGuru(),
                fn ($query) => $query->where('created_by', $user->id),
            )
            ->when(
                $request->filled('subject') && is_numeric($request->query('subject')),
                fn ($query) => $query->where('subject_id', (int) $request->query('subject')),
            )
            ->when(
                $request->filled('status'),
                fn ($query) => $this->applyStatusFilter($query, (string) $request->query('status')),
            )
            ->when(
                $request->filled('class'),
                fn ($query) => $this->classTags->filterExams($query, $request->query('class')),
            )
            ->orderByDesc('start_time')
            ->paginate(15)
            ->withQueryString();

        return view('exams.index', [
            'exams' => $exams,
            'subjects' => Subject::query()->orderBy('name')->get(),
            'classLabels' => $this->classTags->knownLabels(),
        ]);
    }

    /**
     * Form tambah ujian.
     */
    public function create(): View
    {
        $this->authorize('create', Exam::class);

        return $this->form(null);
    }

    /**
     * Simpan ujian baru (token PIN dibuat otomatis).
     */
    public function store(StoreExamRequest $request): RedirectResponse
    {
        $this->authorize('create', Exam::class);

        $this->exams->create($request->validated(), (int) $request->user()->id);

        return redirect()
            ->route('exams.index')
            ->with('success', 'Ujian berhasil dibuat. Bagikan token PIN kepada siswa.');
    }

    /**
     * Form ubah ujian.
     */
    public function edit(Exam $exam): View
    {
        $this->authorize('update', $exam);

        return $this->form($exam);
    }

    /**
     * Simpan perubahan ujian (jadwal/soal terkunci saat sudah berjalan).
     */
    public function update(UpdateExamRequest $request, Exam $exam): RedirectResponse
    {
        $this->authorize('update', $exam);

        $this->exams->update($exam, $request->validated());

        return redirect()
            ->route('exams.index')
            ->with('success', 'Ujian berhasil diperbarui.');
    }

    /**
     * Hapus ujian. ExamPolicy melarang menghapus ujian yang sudah punya sesi.
     */
    public function destroy(Exam $exam): RedirectResponse
    {
        $this->authorize('delete', $exam);

        $exam->delete();

        return redirect()
            ->route('exams.index')
            ->with('success', 'Ujian dihapus.');
    }

    /**
     * Data bersama untuk form tambah/ubah.
     */
    private function form(?Exam $exam): View
    {
        $user = auth()->user();

        $questions = Question::query()
            ->with('subject:id,name')
            // Badge kelas ikut tampil di pemilih soal supaya guru bisa
            // memilih paket yang relevan. Tanpa eager load, 500 baris di
            // pemilih berarti 500 query tambahan.
            ->with('classTags')
            ->when(
                $user->isGuru(),
                fn ($query) => $query->where('created_by', $user->id),
            )
            ->orderByDesc('id')
            ->limit(500)
            ->get();

        return view('exams.form', [
            'exam' => $exam,
            'subjects' => Subject::query()->orderBy('name')->get(),
            'questions' => $questions,
            // Ujian yang sudah berjalan hanya bisa diubah judul/deskripsinya.
            'locked' => $exam !== null && $exam->hasSessions(),
            // Sama seperti di form Bank Soal: label milik ujian yang sedang
            // diedit ikut dimasukkan supaya bisa dibatalkan centangnya.
            'classLabels' => ClassLabel::merge(
                $this->classTags->knownLabels(),
                $exam?->classTags->pluck('class_name')->all() ?? [],
            ),
            'selectedClasses' => $exam === null
                ? []
                : $this->classTags->labelsOf($exam->load('classTags')),
        ]);
    }

    /**
     * Filter status memakai jadwal (sumber kebenaran), bukan kolom `status`
     * yang bisa basi — lihat ExamStatus::fromSchedule().
     *
     * @param  Builder<Exam>  $query
     * @return Builder<Exam>
     */
    private function applyStatusFilter(Builder $query, string $status): Builder
    {
        return match ($status) {
            ExamStatus::Scheduled->value => $query->where('start_time', '>', now()),
            ExamStatus::Ongoing->value => $query
                ->where('start_time', '<=', now())
                ->where('end_time', '>=', now()),
            ExamStatus::Finished->value => $query->where('end_time', '<', now()),
            default => $query,
        };
    }
}
