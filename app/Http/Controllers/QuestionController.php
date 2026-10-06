<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Question\StoreQuestionRequest;
use App\Http\Requests\Question\UpdateQuestionRequest;
use App\Models\Question;
use App\Models\Subject;
use App\Services\ClassTagService;
use App\Services\QuestionBankService;
use App\Support\ClassLabel;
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
     */
    public function index(Request $request): View
    {
        $user = $request->user();

        // Flash agar helper old() mengembalikan nilai filter setelah submit
        // form GET (x-input dan <select> merender nilainya lewat old()).
        $request->flash();

        $questions = Question::query()
            ->with('subject')
            // Badge kelas dirender per baris. Tanpa eager load, 15 baris
            // pada satu halaman berarti 15 query tambahan.
            ->with('classTags')
            ->when(
                $user->isGuru(),
                fn ($query) => $query->where('created_by', $user->id),
            )
            ->when(
                $request->filled('subject') && is_numeric($request->query('subject')),
                fn ($query) => $query->ofSubject((int) $request->query('subject')),
            )
            ->when(
                $request->filled('category'),
                fn ($query) => $query->where('category', (string) $request->query('category')),
            )
            ->when(
                $request->filled('class'),
                fn ($query) => $this->classTags->filterQuestions($query, $request->query('class')),
            )
            ->search((string) $request->query('q'))
            ->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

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
            'questions' => $questions,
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
     */
    public function update(UpdateQuestionRequest $request, Question $question): RedirectResponse
    {
        $this->authorize('update', $question);

        $this->questions->update(
            $question,
            $request->validated(),
            $request->file('image'),
        );

        return redirect()
            ->route('questions.index')
            ->with('success', 'Soal berhasil diperbarui.');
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
