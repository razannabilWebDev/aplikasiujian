<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Http\Requests\Question\ImportParseRequest;
use App\Http\Requests\Question\ImportStoreRequest;
use App\Models\Question;
use App\Models\QuestionBatch;
use App\Models\Subject;
use App\Services\QuestionBankService;
use App\Services\WordQuestionParser;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\View\View;
use PhpOffice\PhpWord\IOFactory;
use RuntimeException;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/**
 * Import Soal dari Word (.docx) — PRD § 2C + tasklist 6.7 (pratinjau) dan
 * 9.2 (sanitasi via WordQuestionParser → HtmlSanitizer).
 *
 * Alur: unggah (create) → parse (hasil tersimpan di session) → pratinjau +
 * edit per butir (preview) → simpan ke Bank Soal (store). Template baku
 * tersedia lewat rute `template`.
 */
class QuestionImportController extends Controller
{
    /**
     * Kunci session yang menampung hasil ekstraksi antar request.
     */
    private const SESSION_KEY = 'questions.import.preview';

    public function __construct(
        private readonly WordQuestionParser $parser,
        private readonly QuestionBankService $questions,
    ) {}

    /**
     * Form unggah + unduh template baku.
     */
    public function create(Request $request): View
    {
        $this->authorize('create', Question::class);

        // Halaman itu sendiri di-refresh (mis. validation error) → jaga nilai.
        $preselectSubject = (int) ($request->query('subject')
            ?? $request->old('subject_id')
            ?? 0);

        return view('questions.import', [
            'subjects' => Subject::query()->orderBy('name')->get(),
            'preselectSubject' => $preselectSubject,
        ]);
    }

    /**
     * Baca & ekstrak soal dari dokumen, simpan ke session, arahkan ke
     * pratinjau. Kesalahan format dikembalikan sebagai error per-field.
     */
    public function parse(ImportParseRequest $request): RedirectResponse
    {
        $this->authorize('create', Question::class);

        $file = $request->file('file');

        try {
            $questions = $this->parser->parse((string) $file->getRealPath());
        } catch (RuntimeException $exception) {
            return back()
                ->withInput()
                ->withErrors(['file' => $exception->getMessage()]);
        } catch (\Throwable $throwable) {
            return back()
                ->withInput()
                ->withErrors(['file' => 'Dokumen tidak dapat dibaca sebagai file Word (.docx) yang valid.']);
        }

        if ($questions === []) {
            return back()
                ->withInput()
                ->withErrors(['file' => 'Tidak ada soal yang terdeteksi. Pastikan setiap soal diawali nomor (mis. "1.", "1)", "Soal 1.", "No. 1", atau daftar otomatis Word) dan opsi memakai huruf A–E (boleh juga daftar huruf otomatis Word). Template baku bisa diunduh sebagai contoh.']);
        }

        // Bersihkan gambar dari sesi import sebelumnya (dokumen yang tidak
        // jadi disimpan akan meninggalkan file — buang agar tidak jadi sampah).
        $previous = session(self::SESSION_KEY);
        if (is_array($previous)) {
            foreach ($previous['questions'] ?? [] as $row) {
                if (isset($row['image_path']) && is_string($row['image_path'])) {
                    Storage::disk('public')->delete($row['image_path']);
                }
            }
        }

        session()->put(self::SESSION_KEY, [
            'subject_id' => (int) $request->validated('subject_id'),
            'category' => $request->validated('category'),
            'file_name' => $file->getClientOriginalName(),
            'questions' => $questions,
            'user_id' => (int) $request->user()->id,
        ]);

        return redirect()
            ->route('questions.import.preview')
            ->with('success', count($questions).' butir soal terdeteksi. Periksa dan simpan.');
    }

    /**
     * Pratinjau hasil ekstraksi + edit per butir (tasklist 6.7).
     */
    public function preview(Request $request): View|RedirectResponse
    {
        $this->authorize('create', Question::class);

        $data = session(self::SESSION_KEY);
        if (! $this->validSession($data, $request)) {
            return redirect()
                ->route('questions.import')
                ->with('info', 'Unggah berkas .docx terlebih dahulu untuk melihat pratinjau.');
        }

        $subject = Subject::query()->find($data['subject_id']);
        if ($subject === null) {
            session()->forget(self::SESSION_KEY);

            return redirect()->route('questions.import')->with('info', 'Sesi pratinjau kedaluwarsa. Unggah ulang berkas.');
        }

        return view('questions.import-preview', [
            'rows' => $data['questions'],
            'file_name' => (string) $data['file_name'],
            'subject' => $subject,
            'category' => $data['category'],
            'subjectId' => $data['subject_id'],
        ]);
    }

