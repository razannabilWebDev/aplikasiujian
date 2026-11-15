<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\QuestionType;
use App\Http\Requests\Question\StoreQuestionRequest;
use App\Http\Requests\Question\UpdateQuestionRequest;
use App\Models\Question;
use App\Models\QuestionBatch;
use App\Models\Subject;
use App\Services\ClassTagService;
use App\Services\QuestionBankService;
use App\Support\ClassLabel;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Bank Soal (PRD § 2D). Akses: Admin & Guru (role middleware di routes),
 * kepemilikan dijaga QuestionPolicy (guru hanya soal miliknya sendiri).
 */
class QuestionController extends Controller
{
    public function __construct(
        private readonly QuestionBankService $questions,
        private readonly ClassTagService $classTags,
    ) {}

    /**
     * Daftar soal + filter (kata kunci, mata pelajaran, kategori, kelas).
     *
     * Sejak revisi Bank Soal, tabel dikelompokkan per MATA PELAJARAN:
     * satu baris = satu mapel, lalu panel di bawahnya memuat soal-soal
     * mapel tersebut (bisa langsung diedit tanpa pindah halaman).
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        // Flash agar helper old() mengembalikan nilai filter setelah submit
        // form GET (x-input dan <select> merender nilainya lewat old()).
        $request->flash();

        /*
         * Satu closure filter dipakai tiga kali — daftar mapel, hitungan
         * total/PG/uraian, dan daftar soal di dalam panel — supaya angka di
         * baris mapel tidak pernah berbeda dari jumlah kartu soal yang
         * terlihat saat panel dibuka.
         */
        $filter = function (Builder $query) use ($user, $request): Builder {
            return $query
                ->when(
                    $user->isGuru(),
                    fn (Builder $scoped) => $scoped->where('created_by', $user->id),
                )
                ->when(
                    $request->filled('subject') && is_numeric($request->query('subject')),
                    fn (Builder $scoped) => $scoped->ofSubject((int) $request->query('subject')),
                )
                ->when(
                    $request->filled('category'),
                    fn (Builder $scoped) => $scoped->where('category', (string) $request->query('category')),
                )
                ->when(
                    $request->filled('class'),
                    fn (Builder $scoped) => $this->classTags->filterQuestions($scoped, $request->query('class')),
                )
                ->search((string) $request->query('q'));
        };

        $subjectGroups = Subject::query()
            ->whereHas('questions', $filter)
            ->withCount(['questions' => $filter])
            ->withCount([
                'questions as multiple_choice_count' => fn (Builder $query): Builder => $filter($query)
                    ->where('type', QuestionType::MultipleChoice->value),
                'questions as essay_count' => fn (Builder $query): Builder => $filter($query)
                    ->where('type', QuestionType::Essay->value),
            ])
            ->orderBy('name')
            ->paginate(10)
            ->withQueryString();

        /*
         * Semua soal untuk mapel di halaman ini dimuat dalam SATU query lalu
         * dikelompokkan di PHP (bukan satu query per mapel). Badge kelas dan
         * grup impornya ikut eager-load supaya tidak ada query per baris —
         * angka ini dikunci `QuestionClassTagTest`.
         */
        $questionsBySubject = Question::query()
            ->with(['classTags', 'batch'])
            ->whereIn('subject_id', $subjectGroups->pluck('id'))
            ->tap($filter)
            ->orderBy('id')
            ->get()
            ->groupBy('subject_id');

        /*
         * Grup impor per mapel (PRD § 2C/2D) — header "folder import" di
         * dalam panel. Diambil sekali per mapel dengan `withCount` berisi
         * subselect `whereHas('exams')`: guard hapus grup di header
         * (`QuestionBatchPolicy::delete` → `hasUsage()`) tidak menembak satu
         * query `exists` per grup. Grup diurutkan terbaru dulu.
         */
        $batchesBySubject = QuestionBatch::query()
            ->withCount(['questions as used_questions_count' => fn (Builder $query): Builder => $query->whereHas('exams')])
            ->whereIn('subject_id', $subjectGroups->pluck('id'))
            ->latestFirst()
            ->get()
            ->groupBy('subject_id');

        $subjects = Subject::query()->orderBy('name')->get();

        $categories = Question::query()
            ->when(
                $user->isGuru(),
                fn ($query) => $query->where('created_by', $user->id),
            )
            ->whereNotNull('category')
            ->distinct()
            ->orderBy('category')
            ->pluck('category');

