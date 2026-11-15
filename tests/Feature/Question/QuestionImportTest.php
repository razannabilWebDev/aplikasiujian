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
use PhpOffice\PhpWord\Style;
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
     * @param  array<string, list<array<string, mixed>>>  $numberingStyles  nama style => level numbering
     */
    private function docxUpload(array $lines, ?string $imagePath = null, array $numberingStyles = []): UploadedFile
    {
        $phpWord = new PhpWord;
        $section = $phpWord->addSection();

        foreach ($numberingStyles as $name => $levels) {
            Style::addNumberingStyle($name, ['type' => 'multilevel', 'levels' => $levels]);
        }

        foreach ($lines as $line) {
            if (is_string($line)) {
                $section->addText($line);
            } elseif (isset($line['run']) && is_array($line['run'])) {
                // Satu paragraf ber-Shift+Enter: teks + TextBreak di dalam
                // TextRun yang SAMA — pola dokumen nyata ("Bacalah berikut!"
                // lalu baris kutipan/pantun di paragraf yang sama).
                $run = $section->addTextRun();

                foreach ($line['run'] as $runIndex => $part) {
                    $run->addText((string) $part);

                    if ($runIndex < count($line['run']) - 1) {
                        $run->addTextBreak();
                    }
                }
            } elseif (isset($line['list'])) {
                // Butir daftar otomatis Word: nomor/huruf hanya ada di
                // metadata numbering, tidak di teks paragraf.
                $section->addListItem(
                    (string) $line['list']['text'],
                    (int) ($line['list']['depth'] ?? 0),
                    null,
                    (string) $line['list']['style'],
                );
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
     * Definisi level numbering Word sederhana untuk pengujian daftar otomatis.
     *
     * @param  list<string>  $formats  format per level, mis. ['decimal', 'upperLetter']
     * @return list<array<string, mixed>>
     */
    private function numberingLevels(array $formats): array
    {
        $levels = [];

        foreach ($formats as $depth => $format) {
            $levels[] = [
                'level' => $depth,
                'format' => $format,
                'text' => '%'.($depth + 1).'.',
                'start' => 1,
                'left' => 360 * ($depth + 1),
                'hanging' => 360,
            ];
        }

        return $levels;
    }

    /**
     * Butir daftar otomatis untuk `docxUpload()`.
     *
     * @return array{list: array{style: string, depth: int, text: string}}
     */
    private function listItem(string $style, string $text, int $depth = 0): array
    {
        return ['list' => ['style' => $style, 'depth' => $depth, 'text' => $text]];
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

        $this->assertCount(6, $questions);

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

        // PG 3 — soal dengan tabel data + opsi berbentuk tabel 2 kolom.
        $this->assertSame(QuestionType::MultipleChoice->value, $questions[4]['type']);
        $this->assertSame(['A', 'B', 'C', 'D'], array_keys($questions[4]['options']));
        $this->assertSame('C', $questions[4]['key']);
        $this->assertStringContainsString('Perhatikan tabel harga', $questions[4]['text']);
        $this->assertStringContainsString('Buku', $questions[4]['text']);
        $this->assertStringContainsString('Pensil', $questions[4]['text']);

        // PG 4 (soal 6) — opsinya memakai daftar huruf otomatis Word.
        $this->assertSame(QuestionType::MultipleChoice->value, $questions[5]['type']);
        $this->assertSame(['A', 'B', 'C', 'D'], array_keys($questions[5]['options']));
        $this->assertSame('Matahari', $questions[5]['options']['D']);
        $this->assertSame('D', $questions[5]['key']);

        // Skor: soal 3 & 4 membawa skor inline ("Skor: 25"); sisanya dari
        // daftar bernomor di akhir dokumen ("Skor: 1. 10, 2. 10, 5. 10, 6. 10").
        $this->assertSame(10, $questions[0]['points']);
        $this->assertSame(10, $questions[1]['points']);
        $this->assertSame(25, $questions[2]['points']);
        $this->assertSame(25, $questions[3]['points']);
        $this->assertSame(10, $questions[4]['points']);
        $this->assertSame(10, $questions[5]['points']);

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

    public function test_parser_mengenali_soal_berparagraf_multibaris_sebagai_soal_baru(): void
    {
        /*
         * Regresi kasus nyata: dokumen 30 butir terbaca hanya 16 karena
         * paragraf soal ber-Shift+Enter ("Bacalah pantun berikut!" + baris
         * pantunnya DI DALAM paragraf yang sama) gagal cocok dengan regex
         * `matchQuestionStart()` yang memakai `$` tanpa flag /m — teks soal
         * diserap butir sebelumnya, dan opsi/kunci/skornya menempel ke
         * butir yang salah.
         */
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Penulisan kata baku yang tepat adalah ....',
                'A. Apotik',
                'B. Apotek',
                'C. Apotikh',
                'D. Apoteek',
                'Kunci Jawaban: B',
                'Skor: 2',
                ['run' => [
                    '2. Bacalah pantun berikut!',
                    'Jalan-jalan ke Kota Blitar,',
                    'Jangan lupa membeli sukun.',
                ]],
                'A. 1 dan 2',
                'B. 2 dan 3',
                'C. 3 dan 4',
                'D. 1 dan 4',
                'Kunci Jawaban: A',
                'Skor: 5',
                '3. Jelaskan pesan yang terkandung dalam pantun di atas.',
                'Skor: 10',
            ])->getRealPath(),
        );

        $this->assertCount(3, $questions);

        /*
         * Butir ber-paragraf multibaris tetap butir TERSENDIRI, dan SEMUA
         * barisnya ikut jadi teks soal.
         */
        $this->assertSame(2, $questions[1]['number']);
        $this->assertStringContainsString('Bacalah pantun berikut!', $questions[1]['text']);
        $this->assertStringContainsString('Jalan-jalan ke Kota Blitar,', $questions[1]['text']);
        $this->assertStringContainsString('Jangan lupa membeli sukun.', $questions[1]['text']);
        $this->assertSame(
            ['A' => '1 dan 2', 'B' => '2 dan 3', 'C' => '3 dan 4', 'D' => '1 dan 4'],
            $questions[1]['options'],
        );
        $this->assertSame('A', $questions[1]['key']);
        $this->assertSame(5, $questions[1]['points']);

        // Tidak ada kontaminasi: kunci/skor butir lain tetap miliknya sendiri.
        $this->assertSame('B', $questions[0]['key']);
        $this->assertSame(2, $questions[0]['points']);
        $this->assertSame(QuestionType::Essay->value, $questions[2]['type']);
        $this->assertNull($questions[2]['key']);
        $this->assertSame(10, $questions[2]['points']);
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

    // ----------------------------- toleransi format -----------------------------

    public function test_parser_menerima_variasi_penomoran_dan_opsi(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1.Tanpa spasi setelah titik',
                'A.Tanpa spasi',
                'b) Opsi kecil',
                '(C) Opsi dalam kurung',
                'D: Opsi titik dua',
                '2 - Nomor dengan strip',
                'A. Satu',
                'B. Dua',
                'Soal 3) Label soal',
                'a. Satu',
                'b. Dua',
                'No. 4 Tanpa titik setelah nomor',
                'A. Satu',
                'B. Dua',
                '5.',
                'Teks soal pada baris berikutnya.',
                'A. Satu',
                'B. Dua',
                '6)Tanpa spasi setelah kurung',
                'A. Satu',
                'B. Dua',
            ])->getRealPath(),
        );

        $this->assertCount(6, $questions);

        $this->assertStringContainsString('Tanpa spasi setelah titik', $questions[0]['text']);
        $this->assertSame(['A', 'B', 'C', 'D'], array_keys($questions[0]['options']));
        $this->assertSame('Tanpa spasi', $questions[0]['options']['A']);

        $this->assertStringContainsString('Nomor dengan strip', $questions[1]['text']);
        $this->assertStringContainsString('Label soal', $questions[2]['text']);
        $this->assertSame(['A', 'B'], array_keys($questions[2]['options']));

        $this->assertStringContainsString('Tanpa titik setelah nomor', $questions[3]['text']);

        // Penanda nomor di baris sendiri: teks menyusul di baris berikutnya.
        $this->assertStringContainsString('Teks soal pada baris berikutnya.', $questions[4]['text']);
        $this->assertSame(['A', 'B'], array_keys($questions[4]['options']));

        $this->assertStringContainsString('Tanpa spasi setelah kurung', $questions[5]['text']);
    }

    public function test_parser_menerima_kunci_inline_variatif_dan_penanda_opsi(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Soal satu',
                'A. 88',
                'B. 96 (kunci)',
                'C. 104',
                '2. Soal dua',
                'A. Satu',
                'B. Dua *',
                '3. Soal tiga',
                'A. Satu',
                'B. Dua ✓',
                '4. Soal empat',
                'A. Satu',
                'B. Dua',
                'Kunci: b',
                '5. Soal lima',
                'A. Satu',
                'B. Dua',
                'Jawaban Benar: (B)',
                '6. Soal enam (uraian)',
            ])->getRealPath(),
        );

        $this->assertCount(6, $questions);

        // Penanda kunci di baris opsi.
        $this->assertSame('B', $questions[0]['key']);
        $this->assertSame('96', $questions[0]['options']['B']);
        $this->assertSame('B', $questions[1]['key']);
        $this->assertSame('Dua', $questions[1]['options']['B']);
        $this->assertSame('B', $questions[2]['key']);
        $this->assertSame('Dua', $questions[2]['options']['B']);

        // Kunci inline huruf kecil dan dalam kurung.
        $this->assertSame('B', $questions[3]['key']);
        $this->assertSame('B', $questions[4]['key']);

        $this->assertSame(QuestionType::Essay->value, $questions[5]['type']);
        $this->assertNull($questions[5]['key']);

        // Penanda "(kunci)" / "*" / "✓" tidak boleh ikut jadi teks opsi.
        foreach ($questions as $question) {
            foreach ($question['options'] as $option) {
                $this->assertStringNotContainsString('(kunci)', $option);
                $this->assertStringNotContainsString('✓', $option);
            }
        }
    }

    public function test_parser_memeta_kunci_global_bernomor_ke_nomor_soal_asli(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '3. Soal tiga',
                'A. Satu',
                'B. Dua',
                '7. Soal tujuh',
                'A. Satu',
                'B. Dua',
                '10. Soal sepuluh',
                'A. Satu',
                'B. Dua',
                'Kunci Jawaban: 10. B, 3. A',
            ])->getRealPath(),
        );

        $this->assertCount(3, $questions);

        // Nomor tidak berurutan, pemetaan tetap memakai nomor asli soal.
        $this->assertSame('A', $questions[0]['key']);
        $this->assertNull($questions[1]['key']);
        $this->assertSame('B', $questions[2]['key']);
    }

    public function test_parser_menerima_blok_dan_daftar_kunci_global(): void
    {
        $block = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Soal satu',
                'A. Satu',
                'B. Dua',
                '2. Soal dua',
                'A. Satu',
                'B. Dua',
                'KUNCI JAWABAN',
                '1. B',
                '2. A',
            ])->getRealPath(),
        );

        $this->assertCount(2, $block);
        $this->assertSame('B', $block[0]['key']);
        $this->assertSame('A', $block[1]['key']);

        $flat = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Soal satu',
                'A. Satu',
                'B. Dua',
                '2. Soal dua',
                'A. Satu',
                'B. Dua',
                '3. Soal uraian',
                'Kunci Jawaban: B, A',
            ])->getRealPath(),
        );

        $this->assertCount(3, $flat);
        $this->assertSame('B', $flat[0]['key']);
        $this->assertSame('A', $flat[1]['key']);
        $this->assertNull($flat[2]['key']);
    }

    // ----------------------------- skor/poin per soal -----------------------------

    public function test_parser_memeta_skor_global_bernomor_ke_nomor_soal_asli(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '3. Soal tiga',
                'A. Satu',
                'B. Dua',
                '7. Soal tujuh',
                'A. Satu',
                'B. Dua',
                'Skor: 7. 15, 3. 10',
            ])->getRealPath(),
        );

        $this->assertCount(2, $questions);

        // Nomor tidak berurutan — pemetaan memakai nomor asli soal.
        $this->assertSame(10, $questions[0]['points']);
        $this->assertSame(15, $questions[1]['points']);
    }

    public function test_parser_menerima_skor_global_urut_dan_label_poin(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Soal satu',
                'A. Satu',
                'B. Dua',
                '2. Soal dua',
                'A. Tiga',
                'B. Empat',
                '3. Soal tiga',
                'Poin: 10, 20, 30',
            ])->getRealPath(),
        );

        $this->assertCount(3, $questions);

        // Daftar urut dipasang berurutan; label `Poin` setara `Skor`.
        $this->assertSame(10, $questions[0]['points']);
        $this->assertSame(20, $questions[1]['points']);
        $this->assertSame(30, $questions[2]['points']);
    }

    public function test_parser_menerima_blok_skor_dan_skor_inline(): void
    {
        $block = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Soal satu',
                'A. Satu',
                'B. Dua',
                '2. Soal dua',
                'A. Tiga',
                'B. Empat',
                'SKOR',
                '1. 10',
                '2. 20',
            ])->getRealPath(),
        );

        $this->assertCount(2, $block, 'Isi blok skor tidak boleh menjadi soal hantu.');
        $this->assertSame(10, $block[0]['points']);
        $this->assertSame(20, $block[1]['points']);

        $inline = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Soal satu',
                'A. Satu',
                'B. Dua',
                'Skor: 25',
                '2. Soal dua',
                'A. Tiga',
                'B. Empat',
            ])->getRealPath(),
        );

        $this->assertCount(2, $inline);

        // Baris berlabel menempel pada soal yang sedang berjalan.
        $this->assertSame(25, $inline[0]['points']);
        $this->assertNull($inline[1]['points']);
    }

    public function test_parser_skor_inline_menang_atas_skor_global_bernomor(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Soal satu',
                'A. Satu',
                'B. Dua',
                'Skor: 5',
                '2. Soal dua',
                'A. Tiga',
                'B. Empat',
                'Skor: 1. 10, 2. 20',
            ])->getRealPath(),
        );

        $this->assertCount(2, $questions);

        // Skor eksplisit di blok soal menimpa skor global bernomor.
        $this->assertSame(5, $questions[0]['points']);
        $this->assertSame(20, $questions[1]['points']);
    }

    public function test_parser_skor_tidak_sah_diperlakukan_sebagai_teks(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Soal satu',
                'A. Satu',
                'B. Dua',
                '2. Soal dua',
                'A. Tiga',
                'B. Empat',
                'Skor: 1. 10, 2. 150',
            ])->getRealPath(),
        );

        $this->assertCount(2, $questions);

        // Nilai di luar 1–100 membuat seluruh baris ditolak (tidak diambil
        // sebagian — daftar urut tidak boleh bergeser diam-diam); barisnya
        // tetap ada, menempel sebagai teks soal terakhir.
        $this->assertNull($questions[0]['points']);
        $this->assertNull($questions[1]['points']);
        $this->assertStringContainsString('150', $questions[1]['text']);
    }

    public function test_parser_kalimat_berlabel_skor_biasa_tetap_teks(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Soal satu',
                'A. Satu',
                'B. Dua',
                'Skor maksimal ujian ini adalah 100.',
            ])->getRealPath(),
        );

        $this->assertCount(1, $questions);
        $this->assertNull($questions[0]['points']);
        $this->assertStringContainsString('Skor maksimal', $questions[0]['text']);
    }

    // ----------------------------- daftar otomatis Word -----------------------------

    public function test_parser_mengenali_soal_dan_opsi_dari_daftar_otomatis_word(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                $this->listItem('soalOtomatis', 'Ibu kota Indonesia adalah?'),
                $this->listItem('opsiOtomatis', 'Jakarta'),
                $this->listItem('opsiOtomatis', 'Bandung'),
                $this->listItem('opsiOtomatis', 'Surabaya'),
                $this->listItem('opsiOtomatis', 'Medan'),
                $this->listItem('soalOtomatis', 'Hasil dari 2 + 3 adalah?'),
                $this->listItem('opsiOtomatis', '4'),
                $this->listItem('opsiOtomatis', '5'),
                $this->listItem('opsiOtomatis', '6'),
                $this->listItem('opsiOtomatis', '7'),
                'Kunci Jawaban: 1. A, 2. B',
            ], null, [
                'soalOtomatis' => $this->numberingLevels(['decimal']),
                'opsiOtomatis' => $this->numberingLevels(['upperLetter']),
            ])->getRealPath(),
        );

        $this->assertCount(2, $questions);

        // Daftar angka otomatis = nomor soal; nomor aslinya tetap 1 dan 2
        // sehingga kunci bernomor cocok.
        $this->assertSame(['A' => 'Jakarta', 'B' => 'Bandung', 'C' => 'Surabaya', 'D' => 'Medan'], $questions[0]['options']);
        $this->assertSame('A', $questions[0]['key']);

        // Daftar huruf yang sama dipakai ulang untuk soal kedua: label harus
        // mulai dari A lagi, bukan lanjut E/F/G/H seperti counter Word.
        $this->assertSame(['A' => '4', 'B' => '5', 'C' => '6', 'D' => '7'], $questions[1]['options']);
        $this->assertSame('B', $questions[1]['key']);
    }

    public function test_parser_mengenali_daftar_otomatis_bertingkat(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                $this->listItem('multilevel', 'Soal satu', 0),
                $this->listItem('multilevel', 'Opsi satu A', 1),
                $this->listItem('multilevel', 'Opsi satu B', 1),
                $this->listItem('multilevel', 'Soal dua', 0),
                $this->listItem('multilevel', 'Opsi dua A', 1),
                $this->listItem('multilevel', 'Opsi dua B', 1),
                $this->listItem('multilevel', 'Opsi dua C', 1),
            ], null, [
                'multilevel' => $this->numberingLevels(['decimal', 'upperLetter']),
            ])->getRealPath(),
        );

        $this->assertCount(2, $questions);

        $this->assertSame(['A' => 'Opsi satu A', 'B' => 'Opsi satu B'], $questions[0]['options']);
        $this->assertSame(['A' => 'Opsi dua A', 'B' => 'Opsi dua B', 'C' => 'Opsi dua C'], $questions[1]['options']);
        $this->assertStringContainsString('Soal dua', $questions[1]['text']);
    }

    public function test_parser_mengenali_opsi_bernomon_dari_daftar_otomatis(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Manakah yang termasuk bilangan prima?',
                $this->listItem('opsiAngka', '2'),
                $this->listItem('opsiAngka', '3'),
                $this->listItem('opsiAngka', '4'),
                'Kunci Jawaban: B',
            ], null, [
                'opsiAngka' => $this->numberingLevels(['decimal']),
            ])->getRealPath(),
        );

        $this->assertCount(1, $questions);
        $this->assertSame(QuestionType::MultipleChoice->value, $questions[0]['type']);
        $this->assertSame(['A' => '2', 'B' => '3', 'C' => '4'], $questions[0]['options']);
        $this->assertSame('B', $questions[0]['key']);
    }

    public function test_parser_tidak_menganggap_daftar_angka_panjang_sebagai_opsi(): void
    {
        $lines = ['1. Soal uraian pertama'];

        // Enam butir daftar angka = daftar soal yang dimulai ulang, bukan opsi.
        foreach (['Soal dua', 'Soal tiga', 'Soal empat', 'Soal lima', 'Soal enam', 'Soal tujuh'] as $text) {
            $lines[] = $this->listItem('soalPanjang', $text);
        }

        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload($lines, null, [
                'soalPanjang' => $this->numberingLevels(['decimal']),
            ])->getRealPath(),
        );

        $this->assertCount(7, $questions);

        foreach ($questions as $question) {
            $this->assertSame([], $question['options']);
            $this->assertSame(QuestionType::Essay->value, $question['type']);
        }

        $this->assertStringContainsString('Soal tujuh', $questions[6]['text']);
    }

    public function test_parser_membiarkan_daftar_bullet_sebagai_teks_soal(): void
    {
        $questions = (new WordQuestionParser)->parse(
            $this->docxUpload([
                '1. Sebutkan hal berikut:',
                $this->listItem('bulletSoal', 'Poin pertama'),
                $this->listItem('bulletSoal', 'Poin kedua'),
            ], null, [
                'bulletSoal' => $this->numberingLevels(['bullet']),
            ])->getRealPath(),
        );

        $this->assertCount(1, $questions);
        $this->assertSame([], $questions[0]['options']);
        $this->assertSame(QuestionType::Essay->value, $questions[0]['type']);
        $this->assertStringContainsString('Poin pertama', $questions[0]['text']);
        $this->assertStringContainsString('Poin kedua', $questions[0]['text']);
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

    public function test_pratinjau_mengisi_poin_dari_skor_dokumen(): void
    {
        $this->parseAsGuru([
            '1. Soal satu',
            'A. Satu',
            'B. Dua',
            'Skor: 25',
            '2. Soal dua',
            'A. Tiga',
            'B. Empat',
        ]);

        $html = $this->actingAs($this->guru)->get(route('questions.import.preview'))->getContent();

        // Field Poin di pratinjau di-seed dari skor dokumen; butir tanpa
        // skor gugur ke nilai bawaan 10.
        $this->assertMatchesRegularExpression(
            '/name="questions\[0\]\[points\]"[^>]*value="25"/',
            $html,
        );
        $this->assertMatchesRegularExpression(
            '/name="questions\[1\]\[points\]"[^>]*value="10"/',
            $html,
        );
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