    /**
     * Simpan butir yang dipertahankan ke Bank Soal; hapus berkas gambar dari
     * butir yang dilewati agar tidak menjadi sampah di disk publik.
     */
    public function store(ImportStoreRequest $request): RedirectResponse
    {
        $this->authorize('create', Question::class);

        $data = session(self::SESSION_KEY);
        if (! $this->validSession($data, $request)) {
            return redirect()->route('questions.import');
        }

        $createdIds = [];
        $skippedImages = [];

        /*
         * PHP memotong `$_POST` secara diam-diam begitu melewati
         * `max_input_vars` (default 1000). Tiap butir memakai ±9-10 field,
         * jadi dokumen 100 soal bisa menyentuh batas itu — dan tanpa guard di
         * sini, separuh soal akan tersimpan begitu saja. Tolak dan suruh
         * memecah dokumen; jangan pernah simpan sebagian tanpa jejak.
         */
        $submitted = $request->input('questions');
        if (! is_array($submitted) || count($submitted) < count($data['questions'])) {
            return back()
                ->withInput()
                ->withErrors([
                    'questions' => 'Sebagian isian formulir tidak terkirim karena batas '
                        .'max_input_vars PHP terlampaui. Simpan dalam beberapa kali impor '
                        .'yang lebih kecil.',
                ]);
        }

        foreach ($data['questions'] as $index => $parsed) {
            $payload = $request->payloadFor($index);

            if ($payload === null) {
                if (isset($parsed['image_path']) && is_string($parsed['image_path'])) {
                    $skippedImages[] = $parsed['image_path'];
                }

                continue;
            }

            $question = $this->questions->create($payload, (int) $request->user()->id);
            $createdIds[] = $question->id;

            // Gambar hasil ekstraksi Word sudah tersalin ke disk saat parse;
            // catat path-nya ke butir soal (service hanya menerima UploadedFile).
            $imagePath = $parsed['image_path'] ?? null;
            if (is_string($imagePath) && $imagePath !== '' && $question->image_path === null) {
                $question->update(['image_path' => $imagePath]);
            }
        }

        foreach ($skippedImages as $path) {
            Storage::disk('public')->delete($path);
        }

        /*
         * Grup impor (PRD § 2C/2D): satu proses simpan = satu baris
         * `question_batches`. Batch dibuat SETELAH loop — bukan sebelum —
         * supaya batch kosong tidak pernah tercipta saat semua butir
         * dilewati di pratinjau; ID dikumpulkan dulu, lalu satu
         * mass-update menempelkan semuanya ke grup.
         */
        $batchId = null;
        if ($createdIds !== []) {
            $batch = QuestionBatch::query()->create([
                'subject_id' => (int) $data['subject_id'],
                'created_by' => (int) $request->user()->id,
                'source' => QuestionBatch::SOURCE_IMPORT,
                'file_name' => (string) ($data['file_name'] ?? ''),
            ]);

            Question::query()->whereIn('id', $createdIds)->update(['batch_id' => $batch->id]);
            $batchId = $batch->id;
        }

        session()->forget(self::SESSION_KEY);

        return redirect()
            ->route('questions.index')
            ->with('success', count($createdIds).' soal berhasil diimpor ke Bank Soal.');
    }

    /**
     * Unduh template baku .docx (PRD § 2C "Template Word Resmi").
     */
    public function template(): BinaryFileResponse
    {
        $this->authorize('create', Question::class);

        $writer = IOFactory::createWriter($this->parser->buildTemplate(), 'Word2007');
        $tempFile = tempnam(sys_get_temp_dir(), 'cbt'); // stub tanpa ekstensi
        $target = $tempFile.'.docx';
        @unlink($tempFile);
        $writer->save($target);

        return response()
            ->download($target, 'template-soal-ujian.docx')
            ->deleteFileAfterSend(true);
    }

    /**
     * Sesi pratinjau milik pengguna yang masih login & belum kedaluwarsa.
     *
     * `questions` wajib array DAN tidak kosong. Sebelumnya hanya Dicek
     * `=== null`, sehingga array kosong lolos dan pratinjau dirender tanpa
     * satu pun input `questions[...]` — persis gejala "The questions field is
     * required." saat guru menekan tombol simpan.
     */
    private function validSession(mixed $data, Request $request): bool
    {
        if (! is_array($data)) {
            return false;
        }

        $questions = $data['questions'] ?? null;
        if (! is_array($questions) || $questions === []) {
            return false;
        }

        // Sesi milik pengguna bersangkutan saja (anti-rekayasa antar akun).
        return (int) ($data['user_id'] ?? 0) === (int) $request->user()->id;
    }
}