        return view('questions.index', [
            'subjectGroups' => $subjectGroups,
            'questionsBySubject' => $questionsBySubject,
            'batchesBySubject' => $batchesBySubject,
            'totalQuestions' => Question::query()->tap($filter)->count(),
            'subjects' => $subjects,
            'categories' => $categories,
            'classLabels' => $this->classTags->knownLabels(),
        ]);
    }

    /**
     * Form tambah soal.
     */
    public function create(): View
    {
        $this->authorize('create', Question::class);

        return $this->form(null);
    }

    /**
     * Simpan soal baru.
     */
    public function store(StoreQuestionRequest $request): RedirectResponse
    {
        $this->authorize('create', Question::class);

        $this->questions->create(
            $request->validated(),
            (int) $request->user()->id,
            $request->file('image'),
        );

        return redirect()
            ->route('questions.index')
            ->with('success', 'Soal berhasil ditambahkan ke Bank Soal.');
    }

    /**
     * Form ubah soal.
     */
    public function edit(Question $question): View
    {
        $this->authorize('update', $question);

        return $this->form($question);
    }

    /**
     * Simpan perubahan soal.
     *
     * Dipakai dua jalur yang sama-sama divalidasi UpdateQuestionRequest:
     *  - submit normal dari halaman Ubah / form inline tanpa JS → redirect;
     *  - AJAX dari form inline → JSON berisi ringkasan baru supaya kartu
     *    soal bisa diperbarui tanpa reload dan tanpa menutup form lain.
     */
    public function update(UpdateQuestionRequest $request, Question $question): RedirectResponse|JsonResponse
    {
        $this->authorize('update', $question);

        $this->questions->update(
            $question,
            $request->validated(),
            $request->file('image'),
        );

        if ($request->expectsJson()) {
            $question->refresh()->load(['classTags', 'subject']);

            return response()->json([
                'message' => 'Soal berhasil diperbarui.',
                // Dirender server-side dari partial yang sama dengan daftar,
                // jadi format badge/kelas di DOM tidak pernah berbeda dari
                // hasil reload.
                'summary_html' => view('questions.partials.question-summary', [
                    'question' => $question,
                ])->render(),
            ]);
        }

        return redirect()
            ->route('questions.index')
            ->with('success', 'Soal berhasil diperbarui.');
    }

    /**
     * Form ubah cepat untuk panel Bank Soal (dimuat lazy oleh
     * `resources/js/questions/index.js`).
     *
     * Field mapel sengaja read-only: soal dikelompokkan per mapel, jadi
     * memindahkannya dari panel akan membuat baris dan hitungan di halaman
     * tidak lagi cocok dengan isi panel. Pindah mapel tetap bisa lewat
     * halaman Ubah penuh.
     */
    public function inlineForm(Question $question): View
    {
        $this->authorize('update', $question);

        $question->loadMissing(['classTags', 'subject']);

        return view('questions.inline-form', [
            'question' => $question,
            // Label milik soal ini ikut dimasukkan supaya kelas yang hanya
            // dipakai satu soal tetap bisa dibatalkan centangnya.
            'classLabels' => ClassLabel::merge(
                $this->classTags->knownLabels(),
                $question->classTags->pluck('class_name')->all(),
            ),
            'selectedClasses' => $this->classTags->labelsOf($question),
        ]);
    }

    /**
     * Hapus soal (soft delete).
     */
    public function destroy(Question $question): RedirectResponse
    {
        $this->authorize('delete', $question);

        $this->questions->delete($question);

        return redirect()
            ->route('questions.index')
            ->with('success', 'Soal dihapus.');
    }

    /**
     * Hapus SATU GRUP impor sekaligus (PRD § 2C/2D).
     *
     * Policy `delete` menolak guru lain DAN grup yang masih berisi soal
     * terpasang di ujian (403, sama seperti hapus mapel terpakai) — tombol
     * di UI juga sudah disembunyikan `@can` untuk grup itu. Logika hapus
     * hidup di service; di sini cukup otorisasi + delegasi.
     */
    public function destroyBatch(QuestionBatch $batch): RedirectResponse
    {
        $this->authorize('delete', $batch);

        $this->questions->deleteBatch($batch);

        return redirect()
            ->route('questions.index')
            ->with('success', 'Grup impor dihapus beserta seluruh soalnya.');
    }

    /**
     * Data bersama untuk form tambah/ubah.
     */
    private function form(?Question $question): View
    {
        return view('questions.form', [
            'question' => $question,
            'subjects' => Subject::query()->orderBy('name')->get(),
            // Daftar label yang sudah dikenal. Label milik soal yang sedang
            // diedit ikut dimasukkan supaya kelas yang hanya dipakai satu
            // soal itu tetap bisa dibatalkan centangnya.
            'classLabels' => ClassLabel::merge(
                $this->classTags->knownLabels(),
                $question?->classTags->pluck('class_name')->all() ?? [],
            ),
            'selectedClasses' => $question === null
                ? []
                : $this->classTags->labelsOf($question->load('classTags')),
        ]);
    }
}
