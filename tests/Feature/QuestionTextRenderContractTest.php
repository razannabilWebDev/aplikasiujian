<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamQuestion;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Services\ExamSessionService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

/**
 * Kontrak render teks soal (Ronde A, item A1).
 *
 * `HtmlSanitizer` dirancang sebagai pagar BERLAPIS:
 *
 *  - Pagar pertama, saat menulis: `QuestionBankService::create()/update()`
 *    dan `WordQuestionParser` memanggil `HtmlSanitizer::sanitize()`.
 *  - Pagar kedua, saat membaca: `HtmlSanitizer::display()` lewat `{!! !!}`.
 *
 * Pagar kedua hanya berguna kalau SEMUA situs render memakainya. Test ini
 * mengunci tiga lapis, karena masing-masing bisa gagal tanpa terlihat:
 *
 *  1. **Perilaku** — markup yang diizinkan harus benar-benar ter-render di
 *     keempat halaman yang menampilkan teks soal, dan tag berbahaya yang
 *     ditulis *langsung ke database* (simulasi data lama sebelum sanitasi
 *     diterapkan) harus tetap dibuang saat dibaca.
 *  2. **Statis, pagar kedua** — tidak boleh ada `{{ ...->text }}` di luar
 *     `<textarea>`, dan tidak boleh ada `{!! ...->text !!}` tanpa
 *     `HtmlSanitizer::display()`. Ini yang menutup celah "situs render baru
 *     tanpa pagar kedua".
 *  3. **Statis, pembungkus elemen** — teks soal tidak boleh dibungkus
 *     `<p>`.
 *
 * ⚠️ Dua hal yang sering disalahpahami soal file ini:
 *
 *  - Teks soal sengaja ditulis lewat `DB::table()`, bukan lewat factory,
 *    supaya benar-benar melewati pagar pertama. Kalau teks masuk lewat
 *    Eloquent dan suatu saat model punya mutator sanitasi, test ini berhenti
 *    membuktikan apa pun.
 *
 *  - Pemeriksaan `<p>` dilakukan di SUMBER Blade, bukan di DOM hasil render.
 *    `DOMDocument` milik libxml tidak meniru algoritma konstruksi pohon
 *    HTML5, jadi ia TIDAK menutup `<p>` saat menemukan `<p>` dalam, dan
 *    test berbasis DOM akan hijau padahal peramban salah render.
 */
class QuestionTextRenderContractTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Markup yang DIIZINKAN sanitizer (`<p>`, `<strong>`, `<ul>`, `<li>`,
     * `<b>`) bercampur dengan `<script>` yang TIDAK diizinkan.
     */
    private const TEKS_SOAL = '<p>Hitung <strong>luas</strong> segitiga.</p>'
        .'<ul><li>tinggi <b>4</b> cm</li></ul>'
        .'<script>alert(1)</script>';

    private User $guru;

    private User $siswa;

    private Subject $subject;

    private Question $question;

    private Exam $exam;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = User::factory()->guru()->create(['name' => 'Guru Render']);
        $this->siswa = User::factory()->siswa()->create();
        $this->subject = Subject::factory()->create(['name' => 'Matematika']);

        $this->question = Question::factory()->create([
            'subject_id' => $this->subject->id,
            'created_by' => $this->guru->id,
            'text' => 'Placeholder akan ditimpa di bawah.',
            'default_points' => 10,
        ]);

        // Pagar pertama sengaja dilewati: ini data "lama" yang hanya bisa
        // diselamatkan oleh `HtmlSanitizer::display()` saat dibaca.
        DB::table('questions')->where('id', $this->question->id)->update([
            'text' => self::TEKS_SOAL,
        ]);

        $this->exam = Exam::factory()->ongoing()->create([
            'subject_id' => $this->subject->id,
            'created_by' => $this->guru->id,
            'title' => 'Ulangan Render',
            'token' => 'RENDER',
            'duration_minutes' => 30,
        ]);

        ExamQuestion::query()->create([
            'exam_id' => $this->exam->id,
            'question_id' => $this->question->id,
            'position' => 1,
            'points' => 10,
        ]);
    }

    /**
     * Keempat halaman yang menampilkan teks soal.
     *
     * @return array<string, callable(): string>
     */
    private function situsRender(): array
    {
        $sesi = app(ExamSessionService::class)->start($this->siswa, $this->exam);

        return [
            'bank soal' => fn (): string => $this->actingAs($this->guru)
                ->get(route('questions.index'))->getContent(),

            'pemilih soal ujian' => fn (): string => $this->actingAs($this->guru)
                ->get(route('exams.create'))->getContent(),

            'ruang ujian siswa' => fn (): string => $this->actingAs($this->siswa)
                ->get(route('exam.room', $sesi))->getContent(),

            'drilldown nilai' => fn (): string => $this->actingAs($this->guru)
                ->get(route('reports.session', $sesi))->getContent(),
        ];
    }

    /**
     * @return array<string, array{string}>
     */
    public static function situsProvider(): array
    {
        return [
            'bank soal' => ['bank soal'],
            'pemilih soal ujian' => ['pemilih soal ujian'],
            'ruang ujian siswa' => ['ruang ujian siswa'],
            'drilldown nilai' => ['drilldown nilai'],
        ];
    }

    /**
     * Markup yang diizinkan HARUS muncul sebagai markup sungguhan.
     *
     * Kalau ada situs yang masih `{{ }}`, hasilnya `&lt;strong&gt;` dan
     * pembaca justru melihat tag markup mentah.
     */
    #[DataProvider('situsProvider')]
    public function test_markup_yang_diizinkan_ter_render_sebagai_markup(string $situs): void
    {
        $html = $this->situsRender()[$situs]();

        $this->assertStringContainsString(
            '<p>Hitung <strong>luas</strong> segitiga.</p>',
            $html,
            "[$situs] markup yang diizinkan harus ter-render, bukan di-escape."
        );

        $this->assertStringContainsString(
            '<li>tinggi <b>4</b> cm</li>',
            $html,
            "[$situs] format bertingkat harus ikut ter-render."
        );

        $this->assertStringNotContainsString(
            '&lt;strong&gt;',
            $html,
            "[$situs] masih ada `{{ }}`: pembaca melihat tag mentah, bukan format."
        );
    }

    /**
     * Pagar kedua harus aktif di setiap situs: tag berbahaya yang disimpan
     * langsung ke database harus dibuang SAAT DIBACA, bukan hanya saat
     * disimpan.
     */
    #[DataProvider('situsProvider')]
    public function test_tag_berbahaya_dibuang_saat_dibaca(string $situs): void
    {
        $html = $this->situsRender()[$situs]();

        // `HtmlSanitizer` membuang blok `<script>` beserta ISINYA, jadi
        // `alert(1)` adalah pembeda yang tepat. `assertDontSee('<script')`
        // tidak bisa dipakai: setiap halaman memang punya `<script>` sendiri
        // untuk bundle aplikasi.
        $this->assertStringNotContainsString(
            'alert(1)',
            $html,
            "[$situs] isi blok `<script>` dari data lama bocor ke halaman."
        );

        // Konten teks yang sah tetap utuh: sanitasi boleh membuang markup,
        // bukan isi soal.
        $this->assertStringContainsString(
            'luas',
            $html,
            "[$situs] sanitasi boleh membuang markup, bukan isi soal."
        );
    }

    /**
     * Merapikan sumber Blade supaya siap disapu, lalu kembalikan hanya baris
     * yang benar-benar mencetak teks soal.
     *
     * Dua hal dibuang lebih dulu, karena keduanya memang sah:
     *
     *  - Komentar Blade `{{-- ... --}}`, supaya penjelasan di dalamnya tidak
     *    terhitung sebagai pelanggaran.
     *  - Isi `<textarea>...</textarea>`. Di dalam `<textarea>` `{{ }}` justru
     *    WAJIB: guru harus melihat markup mentah supaya bisa mengeditnya.
     *    Baris pembuka `<textarea>` dan isi `{{ }}`-nya sering berbeda baris,
     *    jadi dicek per-baris akan salah flag.
     *
     * @return array<string, string> "lokasi => isi file"
     */
    private function bladeTeksSoal(): array
    {
        $hasil = [];

        foreach (File::allFiles(resource_path('views')) as $file) {
            if ($file->getExtension() !== 'php') {
                continue;
            }

            $isi = $file->getContents();
            $isi = preg_replace('/\{\{--.*?--\}\}/s', '', $isi) ?? $isi;
            $isi = preg_replace('#<textarea\b[^>]*>.*?</textarea>#is', '', $isi) ?? $isi;

            if (preg_match('/question.*->text/', $isi) !== 1) {
                continue;
            }

            $relatif = str_replace(
                resource_path('views').DIRECTORY_SEPARATOR,
                '',
                $file->getPathname()
            );

            $hasil[$relatif] = $isi;
        }

        return $hasil;
    }

    /**
     * Lapis statis 1: setiap cetakan teks soal harus lewat pagar kedua.
     *
     * Dua pelanggaran yang ditolak:
     *  1. `{{ ...->text }}` di luar `<textarea>` -> markup mentah ke pembaca.
     *  2. `{!! ...->text !!}` tanpa `HtmlSanitizer::display()` -> data lama
     *     tidak disaring saat dibaca (XSS dari data yang sudah tersimpan).
     */
    public function test_semua_situs_render_teks_soal_memakai_pagar_kedua(): void
    {
        $pelanggaran = [];

        foreach ($this->bladeTeksSoal() as $file => $isi) {
            foreach (preg_split('/\R/', $isi) ?: [] as $nomor => $baris) {
                if (preg_match('/question.*->text/', $baris) !== 1) {
                    continue;
                }

                $lokasi = sprintf('%s:%d', $file, $nomor + 1);

                if (preg_match('/\{\{.*question.*->text.*\}\}/', $baris) === 1) {
                    $pelanggaran[] = $lokasi.' - `{{ ...->text }}`: teks soal'
                        .' ter-escape, pembaca melihat tag mentah.';
                }

                if (preg_match('/\{!!.*question.*->text.*!!\}/', $baris) === 1
                    && ! str_contains($baris, 'HtmlSanitizer::display')) {
                    $pelanggaran[] = $lokasi.' - `{!! ...->text !!}` tanpa'
                        .' `HtmlSanitizer::display()`: data lama tidak disaring.';
                }
            }
        }

        $this->assertSame(
            [],
            $pelanggaran,
            "Situs render teks soal yang melewati pagar kedua:\n".implode("\n", $pelanggaran)
        );
    }

    /**
     * Lapis statis 2: pembungkus teks soal tidak boleh `<p>`.
     *
     * Sanitizer mengizinkan tag `<p>`. Peramban menutup `<p>` luar begitu
     * bertemu `<p>` dalam, jadi `line-clamp-2` dan pembatas lebar sel pada
     * elemen luar ikut berhenti bekerja, dan isi sel merembet keluar.
     */
    public function test_pembungkus_teks_soal_bukan_paragraph(): void
    {
        $pelanggaran = [];

        foreach ($this->bladeTeksSoal() as $file => $isi) {
            // `\s*\)?` wajib: sumber Blade Donor menulis
            // `display($question->text) !!}` — ada `)` sebelum `!!}`.
            // Tanpa `)?` pola ini diam-diam tidak pernah cocok dan test
            // hijau tanpa memeriksa apa pun.
            if (preg_match(
                '#<p\b[^>]*>(?:(?!</p>).){0,600}?\{!![^}]*\$question\??->text\s*\)?\s*!!\}(?:(?!</p>).){0,600}?</p>#is',
                $isi,
                $match
            ) === 1) {
                $offset = $match[0];
                $pelanggaran[] = sprintf(
                    '%s - teks soal dibungkus `<p>` di: %s',
                    $file,
                    trim(preg_replace('/\s+/', ' ', substr($offset, 0, 90)) ?? '')
                );
            }
        }

        $this->assertSame(
            [],
            $pelanggaran,
            "Pembungkus `<p>` untuk teks soal:\n".implode("\n", $pelanggaran)
        );
    }
}
