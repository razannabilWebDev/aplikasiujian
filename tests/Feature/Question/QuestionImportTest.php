<?php

declare(strict_types=1);

namespace Tests\Feature\Question;

use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\WordQuestionParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use Tests\TestCase;

/**
 * Import Soal dari Word (PRD § 2C — tasklist 6.7 & 9.2): unggah .docx,
 * ekstraksi PG/uraian + kunci, pratinjau sebelum simpan, sanitasi teks,
 * gambar, dan RBAC.
 */
final class QuestionImportTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private User $guruLain;

    private User $siswa;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        // Gambar hasil ekstraksi Word ditulis ke disk publik — dike-fake agar
        // tidak mengotori storage proyek saat test.
        Storage::fake('public');

        $this->guru = User::factory()->guru()->create();
        $this->guruLain = User::factory()->guru()->create();
        $this->siswa = User::factory()->siswa()->create();
        $this->subject = Subject::factory()->create();
    }

    // ----------------------------- helpers -----------------------------

    /**
     * Bungkus berkas .docx asli (dibuat via PhpWord) sebagai UploadedFile.
     *
     * @param  array<int, mixed>  $lines
     */
    private function docxUpload(array $lines, ?string $imagePath = null): UploadedFile
    {
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();

        foreach ($lines as $line) {
            if (is_string($line)) {
                $section->addText($line);
            } elseif (isset($line['split']) && is_array($line['split'])) {
                // Penanda + teks tebal sebagai run terpisah (mirip template baku).
                [$marker, $rest] = $line['split'];
                $run = $section->addTextRun();
                $run->addText($marker, []);
                $run->addText($rest, ['bold' => true]);
            } elseif (isset($line['plain'])) {
                $section->addText((string) $line['plain']);
            }
        }

        if ($imagePath !== null) {
            $section->addImage($imagePath, ['width' => 60, 'height' => 60]);
        }

        $stub = tempnam(sys_get_temp_dir(), 'cbt');
        $path = $stub.'.docx';
        @unlink($stub);
        // Escaping output wajib dinyalakan: default PhpWord 1.1 menulis teks
        // mentah (writeRaw) sehingga `<`/`&` menghasilkan docx invalid.
        Settings::setOutputEscapingEnabled(true);
        IOFactory::createWriter($phpWord, 'Word2007')->save($path);

        return new UploadedFile(
            $path,
            'soal-import.docx',
            'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            null,
            true,
        );
    }

    /**
     * @return list<string>
     */
    private function validLines(): array
    {
        return [
            '1. Berapa hasil dari 12 × 8?',
            'A. 88',
            'B. 96',
            'C. 104',
            'D. 112',
            '',
            '2. Jelaskan proses fotosintesis secara singkat.',
            '',
            'Kunci Jawaban: B',
        ];
    }

    /**
     * Dokumen .docx + unggah lewat guru.
     *
     * @param  array<int, mixed>  $lines
     */
    private function parseAsGuru(array $lines, ?string $imagePath = null)
    {
        return $this->actingAs($this->guru)->post(
            route('questions.import.parse'),
            [
                'subject_id' => $this->subject->id,
                'category' => 'Bilangan Bulat',
                'file' => $this->docxUpload($lines, $imagePath),
            ],
        );
    }

    // ----------------------------- RBAC -----------------------------

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        $this->get(route('questions.import'))
            ->assertRedirect(route('login'));

        $this->post(route('questions.import.parse'), [
            'subject_id' => $this->subject->id,
            'file' => UploadedFile::fake()->create('soal.docx', 10),
        ])->assertRedirect(route('login'));
    }

    public function test_siswa_ditolak_seluruh_rute_import(): void
    {
        $this->actingAs($this->siswa)
            ->get(route('questions.import'))
            ->assertForbidden();

        $this->actingAs($this->siswa)
            ->post(route('questions.import.parse'), [
                'subject_id' => $this->subject->id,
                'file' => $this->docxUpload($this->validLines()),
            ])
            ->assertForbidden();

        $this->actingAs($this->siswa)
            ->get(route('questions.import.template'))
            ->assertForbidden();

        $this->actingAs($this->siswa)
            ->get(route('questions.import.preview'))
            ->assertForbidden();
    }

    // ----------------------------- halaman & template -----------------------------

    public function test_guru_melihat_form_unggah_dengan_tombol_template(): void
    {
        $this->actingAs($this->guru)
            ->get(route('questions.import'))
            ->assertOk()
            ->assertViewIs('questions.import')
            ->assertSee('Mata Pelajaran')
            ->assertSee('Unggah File Word')
            ->assertSee('Unduh Template Baku')
            ->assertSee('accept=".docx"', false);
    }

    public function test_template_baku_dapat_diunduh_dan_valid_diimpor(): void
    {
        $this->actingAs($this->guru)
            ->get(route('questions.import.template'))
            ->assertOk()
            ->assertDownload('template-soal-ujian.docx');

        // Round-trip: template baku harus lolos ekstraksi ulang dengan benar.
        $phpWord = (new WordQuestionParser)->buildTemplate();
        $stub = tempnam(sys_get_temp_dir(), 'cbt');
        $path = $stub.'.docx';
        @unlink($stub);
        IOFactory::createWriter($phpWord, 'Word2007')->save($path);

        $questions = (new WordQuestionParser)->parse($path);

        $this->assertCount(4, $questions);

        // PG 1 — tanpa gambar, kunci global pertama.
        $this->assertSame(QuestionType::MultipleChoice->value, $questions[0]['type']);
        $this->assertSame(['A', 'B', 'C', 'D'], array_keys($questions[0]['options']));
        $this->assertSame('B', $questions[0]['key']);
        $this->assertNull($questions[0]['image_path']);

        // PG 2 — contoh bergambar: gambar bawaan template ikut terekstrak.
        $this->assertSame(QuestionType::MultipleChoice->value, $questions[1]['type']);
        $this->assertSame(['A', 'B', 'C', 'D'], array_keys($questions[1]['options']));
        $this->assertSame('C', $questions[1]['key']);
        $this->assertNotNull($questions[1]['image_path']);
        $this->assertStringStartsWith('questions/', $questions[1]['image_path']);
        $this->assertTrue(Storage::disk('public')->exists($questions[1]['image_path']));

        // Essay 1 & 2 — tanpa opsi, kunci kosong.
        $this->assertSame(QuestionType::Essay->value, $questions[2]['type']);
        $this->assertSame([], $questions[2]['options']);
        $this->assertSame(QuestionType::Essay->value, $questions[3]['type']);
        $this->assertSame([], $questions[3]['options']);

        @unlink($path);
    }

    // ----------------------------- parser -----------------------------

    public function test_parser_mengekstrak_pilihan_ganda_dan_uraian(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload($this->validLines())->getRealPath(),
        );

        $this->assertCount(2, $questions);

        $this->assertSame(1, $questions[0]['number']);
        $this->assertSame(QuestionType::MultipleChoice->value, $questions[0]['type']);
        $this->assertStringContainsString('Berapa hasil dari 12 × 8?', $questions[0]['text']);
        $this->assertSame(
            ['A' => '88', 'B' => '96', 'C' => '104', 'D' => '112'],
            $questions[0]['options'],
        );
        $this->assertSame('B', $questions[0]['key']);

        $this->assertSame(2, $questions[1]['number']);
        $this->assertSame(QuestionType::Essay->value, $questions[1]['type']);
        $this->assertStringContainsString('fotosintesis', $questions[1]['text']);
        $this->assertSame([], $questions[1]['options']);
        $this->assertNull($questions[1]['key']);
    }

    public function test_parser_mempertahankan_penekanan_dan_menyaring_skrip(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                ['split' => ['1. ', 'Hasil dari <script>alert(1)</script> 5 × 3?']],
                'A. 12',
                'B. 15',
                '',
                'Kunci Jawaban: B',
            ])->getRealPath(),
        );

        $this->assertCount(1, $questions);
        $text = $questions[0]['text'];

        $this->assertStringContainsString('Hasil dari', $text);
        // Konten skrip dibuang tuntas (tasklist 9.2): sedetik pun markup
        // mentah lolos dari reader, HtmlSanitizer menyaringnya.
        $this->assertStringNotContainsString('script', $text);
        $this->assertStringNotContainsString('alert(1)', $text);
    }

    public function test_parser_kunci_inline_menang_atas_kunci_global(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Berapa hasil dari 12 × 8?',
                'A. 88',
                'B. 96',
                'C. 104',
                'D. 112',
                'Kunci: C',
                '2. Siapa presiden pertama Republik Indonesia?',
                'A. Soekarno',
                'B. Soeharto',
                '',
                'Kunci Jawaban: B',
            ])->getRealPath(),
        );

        $this->assertCount(2, $questions);
        $this->assertSame('C', $questions[0]['key']);
        // "Kunci: C" di dalam soal menang; baris global "Kunci Jawaban: B"
        // tetap tersedia dan dipasang urut ke soal berikutnya.
        $this->assertSame('B', $questions[1]['key']);
    }

    // ----------------------------- alur penuh -----------------------------

    public function test_import_tersimpan_ke_bank_soal_setelah_pratinjau(): void
    {
        $this->parseAsGuru($this->validLines())
            ->assertRedirect(route('questions.import.preview'));

        $this->actingAs($this->guru)
            ->get(route('questions.import.preview'))
            ->assertOk()
            ->assertViewIs('questions.import-preview')
            ->assertSee('2')
            ->assertSee('Pilihan Ganda')
            ->assertSee('Uraian');

        $this->actingAs($this->guru)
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
            ])
            ->assertRedirect(route('questions.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('questions', 2);

        $pg = Question::query()->where('type', QuestionType::MultipleChoice->value)->firstOrFail();
        $this->assertSame($this->subject->id, $pg->subject_id);
        $this->assertSame($this->guru->id, $pg->created_by);
        $this->assertSame('Bilangan Bulat', $pg->category);
        $this->assertSame(10, $pg->default_points);
        $this->assertSame('B', $pg->correct_answer);
        $this->assertSame(['A' => '88', 'B' => '96', 'C' => '104', 'D' => '112'], $pg->options_json);

        $essay = Question::query()->where('type', QuestionType::Essay->value)->firstOrFail();
        $this->assertSame($this->guru->id, $essay->created_by);
        $this->assertSame(15, $essay->default_points);
        $this->assertNull($essay->options_json);
        $this->assertNull($essay->correct_answer);
    }

    public function test_soal_yang_dicabut_tidak_disimpan_dan_gambarnya_dihapus(): void
    {
        $png = $this->writePng();

        // Gambar diletakkan di akhir dokumen → menjadi milik soal terakhir.
        $this->parseAsGuru([
            '1. Berapa hasil dari 12 × 8?',
            'A. 88',
            'B. 96',
            '',
            '2. Amati gambar berikut!',
            'A. 1',
            'B. 2',
            '',
            'Kunci Jawaban: A',
        ], $png)
            ->assertRedirect(route('questions.import.preview'));

        $this->actingAs($this->guru)
            ->post(route('questions.import.store'), [
                'subject_id' => $this->subject->id,
                'questions' => [
                    0 => [
                        'keep' => '1',
                        'type' => QuestionType::MultipleChoice->value,
                        'text' => '<p>Berapa hasil dari 12 × 8?</p>',
                        'points' => '10',
                        'options' => ['A' => '88', 'B' => '96'],
                        'correct_answer' => 'A',
                    ],
                    1 => [
                        'keep' => '0',
                        'type' => QuestionType::MultipleChoice->value,
                        'text' => '<p>Amati gambar berikut!</p>',
                        'points' => '10',
                        'options' => ['A' => '1', 'B' => '2'],
                        'correct_answer' => 'A',
                    ],
                ],
            ])
            ->assertRedirect(route('questions.index'));

        $this->assertDatabaseCount('questions', 1);
        // Gambar milik butir yang tidak jadi disimpan ikut dibersihkan.
        $this->assertSame([], Storage::disk('public')->allFiles('questions'));
    }

    public function test_gambar_hasil_ekstraksi_tercatat_di_butir_soal(): void
    {
        $png = $this->writePng();

        $this->parseAsGuru([
            '1. Amati gambar berikut, lalu hitung hasilnya!',
            'A. 88',
            'B. 96',
            'C. 104',
            'D. 112',
            '',
            'Kunci Jawaban: B',
        ], $png)
            ->assertRedirect(route('questions.import.preview'));

        $this->actingAs($this->guru)
            ->post(route('questions.import.store'), [
                'subject_id' => $this->subject->id,
                'questions' => [
                    0 => [
                        'keep' => '1',
                        'type' => QuestionType::MultipleChoice->value,
                        'text' => '<p>Amati gambar berikut, lalu hitung hasilnya!</p>',
                        'points' => '10',
                        'options' => ['A' => '88', 'B' => '96', 'C' => '104', 'D' => '112'],
                        'correct_answer' => 'B',
                    ],
                ],
            ])->assertRedirect(route('questions.index'));

        $question = Question::query()->firstOrFail();
        $this->assertNotNull($question->image_path);
        $this->assertStringStartsWith('questions/', $question->image_path);
        $this->assertTrue(Storage::disk('public')->exists($question->image_path));
    }

    // ----------------------------- validasi -----------------------------

    public function test_parse_menolak_berkas_non_docx_dan_mata_pelajaran_kosong(): void
    {
        $this->actingAs($this->guru)
            ->post(route('questions.import.parse'), [
                'subject_id' => $this->subject->id,
                'file' => UploadedFile::fake()->create('soal.txt', 10),
            ])
            ->assertSessionHasErrors('file');

        $this->actingAs($this->guru)
            ->post(route('questions.import.parse'), [
                'subject_id' => '',
                'file' => $this->docxUpload($this->validLines()),
            ])
            ->assertSessionHasErrors('subject_id');
    }

    public function test_parse_menolak_dokumen_tanpa_soal(): void
    {
        $this->parseAsGuru([
            'Undangan rapat dinas.',
            'Kunci Jawaban: A',
        ])
            ->assertSessionHasErrors('file');
    }

    public function test_pratinjau_butuh_unggah_terlebih_dahulu(): void
    {
        $this->actingAs($this->guru)
            ->get(route('questions.import.preview'))
            ->assertRedirect(route('questions.import'))
            ->assertSessionHas('info');
    }

    public function test_sesi_import_tidak_bocor_antar_guru(): void
    {
        $this->parseAsGuru($this->validLines());

        $this->actingAs($this->guruLain)
            ->get(route('questions.import.preview'))
            ->assertRedirect(route('questions.import'));
    }

    public function test_simpan_menolak_pilihan_ganda_tanpa_kunci_atau_opsi(): void
    {
        $this->parseAsGuru($this->validLines());

        $this->actingAs($this->guru)
            ->post(route('questions.import.store'), [
                'subject_id' => $this->subject->id,
                'questions' => [
                    0 => [
                        'keep' => '1',
                        'type' => QuestionType::MultipleChoice->value,
                        'text' => 'Teks soal',
                        'points' => '10',
                        'options' => ['A' => '88'], // hanya 1 opsi
                        'correct_answer' => '',
                    ],
                ],
            ])
            ->assertSessionHasErrors(['questions.0.options', 'questions.0.correct_answer']);

        $this->assertDatabaseCount('questions', 0);
    }

    public function test_simpan_menolak_uraian_yang_membawa_opsi_dan_kunci(): void
    {
        $this->parseAsGuru($this->validLines());

        $this->actingAs($this->guru)
            ->post(route('questions.import.store'), [
                'subject_id' => $this->subject->id,
                'questions' => [
                    1 => [
                        'keep' => '1',
                        'type' => QuestionType::Essay->value,
                        'text' => 'Jelaskan proses fotosintesis secara singkat.',
                        'points' => '15',
                        'options' => ['A' => 'a', 'B' => 'b'],
                        'correct_answer' => 'A',
                    ],
                ],
            ])
            ->assertSessionHasErrors('questions.1.type');

        $this->assertDatabaseCount('questions', 0);
    }

    public function test_simpan_wajib_minimal_satu_soal(): void
    {
        $this->parseAsGuru($this->validLines());

        $this->actingAs($this->guru)
            ->post(route('questions.import.store'), [
                'subject_id' => $this->subject->id,
                'questions' => [
                    0 => [
                        'keep' => '0',
                        'type' => QuestionType::MultipleChoice->value,
                        'text' => 'Teks',
                        'points' => '10',
                        'options' => ['A' => 'a', 'B' => 'b'],
                        'correct_answer' => 'A',
                    ],
                    1 => [
                        'keep' => '0',
                        'type' => QuestionType::Essay->value,
                        'text' => 'Teks',
                        'points' => '10',
                    ],
                ],
            ])
            ->assertSessionHasErrors('questions');

        $this->assertDatabaseCount('questions', 0);
    }

    // ----------------------------- util -----------------------------

    private function writePng(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'cbt').'.png';
        file_put_contents($path, base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mNkYAAAAAYAAjCB0C8AAAAASUVORK5CYII=',
            true,
        ));

        return $path;
    }
}
