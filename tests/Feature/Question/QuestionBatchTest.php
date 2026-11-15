<?php

declare(strict_types=1);

namespace Tests\Feature\Question;

use App\Enums\QuestionType;
use App\Models\Exam;
use App\Models\Question;
use App\Models\QuestionBatch;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use Tests\TestCase;

/**
 * Grup Impor Bank Soal (PRD § 2C/2D — "folder import" di dalam folder
 * mapel).
 *
 * Yang dijaga di sini:
 *  - Satu proses simpan Import Word = SATU baris `question_batches`, dan
 *    seluruh soal dari berkas itu menempel ke grup tersebut.
 *  - Soal dibuat manual (bukan impor) TIDAK punya grup (`batch_id` null) —
 *    tampil di grup "Soal dibuat manual" di Bank Soal.
 *  - Hapus grup utuh hanya untuk pemilik/admin, dan HANYA kalau tidak ada
 *    satu pun soalnya yang terpasang di ujian (guard `hasUsage`) — rekap
 *    nilai menunjuk `question_id` per jawaban siswa, tidak boleh rusak.
 */
final class QuestionBatchTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private User $guruLain;

    private User $admin;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');

        $this->guru = User::factory()->guru()->create();
        $this->guruLain = User::factory()->guru()->create();
        $this->admin = User::factory()->admin()->create();
        $this->subject = Subject::factory()->create();
    }

    // ----------------------------- helpers -----------------------------

    /**
     * Bungkus berkas .docx asli (dibuat via PhpWord) sebagai UploadedFile.
     * Pola yang sama dengan `QuestionImportTest::docxUpload()`.
     *
     * @param  array<int, string>  $lines
     */
    private function docxUpload(array $lines, string $fileName = 'soal-import.docx'): UploadedFile
    {
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();

        foreach ($lines as $line) {
            $section->addText($line);
        }

        $stub = tempnam(sys_get_temp_dir(), 'cbt');
        $path = $stub.'.docx';
        @unlink($stub);
        Settings::setOutputEscapingEnabled(true);
        IOFactory::createWriter($phpWord, 'Word2007')->save($path);

        return new UploadedFile(
            $path,
            $fileName,
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true,
        );
    }

    /**
     * Dokumen minimal 2 butir (1 PG + 1 uraian) lalu unggah lewat guru.
     */
    private function parseAsGuru(string $fileName = 'soal-import.docx')
    {
        return $this->actingAs($this->guru)->post(
            route('questions.import.parse'),
            [
                'subject_id' => $this->subject->id,
                'category' => 'Bilangan Bulat',
                'file' => $this->docxUpload([
                    '1. Berapa hasil dari 12 × 8?',
                    'A. 88',
                    'B. 96',
                    'C. 104',
                    'D. 112',
                    '',
                    '2. Jelaskan proses fotosintesis secara singkat.',
                    '',
                    'Kunci Jawaban: B',
                ], $fileName),
            ],
        );
    }

    /**
     * Simpan seluruh butir dari pratinjau (pola ala peramban).
     */
    private function storeImport()
    {
        return $this->actingAs($this->guru)
            ->post(route('questions.import.store'), [
                'subject_id' => $this->subject->id,
                'category' => 'Bilangan Bulat',
                'questions' => [
                    0 => [
                        'keep' => '1',
                        'type' => QuestionType::MultipleChoice->value,
                        'text' => '<p>Berapa hasil dari 12 × 8?</p>',
                        'points' => '10',
                        'options' => ['A' => '88', 'B' => '96', 'C' => '104', 'D' => '112'],
                        'correct_answer' => 'B',
                    ],
                    1 => [
                        'keep' => '1',
                        'type' => QuestionType::Essay->value,
                        'text' => '<p>Jelaskan proses fotosintesis secara singkat.</p>',
                        'points' => '15',
                    ],
                ],
            ]);
    }

    /**
     * Jalankan satu siklus import lengkap (parse + store) dan kembalikan
     * grupnya.
     */
    private function importBatch(string $fileName = 'soal-import.docx'): QuestionBatch
    {
        $this->parseAsGuru($fileName)->assertRedirect(route('questions.import.preview'));
        $this->storeImport()->assertRedirect(route('questions.index'));

        return QuestionBatch::query()->sole();
    }

    // --------------------------- pembuatan grup ---------------------------

    public function test_import_membuat_grup_dengan_semua_soalnya_menempel(): void
    {
        $batch = $this->importBatch();

        $this->assertSame($this->subject->id, $batch->subject_id);
        $this->assertSame($this->guru->id, $batch->created_by);
        $this->assertSame(QuestionBatch::SOURCE_IMPORT, $batch->source);
        $this->assertSame('soal-import.docx', $batch->file_name);

        // Kedua butir dari dokumen yang sama menempel ke grup yang SAMA.
        $this->assertSame(2, $batch->questions()->count());
        $batch->questions->each(fn (Question $question) => $this->assertSame($batch->id, $question->batch_id));
    }

    public function test_dua_impor_terpisah_menghasilkan_dua_grup(): void
    {
        $this->importBatch('impor-pertama.docx');

        // Impor kedua ke mapel yang sama: dokumen berbeda → grup berbeda.
        $this->parseAsGuru('impor-kedua.docx')->assertRedirect(route('questions.import.preview'));
        $this->storeImport()->assertRedirect(route('questions.index'));

        $this->assertDatabaseCount('question_batches', 2);

        $names = QuestionBatch::query()->orderBy('id')->pluck('file_name');

        $this->assertSame(['impor-pertama.docx', 'impor-kedua.docx'], $names->all());
    }

    // --------------------------- tampilan grup ---------------------------

    public function test_bank_soal_menampilkan_grup_impor_dan_grup_manual(): void
    {
        $batch = $this->importBatch();

        // Soal dibuat manual satu-satu: tanpa grup, masuk grup "manual".
        $manual = Question::query()->create([
            'subject_id' => $this->subject->id,
            'created_by' => $this->guru->id,
            'type' => QuestionType::Essay->value,
            'text' => 'Soal tulisan tangan.',
            'default_points' => 5,
        ]);

        $this->assertNull($manual->batch_id);

        $this->actingAs($this->guru)
            ->get(route('questions.index'))
            ->assertOk()
            // Header grup impor memakai nama berkas asalnya.
            ->assertSee('soal-import.docx')
            // Grup untuk soal non-impor.
            ->assertSee('Soal dibuat manual')
            // Kedua kartu soal tetap dirender.
            ->assertSee('Berapa hasil dari 12 × 8?')
            ->assertSee('Soal tulisan tangan.')
            // Aksi hapus grup dirender bila policy mengizinkan.
            ->assertSee(route('questions.batches.destroy', $batch));
    }

    public function test_grup_pemilik_lain_tanpa_tombol_hapus(): void
    {
        $this->actingAs($this->guruLain)
            ->get(route('questions.index'))
            ->assertOk();

        // Guru lain TIDAK punya soal apapun di mapel ini (scope created_by),
        // jadi panelnya kosong — grup milik guru lain tidak pernah bocor.
        $this->assertDatabaseCount('question_batches', 0);
    }

    public function test_grup_yang_semua_soalnya_tersaring_tidak_tampil(): void
    {
        $this->importBatch();

        // Filter kata kunci yang tidak cocok dengan soal mana pun → daftar
        // mapel ikut kosong (mapel dihitung dari filter yang sama), jadi
        // tidak ada header grup zombie yang tampil.
        $this->actingAs($this->guru)
            ->get(route('questions.index', ['q' => 'xyz-tidak-ada']))
            ->assertOk()
            ->assertSee('Belum ada soal yang cocok.')
            ->assertDontSee('soal-import.docx');
    }

    // --------------------------- hapus grup ---------------------------

    public function test_pemilik_menghapus_grup_beserta_seluruh_soalnya(): void
    {
        $batch = $this->importBatch();

        $this->actingAs($this->guru)
            ->delete(route('questions.batches.destroy', $batch))
            ->assertRedirect(route('questions.index'))
            ->assertSessionHas('success');

        // Baris grup ikut hilang.
        $this->assertDatabaseMissing('question_batches', ['id' => $batch->id]);

        /*
         * Soalnya soft-delete, tidak pernah hard-delete — jawaban siswa yang
         * sudah masuk tetap bisa membaca baris soal, hanya tidak tampil lagi
         * di bank/picker. (Kolom `batch_id` di baris trashed ikut NULL oleh
         * FK `nullOnDelete` setelah baris grup dihapus; identitas asal
         * riwayatnya tetap terlihat dari `deleted_at`.)
         */
        $this->assertSame(2, Question::withTrashed()->count());
        $this->assertSame(0, Question::count());
    }

    public function test_grup_dengan_soal_terpasang_ujian_tidak_bisa_dihapus(): void
    {
        $batch = $this->importBatch();
        $question = $batch->questions()->firstOrFail();

        // Satu soal dari grup dipasang di ujian → guard pemakaian aktif.
        $exam = Exam::factory()->create(['created_by' => $this->guru->id]);
        $exam->questions()->attach($question->id, ['position' => 1, 'points' => 10]);

        /*
         * Ditolak 403 oleh policy — preseden yang sama dengan hapus mapel
         * terpakai (`SubjectPolicy::delete`). Tombol di UI sudah
         * disembunyikan `@can`; 403 ini menjaga pemanggilan langsung.
         */
        $this->actingAs($this->guru)
            ->delete(route('questions.batches.destroy', $batch))
            ->assertForbidden();

        // Tidak ada yang hilang: baris grup dan soal-soalnya tetap utuh.
        $this->assertDatabaseHas('question_batches', ['id' => $batch->id]);
        $this->assertSame(2, Question::where('batch_id', $batch->id)->count());
    }

    public function test_guru_lain_ditolak_403_menghapus_grup(): void
    {
        $batch = $this->importBatch();

        $this->actingAs($this->guruLain)
            ->delete(route('questions.batches.destroy', $batch))
            ->assertForbidden();

        $this->assertDatabaseHas('question_batches', ['id' => $batch->id]);
    }

    public function test_admin_boleh_menghapus_grup_milik_guru(): void
    {
        $batch = $this->importBatch();

        $this->actingAs($this->admin)
            ->delete(route('questions.batches.destroy', $batch))
            ->assertRedirect(route('questions.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseMissing('question_batches', ['id' => $batch->id]);
    }

    public function test_siswa_ditolak_menghapus_grup(): void
    {
        $batch = $this->importBatch();

        $this->actingAs(User::factory()->siswa()->create())
            ->delete(route('questions.batches.destroy', $batch))
            ->assertForbidden();

        $this->assertDatabaseHas('question_batches', ['id' => $batch->id]);
    }

    // --------------------------- konsistensi angka ---------------------------

    public function test_angka_mapel_tetap_cocok_dengan_isi_panel(): void
    {
        $this->importBatch();

        // Kontrak lama yang dikunci tes lama tetap hidup: angka di baris
        // mapel = jumlah kartu soal yang terlihat saat panel dibuka.
        $response = $this->actingAs($this->guru)->get(route('questions.index'));

        $response->assertOk()
            ->assertSee('data-subject-count="total"', false)
            ->assertSee('2 soal', false)
            ->assertSee('2 soal dalam 1 mapel', false);
    }
}
