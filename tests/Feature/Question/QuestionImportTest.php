<?php

declare(strict_types=1);

namespace Tests\Feature\Question;

use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\WordQuestionParser;
use DOMDocument;
use DOMElement;
use DOMXPath;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\MessageBag;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use RuntimeException;
use Tests\TestCase;
use ZipArchive;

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

    // ----------------------------- penandaan error (outline merah) -----------------------------

    public function test_halaman_unggah_menandai_zona_file_dengan_outline_merah(): void
    {
        $this->parseAsGuru($this->validLines()); // seed sesi import

        // Error disuntik lewat session (bukan `withViewErrors`) karena
        // middleware `ShareErrorsFromSession` menimpa nilai view yang di-share
        // dengan isi session — jadi sessionlah sumber yang benar di sini.
        $html = $this->withSession([
            'errors' => $this->errorBag(['file' => 'Berkas harus berformat .docx (Microsoft Word).']),
        ])->actingAs($this->guru)->get(route('questions.import'))->getContent();

        // Zona unggah yang ditolak → outline merah + aria-invalid + pesan error.
        $this->assertStringContainsString('outline-2 outline-danger/40 outline-offset-2', $html);
        $this->assertStringContainsString('aria-invalid="true"', $html);
        $this->assertStringContainsString('id="import-file-error"', $html);
        $this->assertStringContainsString('Berkas harus berformat .docx', $html);
        $this->assertNoDuplicateClassAttribute($html, 'halaman unggah import');
    }

    public function test_pratinjau_menandai_teks_dan_poin_yang_kosong(): void
    {
        $this->parseAsGuru($this->validLines());

        $html = $this->withSession([
            'errors' => $this->errorBag([
                'questions.0.text' => 'Teks soal wajib diisi.',
                'questions.1.points' => 'Poin minimal 1.',
            ]),
        ])->actingAs($this->guru)->get(route('questions.import.preview'))->getContent();

        // Field yang jadi penyebab → border + outline merah + aria-invalid.
        $this->assertStringContainsString('border-danger outline-2 outline-danger/30 outline-offset-1', $html);
        $this->assertStringContainsString('Teks soal wajib diisi.', $html);
        $this->assertStringContainsString('Poin minimal 1.', $html);
        // Ringkasan hanya menaut dua butir yang memang error.
        $this->assertStringContainsString('2 butir soal belum lengkap', $html);
        $this->assertStringContainsString('href="#soal-0"', $html);
        $this->assertStringContainsString('href="#soal-1"', $html);
        $this->assertNoDuplicateClassAttribute($html, 'pratinjau import');
    }

    public function test_pratinjau_menandai_kartu_dan_field_yang_bermasalah(): void
    {
        $this->parseAsGuru($this->validLines());

        // Bentuk error yang dilemmasikan `ImportStoreRequest`: opsi < 2 dan
        // kunci kosong (dua-duanya menempel pada butir indeks 0).
        $html = $this->withSession([
            'errors' => $this->errorBag([
                'questions.0.options' => 'Soal pilihan ganda wajib punya minimal 2 opsi terisi.',
                'questions.0.correct_answer' => 'Kunci jawaban wajib salah satu opsi yang terisi.',
            ]),
        ])->actingAs($this->guru)->get(route('questions.import.preview'))->getContent();

        // Kartu butir yang error → outline merah penuh + badge "Perbaiki dulu".
        $this->assertStringContainsString('outline-2 outline-danger/60 outline-offset-2', $html);
        $this->assertStringContainsString('Perbaiki dulu', $html);
        // Grup opsi+kunci → outline merah (terhubung: kunci wajib menunjuk opsi terisi).
        $this->assertStringContainsString('outline-2 outline-danger/40 outline-offset-4', $html);
        // Ringkasan di kepala halaman menaut ke kartu yang bermasalah.
        $this->assertStringContainsString('data-error-summary', $html);
        $this->assertStringContainsString('href="#soal-0"', $html);
        $this->assertStringContainsString('id="soal-0"', $html);
        // Pesan error tetap tampil.
        $this->assertStringContainsString('minimal 2 opsi terisi', $html);
        $this->assertStringContainsString('wajib salah satu opsi yang terisi', $html);
        // Class kondisional menyatu dalam SATU atribut class.
        $this->assertStringContainsString(
            'class="mt-4 space-y-2.5 rounded-lg outline-2 outline-danger/40 outline-offset-4 p-3 -m-3"',
            $html,
        );
        $this->assertNoDuplicateClassAttribute($html, 'pratinjau import');

        // Hanya butir 0 yang bermasalah → butir 1 tetap polos (tidak ada
        // outline di dalam kartu kedua).
        $cards = explode('data-row=', $html);
        $this->assertCount(3, $cards, 'Harus ada tepat dua kartu soal di pratinjau.');
        $this->assertStringNotContainsString('outline-danger', $cards[2]);
    }

    public function test_kartu_tanpa_error_tidak_diberi_outline_merah(): void
    {
        $this->parseAsGuru($this->validLines());

        // Pratinjau segar (tanpa error) → tidak ada penandaan merah sama sekali.
        // Dicek pada ISI KARTU, bukan seluruh HTML: class `outline-danger`
        // memang tetapterkumpul di CSS hasil build Tailwind, bukan di markup.
        $html = $this->actingAs($this->guru)->get(route('questions.import.preview'))->getContent();
        $markup = substr($html, (int) strpos($html, 'data-import-preview-form'));

        $this->assertStringNotContainsString('outline-danger', $markup);
        $this->assertStringNotContainsString('Perbaiki dulu', $markup);
        $this->assertStringNotContainsString('border-danger', $markup);
        $this->assertStringNotContainsString('data-error-summary', $markup);
    }

    // ----------------------------- dokumen XML rusak (salvage) -----------------------------

    public function test_parser_memperbaiki_dokumen_dengan_xml_rusak(): void
    {
        // Dokumen ditulis dengan escaping PhpWord DIMATIKAN → karakter "<"
        // mentah masuk ke word/document.xml → XML tidak well-formed.
        $path = $this->brokenDocxPath([
            ['split' => ['1. ', 'Tentukan x jika 2 < x dan x > 1']],
            'A. 2',
            'B. 3',
            '',
            ['split' => ['2. ', 'Jelaskan fotosintesis.']],
            '',
            'Kunci Jawaban: B',
        ]);

        $questions = (new WordQuestionParser)->parse($path);

        $this->assertCount(2, $questions);
        $this->assertSame(QuestionType::MultipleChoice->value, $questions[0]['type']);
        // Teks "<" harus utuh kembali setelah diperbaiki, bukan hilang/di-escape ganda.
        $this->assertStringContainsString('2 < x', strip_tags($questions[0]['text']));
        $this->assertSame(['A' => '2', 'B' => '3'], $questions[0]['options']);
        $this->assertSame('B', $questions[0]['key']);
        $this->assertSame(QuestionType::Essay->value, $questions[1]['type']);

        @unlink($path);
    }

    public function test_berkas_bukan_paket_docx_ditolak_sebelum_diselamatkan(): void
    {
        // Teks polos = .doc/RTF/PDF yang dipaksa ber ekstensi .docx. Pesannya
        // harus tetap "bukan file Word", BUKAN "XML rusak" yang menyesatkan.
        $path = $this->tempPath();
        file_put_contents($path, 'ini jelas bukan file zip sama sekali');

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Dokumen bukan file Word (.docx) yang valid.');

        try {
            (new WordQuestionParser)->parse($path);
        } finally {
            @unlink($path);
        }
    }

    public function test_docx_rusak_yang_tidak_bisa_diperbaiki_ditolak_dengan_pesan_jelas(): void
    {
        // ZIP sungguhan, tapi isinya bukan XML sama sekali — perbaikannya
        // tidak akan menolong, jadi pesan harus menyebut XML rusak.
        $path = $this->tempPath();

        $zip = new ZipArchive;
        $zip->open($path, ZipArchive::CREATE | ZipArchive::OVERWRITE);
        $zip->addFromString('word/document.xml', str_repeat("\x00\xFF", 64));
        $zip->close();

        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Dokumen .docx tidak dapat dibaca');

        try {
            (new WordQuestionParser)->parse($path);
        } finally {
            @unlink($path);
        }
    }

    // ----------------------------- nama field & alur ala peramban -----------------------------

    public function test_nama_field_pratinjau_wajib_kurung_siku_bukan_titik(): void
    {
        $this->parseAsGuru($this->validLines());

        $html = (string) $this->actingAs($this->guru)
            ->get(route('questions.import.preview'))
            ->getContent();

        $this->assertStringContainsString('name="questions[0][keep]"', $html);
        $this->assertStringContainsString('name="questions[0][type]"', $html);
        $this->assertStringContainsString('name="questions[0][text]"', $html);
        $this->assertStringContainsString('name="questions[0][points]"', $html);
        $this->assertStringContainsString('name="questions[0][options][A]"', $html);
        $this->assertStringContainsString('name="questions[0][correct_answer]"', $html);

        // Notasi titik akan diterima PHP sebagai `questions_0`, bukan
        // `questions` → rule `required` selalu gagal.
        $this->assertDoesNotMatchRegularExpression(
            '/name="questions\.\d+\[/',
            $html,
            'Atribut name memakai notasi titik — parser PHP akan mengubahnya jadi underscore.',
        );
    }

    public function test_alur_simpan_ala_peramban_berhasil_setelah_pratinjau(): void
    {
        /*
         * Regresi untuk bug "The questions field is required.": `$this->post()`
         * mengirim array PHP langsung sehingga parser HTTP PHP TIDAK pernah ikut,
         * dan cacat penamaan field lolos dari seluruh test yang ada. Test ini
         * sengaja mengambil control dari HTML hasil render lalu mengirim body
         * urlencoded apa adanya — persis yang dilakukan peramban.
         */
        $this->parseAsGuru($this->validLines());

        $html = (string) $this->actingAs($this->guru)
            ->get(route('questions.import.preview'))
            ->getContent();

        // `parse_str()` = parser variabel PHP yang sama dengan yang dipakai
        // saat request HTTP masuk. Inilah yang mengubah `questions.0[text]`
        // menjadi `questions_0`, jadi nama field harus diuji lewat sini —
        // mengoper array PHP langsung akan menutupi bug-nya.
        parse_str(http_build_query($this->successfulControls($html)), $submitted);

        $this->assertArrayHasKey('questions', $submitted, 'Parser PHP mengubah nama field menjadi questions_N.');

        $this->actingAs($this->guru)
            ->post(route('questions.import.store'), $submitted)
            ->assertRedirect(route('questions.index'))
            ->assertSessionHasNoErrors()
            ->assertSessionHas('success');

        $this->assertDatabaseCount('questions', 2);

        $pg = Question::query()->where('type', QuestionType::MultipleChoice->value)->firstOrFail();
        $this->assertSame('Berapa hasil dari 12 × 8?', $pg->text);
        $this->assertSame(['A' => '88', 'B' => '96', 'C' => '104', 'D' => '112'], $pg->options_json);
        $this->assertSame('B', $pg->correct_answer);
    }

    public function test_import_ditolak_saat_isian_formulir_terpotong(): void
    {
        // PHP memotong $_POST diam-diam di atas `max_input_vars` (default 1000).
        // Di sini butir kedua "hilang" → wajib ditolak, BUKAN diam-diam
        // menyimpan 1 soal saja lalu melaporkan berhasil.
        $this->parseAsGuru($this->validLines());

        $this->actingAs($this->guru)
            ->post(route('questions.import.store'), [
                'subject_id' => $this->subject->id,
                'questions' => [
                    0 => [
                        'keep' => '1',
                        'type' => QuestionType::MultipleChoice->value,
                        'text' => 'Berapa hasil dari 12 × 8?',
                        'points' => '10',
                        'options' => ['A' => '88', 'B' => '96', 'C' => '104', 'D' => '112'],
                        'correct_answer' => 'B',
                    ],
                ],
            ])
            ->assertSessionHasErrors('questions');

        $this->assertDatabaseCount('questions', 0);
    }

    public function test_pesan_kustom_muncul_walau_rule_dasar_gagal(): void
    {
        // `after()` pernah memakai `validated()`, yang melempar begitu ada satu
        // rule dasar gagal — sehingga semua pesan kustom hilang diam-diam.
        $this->parseAsGuru($this->validLines());

        $this->actingAs($this->guru)
            ->post(route('questions.import.store'), [
                'subject_id' => $this->subject->id,
                'questions' => [
                    0 => [
                        'keep' => '1',
                        'type' => QuestionType::MultipleChoice->value,
                        'text' => '',            // rule dasar gagal (required)
                        'points' => '10',
                        'options' => ['A' => '88'],
                        'correct_answer' => null,
                    ],
                ],
            ])
            ->assertSessionHasErrors([
                'questions.0.text',
                'questions.0.options',
                'questions.0.correct_answer',
            ]);
    }

    // ----------------------------- teks hasil import -----------------------------

    public function test_teks_hasil_import_tidak_dibungkus_tag_p(): void
    {
        /*
         * `question.text` adalah TEKS POLOS: ruang ujian merendernya dengan
         * `{{ }}` + `whitespace-pre-line`, dan pratinjau menampilkannya apa
         * adanya di textarea. Dulu parser selalu emits `<p>...</p>` sehingga
         * guru harus menghapus tag itu manual dan siswa melihat `<p>` literal.
         */
        $questions = (new WordQuestionParser)->parse($this->docxUpload($this->validLines())->getRealPath());

        $this->assertCount(2, $questions);
        $this->assertSame('Berapa hasil dari 12 × 8?', $questions[0]['text']);
        $this->assertSame('Jelaskan proses fotosintesis secara singkat.', $questions[1]['text']);

        foreach ($questions as $row) {
            $this->assertStringNotContainsString('<p>', $row['text']);
            $this->assertStringNotContainsString('</p>', $row['text']);
            $this->assertStringNotContainsString('<br>', $row['text']);
        }

        // Opsi pun tetap polos satu baris.
        foreach ($questions[0]['options'] as $option) {
            $this->assertStringNotContainsString('<', $option);
        }
    }

    // ----------------------------- util -----------------------------

    /**
     * Control "berhasil" (successful controls) dari sebuah form HTML — sama
     * dengan yang actually dikirim peramban: yang punya `name`, tidak
     * `disabled`, dan (untuk checkbox/radio) yang tercentang.
     *
     * Dipakai test alur simpan supaya request-nya benar-benar melewati parser
     * variabel PHP, bukan sekadar array PHP yang diinjeksi langsung.
     *
     * @return array<string, string>
     */
    private function successfulControls(string $html): array
    {
        $document = new DOMDocument;
        $previous = libxml_use_internal_errors(true);

        try {
            $document->loadHTML('<?xml encoding="utf-8" ?>'.$html, LIBXML_NOWARNING | LIBXML_NOERROR);
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($previous);
        }

        $xpath = new DOMXPath($document);
        $query = '//form[@data-import-preview-form]//input'
            .' | //form[@data-import-preview-form]//textarea'
            .' | //form[@data-import-preview-form]//select';

        $controls = [];

        foreach ($xpath->query($query) ?: [] as $node) {
            if (! $node instanceof DOMElement || ! $node->hasAttribute('name')) {
                continue;
            }

            if ($node->hasAttribute('disabled')) {
                continue;
            }

            $name = $node->getAttribute('name');

            if ($node instanceof DOMElement && $node->tagName === 'input') {
                $type = strtolower($node->getAttribute('type') ?: 'text');

                if (in_array($type, ['submit', 'button', 'reset', 'image', 'file'], true)) {
                    continue;
                }

                if (in_array($type, ['checkbox', 'radio'], true) && ! $node->hasAttribute('checked')) {
                    continue;
                }

                $controls[$name] = $node->hasAttribute('value')
                    ? $node->getAttribute('value')
                    : 'on';

                continue;
            }

            if ($node->tagName === 'textarea') {
                $controls[$name] = $node->textContent;

                continue;
            }

            $options = $node->getElementsByTagName('option');
            $value = null;
            $fallback = null;

            foreach ($options as $option) {
                if (! $option instanceof DOMElement) {
                    continue;
                }

                $optionValue = $option->hasAttribute('value') ? $option->getAttribute('value') : '';

                $fallback ??= $optionValue;

                if ($option->hasAttribute('selected')) {
                    $value = $optionValue;
                    break;
                }
            }

            $controls[$name] = $value ?? $fallback ?? '';
        }

        return $controls;
    }

    /**
     * Path sementara untuk berkas uji (.docx), siap dihapus.
     */
    private function tempPath(): string
    {
        $stub = tempnam(sys_get_temp_dir(), 'cbt');
        $path = $stub.'.docx';
        @unlink($stub);

        return $path;
    }

    /**
     * Guardrail: atribut `class` ganda diabaikan peramban (hanya yang pertama
     * dipakai), sehingga class kondisional yang ditulis `@class()` WAJIB
     * digabung ke dalam satu atribut — kalau tidak, outline merahnya tak
     * pernah tampil padahal string-nya ada di HTML.
     */
    private function assertNoDuplicateClassAttribute(string $html, string $where): void
    {
        $count = preg_match_all('/<[a-z][^>]*\sclass="[^"]*"[^>]*\sclass="/i', $html);

        $this->assertSame(0, $count, "{$where}: {$count} elemen punya atribut class ganda");
    }

    /**
     * Bentuk data `errors` yang benar-benar tersimpan di session.
     *
     * `Store::prepareErrorBagForSerialization()` menulis ViewErrorBag sebagai
     * `['default' => ['format' => …, 'messages' => …]]`, dan hanya bentuk
     * inilah yang bisa dimarant ulang oleh `Store::marshalErrorBag()` saat
     * request berikutnya. Jadi bentuklah yang sama, bukan objek ViewErrorBag.
     *
     * @param  array<string, string>  $messages
     * @return array{default: array{format: string, messages: array<string, list<string>>}}
     */
    private function errorBag(array $messages): array
    {
        return [
            'default' => [
                'format' => (new MessageBag)->getFormat(),
                'messages' => array_map(static fn (string $m): array => [$m], $messages),
            ],
        ];
    }

    /**
     * Berkas .docx dengan word/document.xml rusak (teks mentah berisi "<").
     *
     * @param  array<int, mixed>  $lines
     */
    private function brokenDocxPath(array $lines): string
    {
        $previous = Settings::isOutputEscapingEnabled();
        Settings::setOutputEscapingEnabled(false);

        try {
            $phpWord = new PhpWord;
            $section = $phpWord->addSection();

            foreach ($lines as $line) {
                if (is_string($line)) {
                    $section->addText($line);
                } elseif (isset($line['split']) && is_array($line['split'])) {
                    [$marker, $rest] = $line['split'];
                    $run = $section->addTextRun();
                    $run->addText($marker, []);
                    $run->addText($rest, ['bold' => true]);
                }
            }

            $path = $this->tempPath();
            IOFactory::createWriter($phpWord, 'Word2007')->save($path);
        } finally {
            Settings::setOutputEscapingEnabled($previous);
        }

        return $path;
    }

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
