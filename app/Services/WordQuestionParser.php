<?php

declare(strict_types=1);

namespace App\Services;

use App\Enums\QuestionType;
use App\Support\HtmlSanitizer;
use Illuminate\Support\Facades\Storage;
use PhpOffice\PhpWord\Element\AbstractContainer;
use PhpOffice\PhpWord\Element\Endnote;
use PhpOffice\PhpWord\Element\Footer;
use PhpOffice\PhpWord\Element\Footnote;
use PhpOffice\PhpWord\Element\Header;
use PhpOffice\PhpWord\Element\Image;
use PhpOffice\PhpWord\Element\ListItem;
use PhpOffice\PhpWord\Element\ListItemRun;
use PhpOffice\PhpWord\Element\Paragraph;
use PhpOffice\PhpWord\Element\PreserveText;
use PhpOffice\PhpWord\Element\Table;
use PhpOffice\PhpWord\Element\Text as WordText;
use PhpOffice\PhpWord\Element\TextBox;
use PhpOffice\PhpWord\Element\TextBreak;
use PhpOffice\PhpWord\Element\TextRun;
use PhpOffice\PhpWord\Element\Title;
use PhpOffice\PhpWord\IOFactory;
use PhpOffice\PhpWord\PhpWord;
use PhpOffice\PhpWord\Settings;
use PhpOffice\PhpWord\Style;
use PhpOffice\PhpWord\Style\ListItem as ListItemStyle;
use PhpOffice\PhpWord\Style\Numbering;
use PhpOffice\PhpWord\Style\NumberingLevel;
use RuntimeException;
use ZipArchive;

/**
 * Ekstraksi butir soal dari dokumen Microsoft Word (.docx) — PRD § 2C
 * (Import Word) + `skills/docx_question_import.md`.
 *
 * Alur:
 *   1. Baca dokumen via PhpWord menjadi blok paragraf (teks + gambar).
 *   2. Deteksi penomoran soal dan opsi memakai regex yang toleran terhadap
 *      variasi penulisan umum (lihat `matchQuestionStart()`/`matchOptionStart()`).
 *   3. Petik baris "Skor: ..." (inline, global urut, global bernomor, atau
 *      blok `SKOR`) dan baris "Kunci Jawaban: ..." (inline, global urut,
 *      global bernomor, blok `KUNCI JAWABAN`, atau penanda di baris opsi).
 *   4. Sanitasi SELURUH teks hasil ekstraksi lewat `HtmlSanitizer::sanitize()`
 *      (tasklist 9.2) — strip_tags dengan whitelist ketat, atribut dibuang.
 *      Reader PhpWord meng-escape teks (`htmlspecialchars`); parser
 *      mengembalikan entitasnya (`html_entity_decode`) agar `HtmlSanitizer`
 *      dapat menyaring markup mentah apa pun (mis. `<script>`) — XSS.
 *   5. Gambar bawaan Word disalin ke `storage/app/public/questions` dan
 *      dipakai sebagai `image_path` butir soal (kolom pertama yang muncul).
 *
 * Template baku (dapat diunduh dari halaman import) hanyalah contoh; parser
 * menerima variasi nomor/opsi/kunci yang lazim. Tabel data ikut menjadi teks
 * soal, sedangkan tabel opsi 2 kolom (huruf | teks) dikenali sebagai opsi.
 */
final class WordQuestionParser
{
    /**
     * Belokan pengaman: satu dokumen maksimal 100 butir soal.
     */
    public const MAX_QUESTIONS = 100;

    /**
     * Baris berlabel kunci: "Kunci Jawaban: B", "Jawaban: (B)",
     * "Answer: B". Grup pertama adalah isi setelah label.
     */
    private const ANSWER_KEY_LABEL_PATTERN = '/^(?:kunci(?:\s*jawaban(?:nya)?)?|jawaban(?:\s*benar)?|answer(?:\s*key)?|answers?)\s*[:.\-)]?\s*(.+)$/iu';

    /**
     * Penanda kunci yang menempel di akhir baris opsi: "(kunci)", "*", "✓".
     */
    private const OPTION_KEY_MARKER_PATTERN = '/\s*(?:\(\s*(?:kunci(?:\s*jawaban)?|jawaban(?:\s*benar)?)\s*\)|\[\s*(?:kunci(?:\s*jawaban)?|jawaban(?:\s*benar)?)\s*\]|[✓✔√*])\s*[.)]?\s*$/iu';

    /**
     * Baris berlabel skor/poin: "Skor: 10", "Poin Soal: 1. 10, 2. 5".
     * Grup pertama adalah isi setelah label. Label `Nilai` sengaja TIDAK
     * diterima — kata itu terlalu sering muncul di kalimat biasa.
     */
    private const SCORE_LABEL_PATTERN = '/^(?:skor|poin)(?:\s*soal)?\s*[:.\-)]?\s*(.+)$/iu';

    /**
     * Parse dokumen docx menjadi butir-butir soal siap pratinjau.
     *
     * @return list<array{
     *     number: int,
     *     type: string,
     *     text: string,
     *     options: array<string, string>,
     *     key: string|null,
     *     points: int|null,
     *     image_path: string|null,
     * }>
     */
    public function parse(string $docxPath): array
    {
        $document = $this->loadDocument($docxPath);
        $blocks = $this->extractBlocks($document);

        // 1) Baris skor global ("Skor: 1. 10, 2. 5") dipetik PALING AWAL.
        //    Isi blok skor seperti "1. 10" memakai pola nomor yang sama dengan
        //    awal soal — kalau tidak dipetik lebih dulu, baris itu sempat
        //    terbaca sebagai soal hantu oleh kunci/segmentasi di bawahnya.
        [$keptBlocks, $globalScores, $scoresByNumber] = $this->collectGlobalScores($blocks);

        // 2) Baris kunci jawaban global ("Kunci Jawaban: B, C, ...") dipetik
        //    dari sisa blok dan dilepas dari alur paragraf. Kunci bernomor
        //    dipasangkan ke nomor soal aslinya; daftar huruf dipasang urut ke
        //    soal yang belum punya kunci sendiri.
        [$keptBlocks, $globalKeys, $keysByNumber] = $this->collectGlobalAnswerKeys($keptBlocks);

        // 3) Segmentasi blok menjadi butir soal.
        $raw = $this->segment($keptBlocks);

        // Rampungkan: nomor urut, skor, kunci, tipe, sanitasi, gambar.
        $questions = [];
        $nextGlobalKey = 0;
        $nextGlobalScore = 0;

        foreach ($raw as $index => $question) {
            $options = $this->finalizeOptions($question['options']);

            $isMultipleChoice = count($options) >= 2;
            $type = $isMultipleChoice
                ? QuestionType::MultipleChoice->value
                : QuestionType::Essay->value;

            /*
             * Urutan prioritas kunci:
             *   1. Kunci di dalam blok soal ("Kunci Jawaban: B").
             *   2. Kunci global bernomor ("1. B, 2. C") → nomor soal asli.
             *   3. Daftar kunci urut ("B, C, D") → soal yang belum punya
             *      kunci, berurutan. Kunci inline tidak menggeser daftar.
             */
            $keyLetter = $question['key']
                ?? ($keysByNumber[$question['source_number']] ?? null);

            if ($keyLetter === null && isset($globalKeys[$nextGlobalKey])) {
                $keyLetter = $globalKeys[$nextGlobalKey];
                $nextGlobalKey++;
            }

            /*
             * Urutan prioritas skor (sama seperti kunci):
             *   1. Skor di dalam blok soal ("Skor: 25").
             *   2. Skor global bernomor ("Skor: 1. 10, 2. 5") → nomor asli.
             *   3. Daftar skor urut ("Skor: 10, 5") → soal yang belum punya
             *      skor, berurutan. Skor inline tidak menggeser daftar.
             */
            $points = $question['points']
                ?? ($scoresByNumber[$question['source_number']] ?? null);

            if ($points === null && isset($globalScores[$nextGlobalScore])) {
                $points = $globalScores[$nextGlobalScore];
                $nextGlobalScore++;
            }

            $correctAnswer = $isMultipleChoice && $keyLetter !== null
                && isset($options[$keyLetter])
                ? $keyLetter
                : null;

            $text = HtmlSanitizer::sanitize($this->joinParagraphs($question['textParts']));
            $imagePath = $question['images'][0] ?? null;

            // Jangan lahirkan "soal hantu": tanpa teks dan tanpa opsi berarti
            // penomoran stray (mis. daftar isi) — dibuang.
            if ($text === '' && $options === []) {
                continue;
            }

            $questions[] = [
                'number' => $index + 1,
                'type' => $type,
                'text' => $text,
                'options' => $options,
                'key' => $correctAnswer,
                'points' => $points,
                'image_path' => $imagePath,
            ];
        }

        if (count($questions) > self::MAX_QUESTIONS) {
            throw new RuntimeException(
                'Terlalu banyak soal terdeteksi (maksimal '.self::MAX_QUESTIONS.' butir). Pecah dokumen menjadi beberapa bagian.',
            );
        }

        return $questions;
    }

    /**
     * Template baku .docx yang bisa diunduh guru — sekaligus contoh yang
     * valid untuk diuji import.
     */
    public function buildTemplate(): PhpWord
    {
        // PhpWord 1.1 menulis teks mentah (writeRaw) saat escaping output
        // nonaktif, sehingga `<`/`&` di dalam teks merusak XML dokumen.
        // Diaktifkan agar template yang diunduh selalu valid & bisa diimpor.
        Settings::setOutputEscapingEnabled(true);

        $phpWord = new PhpWord;
        $section = $phpWord->addSection();

        $section->addTitle('TEMPLATE SOAL — Ujian Digital Aman');
        $section->addText('Template ini hanya CONTOH. Sistem juga menerima variasi penulisan yang umum, jadi Anda tidak wajib menyalin formatnya persis.');
        $section->addText('- Nomor soal: "1. Teks", "1) Teks", "1.Teks", "Soal 1.", "No. 1", atau "1 - Teks". Nomor tidak harus berurutan. Penanda nomor boleh berdiri sendiri di satu baris, teks soal menyusul di baris berikutnya.');
        $section->addText('- Opsi pilihan ganda: "A. teks", "A) teks", "(A) teks", "a. teks", atau tabel 2 kolom (huruf | teks). Huruf A–E. Soal tanpa opsi otomatis menjadi Uraian.');
        $section->addText('- Kunci jawaban: di dalam blok soal ("Kunci Jawaban: B"), di baris opsi ("B. 96 (kunci)", tanda "*", atau "✓"), atau daftar di akhir dokumen ("Kunci Jawaban: 1. B, 2. C, 5. C" / "Kunci Jawaban: B, C").');
        $section->addText('- Skor/poin per soal: "Skor: 25" di dalam blok soal, atau daftar di akhir dokumen ("Skor: 1. 10, 2. 5, 3. 25" / "Skor: 10, 5, 25"). Nilai 1–100; soal tanpa skor memakai nilai bawaan 10.');
        $section->addText('- Tabel: soal boleh memuat tabel data; isi tabel ikut tersimpan sebagai bagian teks soal. Tabel opsi 2 kolom (huruf | teks) juga dikenali.');
        $section->addText('- Daftar otomatis Word: nomor soal "1., 2., 3." dan opsi "A., B., C." hasil Format > Numbering juga dikenali tanpa perlu diketik ulang.');
        $section->addText('- Soal bergambar: sisipkan gambar di dalam blok soal (di bawah teks soal, di antara opsi, atau di dalam tabel). Gambar pertama tiap soal yang disimpan.');
        $section->addText('- Batas unggah: maksimal 100 soal per berkas, berkas maksimal 5 MB (.docx). Satu soal = satu nomor diikuti opsi-opsinya.');
        $section->addTextBreak();

        // Penanda "1." dipisah dari teks soal agar parser bersih memotongnya
        // dari awal baris (penanda tidak ikut tersimpan sebagai isi soal).
        $questionRun = $section->addTextRun();
        $questionRun->addText('1. ');
        $questionRun->addText('Berapa hasil dari 12 × 8?', ['bold' => true]);
        $section->addText('A. 88');
        $section->addText('B. 96');
        $section->addText('C. 104');
        $section->addText('D. 112');
        $section->addTextBreak();

        // Contoh PG bergambar: gambar di sisipkan tepat setelah teks soal,
        // lalu opsi menyusul. Parser menempelkan gambar pertama ke butir ini.
        $imageRun = $section->addTextRun();
        $imageRun->addText('2. ');
        $imageRun->addText('Perhatikan gambar segitiga berikut! Jika alasnya 6 cm dan tingginya 4 cm, berapakah luasnya?', ['bold' => true]);
        $section->addImage($this->templateImagePath(), ['width' => 128, 'height' => 96]);
        $section->addText('A. 10 cm²');
        $section->addText('B. 11 cm²');
        $section->addText('C. 12 cm²');
        $section->addText('D. 24 cm²');
        $section->addTextBreak();

        $essayRun = $section->addTextRun();
        $essayRun->addText('3. ');
        $essayRun->addText('Jelaskan proses fotosintesis secara singkat.', ['bold' => true]);
        // Contoh skor inline: baris berlabel menempel pada soal ini.
        $section->addText('Skor: 25');
        $section->addTextBreak();

        $essayRun = $section->addTextRun();
        $essayRun->addText('4. ');
        $essayRun->addText('Sebutkan tiga contoh perubahan wujud benda beserta contoh kegiatannya.', ['bold' => true]);
        $section->addText('Skor: 25');
        $section->addTextBreak();

        /*
         * Contoh PG dengan tabel: tabel data ikut menjadi bagian teks soal
         * (diratakan per baris oleh parser), lalu opsinya disajikan sebagai
         * tabel 2 kolom "huruf | teks" — bentuk yang juga dikenali parser.
         */
        $tableRun = $section->addTextRun();
        $tableRun->addText('5. ');
        $tableRun->addText('Perhatikan tabel harga alat tulis berikut! Berapa total harga 2 buku dan 2 pensil?', ['bold' => true]);

        $dataTable = $section->addTable(['borderSize' => 6, 'borderColor' => '999999']);
        $dataTable->addRow();
        foreach (['No', 'Barang', 'Harga (Rp)'] as $heading) {
            $dataTable->addCell(1200, ['bgColor' => 'E5E7EB'])->addText($heading, ['bold' => true]);
        }
        foreach ([[1, 'Buku', '2.500'], [2, 'Pensil', '1.000'], [3, 'Penghapus', '1.500']] as $row) {
            $dataTable->addRow();
            $dataTable->addCell(1200)->addText((string) $row[0]);
            $dataTable->addCell(2400)->addText((string) $row[1]);
            $dataTable->addCell(1600)->addText((string) $row[2]);
        }

        $section->addTextBreak();

        $optionTable = $section->addTable(['borderSize' => 6, 'borderColor' => 'CCCCCC']);
        foreach (['A' => 'Rp6.000', 'B' => 'Rp6.500', 'C' => 'Rp7.000', 'D' => 'Rp7.500'] as $label => $text) {
            $optionTable->addRow();
            $optionTable->addCell(600)->addText($label, ['bold' => true]);
            $optionTable->addCell(4000)->addText($text);
        }
        $section->addTextBreak();

        /*
         * Contoh PG dengan opsi berdaftar otomatis Word (Format > Numbering
         * huruf). Penanda "A." tidak pernah masuk teks paragraf — parser
         * membacanya dari metadata daftar, jadi guru tidak perlu mengetik
         * huruf opsi secara manual.
         */
        Style::addNumberingStyle('cbtTemplateOptionList', [
            'type' => 'multilevel',
            'levels' => [
                ['level' => 0, 'format' => 'upperLetter', 'text' => '%1.', 'start' => 1, 'left' => 360, 'hanging' => 360],
            ],
        ]);

        $listRun = $section->addTextRun();
        $listRun->addText('6. ');
        $listRun->addText('Manakah yang termasuk sumber energi terbarukan?', ['bold' => true]);

        foreach (['Batu bara', 'Minyak bumi', 'Gas alam', 'Matahari'] as $option) {
            $section->addListItem($option, 0, null, 'cbtTemplateOptionList');
        }

        $section->addTextBreak();

        $section->addText('Kunci Jawaban: 1. B, 2. C, 5. C, 6. D');
        // Soal 3 & 4 sudah membawa skor inline ("Skor: 25"); daftar bernomor
        // melengkapi sisanya tanpa menimpa skor inline.
        $section->addText('Skor: 1. 10, 2. 10, 5. 10, 6. 10');

        return $phpWord;
    }

    /**
     * Aset contoh gambar untuk template baku (dibaca langsung dari disk,
     * tidak perlu `ext-gd` karena PhpWord menyalin byte-nya ke dalam .docx).
     */
    private function templateImagePath(): string
    {
        $path = resource_path('images/template/segitiga.png');

        if (! is_file($path)) {
            throw new RuntimeException('Aset gambar template tidak ditemukan: '.$path);
        }

        return $path;
    }

    /**
     * Baca dokumen dengan jalur pemulihan (salvage).
     *
     * Dokumen hasil ekspor generator tertentu — atau dokumen yang dibuat
     * PhpWord dengan `Settings::$outputEscapingEnabled = false`, lihat
     * catatan tasklist № 34(b) — memuat karakter `<` / `&` mentah di
     * `word/document.xml`. XML itu jadi tidak well-formed, sehingga
     * `DOMDocument::loadXML()` pada `vendor/phpoffice/phpword/.../XMLReader.php`
     * melempar warning `StartTag: invalid element name`; di dalam Laravel
     * warning itu naik jadi `ErrorException` (HTTP 500). Jadi dokumen
     * keluaran alat lain bisa saja gagal total — perbaiki sekali di sini
     * sebelum menyerah.
     */
    private function loadDocument(string $docxPath): PhpWord
    {
        /*
         * Guard prasyarat platform: .docx itu paket ZIP/OOXML. Tanpa ekstensi
         * `ext-zip` (class ZipArchive) PhpWord tidak dapat membuka paketnya
         * sama sekali — termasuk jalur perbaikan dokumen rusak di bawah.
         * Pesannya dibuat eksplisit supaya kegagalan setup (composer install /
         * php.ini) tidak tersamar sebagai "dokumen rusak". Lihat README.
         */
        if (! class_exists(ZipArchive::class)) {
            throw new RuntimeException(
                'Server tidak mengaktifkan ekstensi PHP "zip" (ZipArchive) yang '
                .'dibutuhkan untuk membaca berkas .docx. Aktifkan extension=zip '
                .'pada php.ini (jalankan `php -m` untuk memeriksa), lalu coba lagi.',
            );
        }

        /*
         * Guard lebih dulu: .docx itu paket OOXML, yaitu ZIP yang diawali
         * signature "PK". Kalau bukan, perbaikan XML tidak akan menolong dan
         * pesan "XML rusak" justru menyesatkan — dokumen .doc lama, RTF, atau
         * PDF yang hanya dipaksa ber ekstensi .docx harus disuruh dikonversi.
         */
        if (! $this->isZipPackage($docxPath)) {
            throw new RuntimeException('Dokumen bukan file Word (.docx) yang valid.');
        }

        $document = $this->readDocument($docxPath);

        if ($document !== null) {
            return $document;
        }

        $repaired = $this->repairDocument($docxPath);

        if ($repaired !== null) {
            try {
                $document = $this->readDocument($repaired);
            } finally {
                // Reader PhpWord menyalin media ke direktori temp-nya sendiri
                // saat load, jadi berkas perbaikan boleh langsung dibuang.
                @unlink($repaired);
            }

            if ($document !== null) {
                return $document;
            }
        }

        throw new RuntimeException(
            'Dokumen .docx tidak dapat dibaca: isi word/document.xml rusak '
            .'(karakter "<" atau "&" pada teks tidak di-escape). '
            .'Buka lalu simpan ulang dokumen dari Microsoft Word '
            .'(File → Save As → Word Document .docx), lalu unggah kembali.',
        );
    }

    /**
     * True bila berkas benar-benar paket ZIP — bukan .doc (OLE2), RTF, atau
     * PDF yang hanya dipaksa ber ekstensi .docx.
     */
    private function isZipPackage(string $docxPath): bool
    {
        if (! is_readable($docxPath) || filesize($docxPath) < 2) {
            return false;
        }

        $handle = @fopen($docxPath, 'rb');
        if ($handle === false) {
            return false;
        }

        $signature = fread($handle, 2);
        fclose($handle);

        return $signature === 'PK';
    }

    /**
     * Coba baca dokumen; kembalikan null bila gagal ATAU hasil baca kosong
     * (kasus XML rusak: reader tidak melempar, tapi tidak dapat memetakan
     * satu pun elemen karena DOM-nya null).
     *
     * Warning internal PhpWord sengaja ditelan di sini — keputusan ada di
     * tangan pemanggil (dokumen kosong = gagal), bukan di level warning.
     * Tanpa ini `HandleExceptions` Laravel mengubah warning PHPUnit/CLI
     * menjadi `ErrorException` sebelum logika ini sempat berjalan.
     */
    private function readDocument(string $docxPath): ?PhpWord
    {
        set_error_handler(static fn (): bool => true);

        try {
            $document = IOFactory::load($docxPath);
        } catch (\Throwable) {
            $document = null;
        } finally {
            restore_error_handler();
        }

        if (! $document instanceof PhpWord || $this->isEmptyDocument($document)) {
            return null;
        }

        return $document;
    }

    /**
     * Dokumen tanpa satu pun elemen paragraf/tabel/gambar = tidak ada
     * yang bisa diekstrak.
     */
    private function isEmptyDocument(PhpWord $document): bool
    {
        foreach ($document->getSections() as $section) {
            if ($section->getElements() !== []) {
                return false;
            }
        }

        return true;
    }

    /**
     * Tulis ulang .docx dengan seluruh part XML di-escape ulang, lalu
     * kembalikan path berkas hasil perbaikan (null bila tidak memungkinkan).
     */
    private function repairDocument(string $docxPath): ?string
    {
        if (! class_exists(ZipArchive::class)) {
            return null;
        }

        $source = new ZipArchive;
        if ($source->open($docxPath) !== true) {
            return null;
        }

        $stub = tempnam(sys_get_temp_dir(), 'cbt-repair');
        if ($stub === false) {
            $source->close();

            return null;
        }

        $target = $stub.'.docx';
        @unlink($stub);

        $targetZip = new ZipArchive;
        if ($targetZip->open($target, ZipArchive::CREATE | ZipArchive::OVERWRITE) !== true) {
            $source->close();
            @unlink($target);

            return null;
        }

        // Hanya part XML yang di-escape ulang; media (gambar/font) diteruskan
        // mentah agar byte-nya tidak berubah.
        for ($index = 0; $index < $source->numFiles; $index++) {
            $name = $source->getNameIndex($index);
            if ($name === false) {
                continue;
            }

            $contents = $source->getFromIndex($index);
            if ($contents === false) {
                continue;
            }

            $targetZip->addFromString(
                $name,
                $this->isXmlPart($name) ? $this->escapeStrayMarkup($contents) : $contents,
            );
        }

        $targetZip->close();
        $source->close();

        return is_file($target) ? $target : null;
    }

    private function isXmlPart(string $name): bool
    {
        return str_ends_with(strtolower($name), '.xml') || str_ends_with(strtolower($name), '.rels');
    }

    /**
     * Escape karakter yang membuat XML tidak well-formed.
     *
     * `<` yang tidak memulai tag (mis. `2 < x`) → `&lt;`; `&` yang belum
     * menjadi entity → `&amp;`. Urutan penting: `<` lebih dulu supaya
     * `&lt;` yang baru dibuat tidak ter-escape dua kali (dilindungi
     * negative lookahead pada langkah kedua).
     */
    private function escapeStrayMarkup(string $xml): string
    {
        $escaped = preg_replace('/<(?![a-zA-Z!\/?])/', '&lt;', $xml) ?? $xml;

        return preg_replace(
            '/&(?!(?:[a-zA-Z][a-zA-Z0-9]*|#\d+|#x[0-9a-fA-F]+);)/',
            '&amp;',
            $escaped,
        ) ?? $escaped;
    }

    /**
     * Semua blok paragraf dokumen (header/footer DILEWATI — isinya bukan
     * butir soal). Tabel diratakan per baris (isi sel digabung dengan 2 spasi
     * supaya pola opsi `A   teks` tetap terdeteksi).
     *
     * @return list<array{html: string, plain: string, images: list<string>}>
     */
    private function extractBlocks(PhpWord $document): array
    {
        $blocks = [];

        foreach ($document->getSections() as $section) {
            $this->walkContainer($section, $blocks);
        }

        return $blocks;
    }

    /**
     * @param  list<array{html: string, plain: string, images: list<string>}>  $blocks
     */
    private function walkContainer(AbstractContainer $container, array &$blocks): void
    {
        foreach ($container->getElements() as $element) {
            if ($element instanceof Header || $element instanceof Footer) {
                continue;
            }

            if ($element instanceof Table) {
                $this->walkTable($element, $blocks);

                continue;
            }

            if ($element instanceof Image) {
                $imagePath = $this->persistImage($element);
                $block = ['html' => '', 'plain' => '', 'images' => []];
                if ($imagePath !== null) {
                    $block['images'][] = $imagePath;
                }
                $blocks[] = $block;

                continue;
            }

            if ($element instanceof WordText || $element instanceof PreserveText) {
                $blocks[] = $this->blockFromTextElement($element);

                continue;
            }

            /*
             * Butir daftar otomatis Word ("1." / "a."). Nomor/hurufnya TIDAK
             * ada di teks paragraf — hanya tersimpan sebagai metadata
             * `w:numPr`. Metadata itu disimpan bersama blok agar `segment()`
             * bisa mengenali daftar otomatis sebagai nomor soal atau opsi.
             */
            if ($element instanceof ListItem) {
                $textObject = $element->getTextObject();
                $text = $textObject instanceof WordText
                    ? $this->textWithStyle($textObject)
                    : '';

                $block = [
                    'html' => $text,
                    'plain' => trim($text),
                    'images' => [],
                ];
                $block['list'] = $this->listMetadata($element);
                $blocks[] = $block;

                continue;
            }

            if ($element instanceof ListItemRun) {
                $block = $this->flattenContainer($element);
                $block['list'] = $this->listMetadata($element);
                $blocks[] = $block;

                continue;
            }

            if ($element instanceof AbstractContainer
                && ! $element instanceof Footnote
                && ! $element instanceof Endnote
            ) {
                if ($element instanceof Title) {
                    // Judul (mis. "TEMPLATE SOAL") jadi paragraf sendiri.
                    $blocks[] = $this->flattenContainer($element);
                } elseif ($element instanceof TextBox) {
                    $this->walkContainer($element, $blocks);
                } elseif (
                    $element instanceof TextRun
                    || $element instanceof Paragraph
                ) {
                    $blocks[] = $this->flattenContainer($element);
                } else {
                    // Containers lain di tingkat section (jarang): ditelusuri.
                    $this->walkContainer($element, $blocks);
                }
            }
        }
    }

    /**
     * @param  list<array{html: string, plain: string, images: list<string>}>  $blocks
     */
    private function walkTable(Table $table, array &$blocks): void
    {
        foreach ($table->getRows() as $row) {
            $htmlParts = [];
            $plainParts = [];
            $images = [];

            foreach ($row->getCells() as $cell) {
                $flat = $this->flattenContainer($cell);
                $htmlParts[] = $flat['html'];
                $plainParts[] = $flat['plain'];
                array_push($images, ...$flat['images']);
            }

            $blocks[] = [
                // Sel kosong diberi spasi agar kolom "huruf | teks" tetap
                // terbaca sebagai pola opsi.
                'html' => implode('  ', $htmlParts),
                'plain' => trim(implode('  ', $plainParts)),
                'images' => $images,
            ];
        }
    }

    /**
     * Satukan elemen-elemen dalam satu wadah (paragraf/run/run teks tunggal)
     * menjadi satu blok: html penekanan + teks polos untuk deteksi + gambar.
     *
     * @return array{html: string, plain: string, images: list<string>}
     */
    private function flattenContainer(AbstractContainer $container): array
    {
        $html = '';
        $plain = '';
        $images = [];

        foreach ($container->getElements() as $element) {
            if ($element instanceof WordText || $element instanceof PreserveText) {
                $html .= $this->textWithStyle($element);
                $plain .= $this->textWithStyle($element);
            } elseif ($element instanceof TextBreak) {
                // Pemisah baris (Shift+Enter di Word) disimpan sebagai baris
                // baru, bukan `<br>` — konsisten dengan teks polos di atas.
                $html .= "\n";
                $plain .= "\n";
            } elseif ($element instanceof Image) {
                $imagePath = $this->persistImage($element);
                if ($imagePath !== null) {
                    $images[] = $imagePath;
                }
            } elseif ($element instanceof Footnote || $element instanceof Endnote) {
                // Catatan kaki bukan isi soal.
                continue;
            } elseif ($element instanceof AbstractContainer) {
                $nested = $this->flattenContainer($element);
                $html .= $nested['html'];
                $plain .= $nested['plain'];
                array_push($images, ...$nested['images']);
            }
        }

        return ['html' => $html, 'plain' => trim($plain), 'images' => $images];
    }

    /**
     * Metadata daftar otomatis Word untuk satu butir.
     *
     * Word menyimpan nomor/huruf daftar di `numbering.xml`, bukan di teks
     * paragraf. PhpWord mengeksposnya lewat `ListItemRun::getStyle()` →
     * `getNumStyle()` (nama style `PHPWordList{n}`) dan `getDepth()`.
     * Format level (`decimal`, `upperLetter`, …) diambil dari registry style
     * global yang didaftarkan reader saat `IOFactory::load()`.
     *
     * `getNumId()` sengaja tidak dipakai: nilainya indeks internal yang tidak
     * stabil, sedangkan `numStyle` adalah identitas instance daftar.
     *
     * @return array{style: string|null, depth: int, format: string|null, start: int}
     */
    private function listMetadata(ListItem|ListItemRun $element): array
    {
        $style = $element->getStyle();
        $styleName = $style instanceof ListItemStyle ? $style->getNumStyle() : null;
        $depth = max(0, (int) $element->getDepth());

        $format = null;
        $start = 1;

        if (is_string($styleName) && $styleName !== '') {
            $numbering = Style::getStyle($styleName);
            $level = $numbering instanceof Numbering
                ? ($numbering->getLevels()[$depth] ?? $numbering->getLevels()[0] ?? null)
                : null;

            if ($level instanceof NumberingLevel) {
                $format = $level->getFormat();
                $start = max(1, (int) $level->getStart());
            }
        }

        return [
            'style' => is_string($styleName) && $styleName !== '' ? $styleName : null,
            'depth' => $depth,
            'format' => is_string($format) && $format !== '' ? strtolower($format) : null,
            'start' => $start,
        ];
    }

    /**
     * Blok untuk elemen teks tunggal di tingkat section.
     *
     * @return array{html: string, plain: string, images: list<string>}
     */
    private function blockFromTextElement(WordText|PreserveText $element): array
    {
        return [
            'html' => $this->textWithStyle($element),
            'plain' => trim($this->textWithStyle($element)),
            'images' => [],
        ];
    }

    /**
     * Teks run bawaan Word → teks polos.
     *
     * Reader PhpWord 1.1 meng-escape seluruh teks `w:t` (htmlspecialchars)
     * dan tidak mengekspos gaya font per-run (kembali `[]` saat dibaca ulang),
     * jadi penekanan tebal/miring sengaja tidak dipertahankan. Entitas hasil
     * escape dikembalikan di sini supaya `HtmlSanitizer` bisa menyaring markup
     * mentah apa pun pada tahap rampung.
     */
    private function textWithStyle(WordText|PreserveText $element): string
    {
        $text = html_entity_decode((string) $element->getText(), ENT_QUOTES | ENT_HTML5, 'UTF-8');

        // Non-breaking space (dari Word atau entitas &nbsp;) disamakan dengan
        // spasi biasa supaya pola penomoran/opsi tetap terbaca.
        return str_replace(["\u{00A0}", "\u{202F}"], ' ', $text);
    }

    /**
     * Salin gambar bawaan Word ke disk publik. Path relatif (`questions/..`)
     * dikembalikan, atau null bila biner gambar tidak terbaca.
     */
    private function persistImage(Image $image): ?string
    {
        $bytes = $image->getImageString();

        if ($bytes === null || $bytes === '') {
            $source = $image->getSource();
            if (is_string($source) && is_file($source)) {
                $bytes = file_get_contents($source) ?: null;
            }
        }

        if ($bytes === null || $bytes === '') {
            return null;
        }

        $extension = strtolower((string) $image->getImageExtension());
        if (! in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp'], true)) {
            $extension = 'png';
        }

        $name = 'imported-'.date('YmdHis').'-'.bin2hex(random_bytes(6)).'.'.$extension;
        Storage::disk('public')->put('questions/'.$name, $bytes);

        return 'questions/'.$name;
    }

    /**
     * Petik baris kunci jawaban dari alur paragraf.
     *
     * Tiga bentuk yang dikenali:
     *   - Berlabel & menempel pada soal: "Kunci Jawaban: B" → tetap di alur
     *     agar `segment()` memasangnya ke soal yang sedang berjalan.
     *   - Daftar urut: "Kunci Jawaban: B, C, D" → dipasang urut ke soal yang
     *     belum punya kunci sendiri.
     *   - Blok "KUNCI JAWABAN" berisi pasangan "1. B" / "1 B" → dipasangkan
     *     ke nomor soal ASLI, sehingga nomor tidak wajib berurutan.
     *
     * Kunci berlabel tunggal di akhir dokumen dianggap daftar global supaya
     * dokumen lama (satu baris kunci untuk beberapa soal) tetap terbaca.
     *
     * @param  list<array{html: string, plain: string, images: list<string>}>  $blocks
     * @return array{
     *     0: list<array{html: string, plain: string, images: list<string>}>,
     *     1: list<string>,
     *     2: array<int, string>
     * }
     */
    private function collectGlobalAnswerKeys(array $blocks): array
    {
        $flatKeys = [];
        $keysByNumber = [];
        $kept = [];
        $inKeySection = false;
        $sawQuestion = false;

        foreach ($blocks as $index => $block) {
            $plain = trim($block['plain']);

            if ($plain === '') {
                $kept[] = $block;

                continue;
            }

            // Judul blok kunci: "KUNCI JAWABAN" / "Kunci Jawaban dan Pembahasan".
            if ($this->isAnswerKeyHeading($plain)) {
                $inKeySection = true;

                continue;
            }

            // Baris berlabel: "Kunci Jawaban: ..." / "Answer: ...".
            if (preg_match(self::ANSWER_KEY_LABEL_PATTERN, $plain, $match)) {
                $payload = trim($match[1]);
                $parsed = $this->parseAnswerKeyPayload($payload);

                if ($parsed === null) {
                    // Label dikenali tetapi isinya bukan kunci (mis. kalimat
                    // "Jawaban: uraian bebas") — biarkan sebagai paragraf.
                    $kept[] = $block;

                    continue;
                }

                if ($parsed['byNumber'] !== null) {
                    $keysByNumber += $parsed['byNumber'];

                    continue;
                }

                $letters = $parsed['flat'] ?? [];
                $isBare = (bool) preg_match('/^\(?\s*[A-E]\s*\)?\s*\.?$/iu', $payload);

                /*
                 * Satu huruf tanpa penjelasan adalah kunci inline bila masih
                 * ada soal berikutnya. Di akhir dokumen (atau sebelum soal
                 * pertama) baris itu diperlakukan sebagai daftar global —
                 * perilaku lama untuk "Kunci Jawaban: B" di penutup.
                 */
                $keepInline = $sawQuestion
                    && (! $isBare || $this->hasQuestionStartAfter($blocks, $index));

                if (count($letters) === 1 && $keepInline) {
                    $kept[] = $block;

                    continue;
                }

                foreach ($letters as $letter) {
                    $flatKeys[] = $letter;
                }

                continue;
            }

            // Isi blok kunci: pasangan nomor–huruf atau daftar huruf.
            if ($inKeySection) {
                $parsed = $this->parseAnswerKeyPayload($plain);

                if ($parsed !== null) {
                    if ($parsed['byNumber'] !== null) {
                        $keysByNumber += $parsed['byNumber'];
                    } else {
                        foreach ($parsed['flat'] ?? [] as $letter) {
                            $flatKeys[] = $letter;
                        }
                    }

                    continue;
                }

                // Bukan baris kunci lagi → kembali ke alur paragraf normal.
                $inKeySection = false;
            }

            if ($this->blockStartsQuestion($block)) {
                $sawQuestion = true;
            }

            $kept[] = $block;
        }

        return [$kept, $flatKeys, $keysByNumber];
    }

    /**
     * Apakah blok ini judul blok kunci jawaban (tanpa isi)?
     */
    private function isAnswerKeyHeading(string $plain): bool
    {
        return (bool) preg_match(
            '/^(?:kunci(?:\s*jawaban(?:nya)?)?|jawaban|answer\s*key|answers?)(?:\s*(?:&|dan)\s*pembahasan)?\s*[:.\-]?\s*$/iu',
            trim($plain),
        );
    }

    /**
     * Petik baris skor/poin dari alur paragraf — dijalankan SEBELUM
     * `collectGlobalAnswerKeys()` karena isi blok skor ("1. 10") memakai
     * pola nomor yang sama dengan awal soal.
     *
     * Tiga bentuk yang dikenali:
     *   - Berlabel & menempel pada soal: "Skor: 25" → tetap di alur agar
     *     `segment()` memasangnya ke soal yang sedang berjalan.
     *   - Daftar urut: "Skor: 10, 5, 25" → dipasang urut ke soal yang belum
     *     punya skor.
     *   - Blok "SKOR" berisi pasangan "1. 10" / "1 10" → dipasangkan ke
     *     nomor soal ASLI, sehingga nomor tidak wajib berurutan.
     *
     * @param  list<array{html: string, plain: string, images: list<string>}>  $blocks
     * @return array{
     *     0: list<array{html: string, plain: string, images: list<string>}>,
     *     1: list<int>,
     *     2: array<int, int>
     * }
     */
    private function collectGlobalScores(array $blocks): array
    {
        $flatScores = [];
        $scoresByNumber = [];
        $kept = [];
        $inScoreSection = false;
        $sawQuestion = false;

        foreach ($blocks as $index => $block) {
            $plain = trim($block['plain']);

            if ($plain === '') {
                $kept[] = $block;

                continue;
            }

            // Judul blok skor: "SKOR" / "Poin Soal".
            if ($this->isScoreHeading($plain)) {
                $inScoreSection = true;

                continue;
            }

            // Baris berlabel: "Skor: ..." / "Poin: ...".
            if (preg_match(self::SCORE_LABEL_PATTERN, $plain, $match)) {
                $payload = trim($match[1]);
                $parsed = $this->parseScorePayload($payload);

                if ($parsed === null) {
                    // Label dikenali tetapi isinya bukan daftar skor (mis.
                    // kalimat "Skor maksimal ujian ini 100.") — biarkan.
                    $kept[] = $block;

                    continue;
                }

                if ($parsed['byNumber'] !== null) {
                    $scoresByNumber += $parsed['byNumber'];

                    continue;
                }

                $scores = $parsed['flat'] ?? [];

                /*
                 * Satu skor tunggal adalah skor inline bila masih ada soal
                 * berikutnya (menempel pada soal yang sedang berjalan). Di
                 * akhir dokumen (atau sebelum soal pertama) baris itu
                 * diperlakukan sebagai daftar global — perilaku lama untuk
                 * "Kunci Jawaban: B" di penutup diteruskan ke skor.
                 */
                $keepInline = $sawQuestion
                    && $this->hasQuestionStartAfter($blocks, $index);

                if (count($scores) === 1 && $keepInline) {
                    $kept[] = $block;

                    continue;
                }

                foreach ($scores as $score) {
                    $flatScores[] = $score;
                }

                continue;
            }

            // Isi blok skor: pasangan nomor–skor atau daftar angka.
            if ($inScoreSection) {
                $parsed = $this->parseScorePayload($plain);

                if ($parsed !== null) {
                    if ($parsed['byNumber'] !== null) {
                        $scoresByNumber += $parsed['byNumber'];
                    } else {
                        foreach ($parsed['flat'] ?? [] as $score) {
                            $flatScores[] = $score;
                        }
                    }

                    continue;
                }

                // Bukan baris skor lagi → kembali ke alur paragraf normal.
                $inScoreSection = false;
            }

            if ($this->blockStartsQuestion($block)) {
                $sawQuestion = true;
            }

            $kept[] = $block;
        }

        return [$kept, $flatScores, $scoresByNumber];
    }

    /**
     * Apakah blok ini judul blok skor/poin (tanpa isi)?
     */
    private function isScoreHeading(string $plain): bool
    {
        return (bool) preg_match(
            '/^(?:skor|poin)(?:\s*soal)?\s*[:.\-]?\s*$/iu',
            trim($plain),
        );
    }

    /**
     * Apakah masih ada awal soal setelah blok ke-$index? Baris kunci lain
     * (mis. "2. C" di daftar kunci) maupun baris skor ("Skor: 1. 10") tidak
     * dihitung sebagai soal.
     *
     * @param  list<array{html: string, plain: string, images: list<string>}>  $blocks
     */
    private function hasQuestionStartAfter(array $blocks, int $index): bool
    {
        $total = count($blocks);

        for ($i = $index + 1; $i < $total; $i++) {
            $plain = trim($blocks[$i]['plain']);

            if ($plain === '') {
                continue;
            }

            if ($this->isAnswerKeyHeading($plain)) {
                return false;
            }

            // Baris skor (berlabel maupun isi blok skor) bukan soal.
            if ($this->isScoreHeading($plain)
                || preg_match(self::SCORE_LABEL_PATTERN, $plain)
                || $this->parseScorePayload($plain) !== null) {
                continue;
            }

            if (preg_match(self::ANSWER_KEY_LABEL_PATTERN, $plain)) {
                continue;
            }

            if ($this->parseAnswerKeyPayload($plain) !== null) {
                continue;
            }

            if ($this->blockStartsQuestion($blocks[$i])) {
                return true;
            }
        }

        return false;
    }

    /**
     * Apakah blok ini awal soal? Selain penomoran manual, butir daftar
     * otomatis Word berformat angka juga dihitung sebagai awal soal supaya
     * baris "Kunci Jawaban: B" di antara soal berdaftar tetap diperlakukan
     * sebagai kunci inline, bukan daftar kunci global.
     *
     * @param  array{html: string, plain: string, images: list<string>, list?: array{style: string|null, depth: int, format: string|null, start: int}|null}  $block
     */
    private function blockStartsQuestion(array $block): bool
    {
        $format = $block['list']['format'] ?? null;

        if (is_string($format) && str_starts_with($format, 'decimal')) {
            return true;
        }

        return $this->matchQuestionStart(ltrim($block['plain'])) !== null;
    }

    /**
     * Baca isi kunci jawaban dalam berbagai bentuk.
     *
     * Diterima: "B" / "b" / "(B)" / "B. 96" (satu huruf, boleh dengan
     * penjelasan), "B, C, D" (daftar urut), "1. B, 2. C" / "1-B; 2-C" /
     * "1 B 2 C" (pasangan nomor soal).
     *
     * @return array{flat: list<string>|null, byNumber: array<int, string>|null}|null
     */
    private function parseAnswerKeyPayload(string $payload): ?array
    {
        $text = trim($payload);

        if ($text === '') {
            return null;
        }

        /*
         * 1) Pasangan nomor–huruf. Sisa teks setelah pasangan dipotong;
         *    kalau sisanya masih mengandung huruf berarti baris itu
         *    kalimat biasa, bukan daftar kunci (mis. "1. Berapa hasil...").
         */
        $pairPattern = '/(?<![\p{L}\d])(\d{1,3})\s*(?:[.)\]:\-–—]|\s)\s*\(?([A-E])\)?(?![\p{L}\d])/iu';

        if (preg_match_all($pairPattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            $byNumber = [];
            $cuts = [];

            foreach ($matches as $match) {
                $number = (int) $match[1][0];
                $letter = strtoupper($match[2][0]);

                $byNumber[$number] ??= $letter;
                $cuts[] = [$match[0][1], strlen($match[0][0])];
            }

            // Potong dari belakang supaya offset awal tidak bergeser.
            usort($cuts, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
            $remainder = $text;

            foreach ($cuts as [$offset, $length]) {
                $remainder = substr($remainder, 0, $offset).substr($remainder, $offset + $length);
            }

            if ($byNumber !== [] && ! preg_match('/\p{L}/u', $remainder)) {
                return ['flat' => null, 'byNumber' => $byNumber];
            }
        }

        // 2) Huruf dalam kurung: "(B)" / "(b) penjelasan".
        if (preg_match('/^\(\s*([A-E])\s*\)\s*(.*)$/iu', $text, $match)) {
            return ['flat' => [strtoupper($match[1])], 'byNumber' => null];
        }

        // 3) Daftar huruf: "B, C, D" / "B C D" / "B.C.D".
        if (preg_match('/^([A-E](?:\s*[,;:\/.\s]\s*[A-E])+)\s*\.?$/iu', $text, $match)) {
            preg_match_all('/[A-E]/i', $match[1], $letters);

            return [
                'flat' => array_values(array_unique(array_map('strtoupper', $letters[0]))),
                'byNumber' => null,
            ];
        }

        // 4) Satu huruf, boleh diikuti penjelasan: "B" / "B. 96" / "b) 96".
        if (preg_match('/^([A-E])\s*(?:[.)\]:]\s*(.*))?$/iu', $text, $match)) {
            return ['flat' => [strtoupper($match[1])], 'byNumber' => null];
        }

        return null;
    }

    /**
     * Baca isi skor/poin dalam berbagai bentuk.
     *
     * Diterima: "10" (satu skor), "10, 5, 25" (daftar urut, pemisah `,` `;`
     * `:` `/`), "1. 10, 2. 5" / "1 - 10; 2 - 5" / "1 10 2 5" (pasangan nomor
     * soal–skor, nomor memakai nomor ASLI soal).
     *
     * Setiap skor harus 1–100 (selaras validasi `points` di import & ujian).
     * Bila SATU SAJA entri tidak sah, seluruh payload ditolak (null) dan
     * barisnya diperlakukan sebagai teks biasa — bukan diambil sebagian,
     * supaya daftar urut tidak bergeser diam-diam.
     *
     * Pemisah spasi sengaja TIDAK diterima untuk daftar urut: "10 5 25"
     * ambigu dengan pasangan nomor–skor ("1 10" = soal 1 berpoin 10).
     *
     * @return array{flat: list<int>|null, byNumber: array<int, int>|null}|null
     */
    private function parseScorePayload(string $payload): ?array
    {
        $text = trim($payload);

        if ($text === '') {
            return null;
        }

        /*
         * 1) Pasangan nomor soal–skor. Sisa teks setelah semua pasangan
         *    dipotong tidak boleh memuat huruf maupun angka lagi: huruf
         *    menandai kalimat biasa ("Skor: soal 1-10 mudah"), angka sisa
         *    menandai daftar yang tidak tuntas — lebih aman ditolak daripada
         *    salah dipetakan.
         */
        $pairPattern = '/(?<![\p{L}\d])(\d{1,3})\s*(?:[.)\]:\-–—]|\s)\s*(\d{1,3})(?![\p{L}\d])/u';

        if (preg_match_all($pairPattern, $text, $matches, PREG_SET_ORDER | PREG_OFFSET_CAPTURE) > 0) {
            $byNumber = [];
            $cuts = [];

            foreach ($matches as $match) {
                $number = (int) $match[1][0];
                $score = (int) $match[2][0];

                if ($score < 1 || $score > 100) {
                    $byNumber = [];

                    break;
                }

                $byNumber[$number] ??= $score;
                $cuts[] = [$match[0][1], strlen($match[0][0])];
            }

            if ($byNumber !== []) {
                // Potong dari belakang supaya offset awal tidak bergeser.
                usort($cuts, static fn (array $a, array $b): int => $b[0] <=> $a[0]);
                $remainder = $text;

                foreach ($cuts as [$offset, $length]) {
                    $remainder = substr($remainder, 0, $offset).substr($remainder, $offset + $length);
                }

                if (! preg_match('/[\p{L}\d]/u', $remainder)) {
                    return ['flat' => null, 'byNumber' => $byNumber];
                }
            }
        }

        // 2) Daftar skor urut: "10, 5, 25" / "10; 5; 25".
        if (preg_match('/^(\d{1,3}(?:\s*[,;:\/]\s*\d{1,3})+)\s*\.?$/u', $text, $match)) {
            $scores = array_map('intval', preg_split('/\s*[,;:\/]\s*/', trim($match[1])));

            foreach ($scores as $score) {
                if ($score < 1 || $score > 100) {
                    return null;
                }
            }

            return ['flat' => $scores, 'byNumber' => null];
        }

        // 3) Satu skor: "10" / "10." / "10)".
        if (preg_match('/^(\d{1,3})\s*[.)]?\s*$/u', $text, $match)) {
            $score = (int) $match[1];

            if ($score < 1 || $score > 100) {
                return null;
            }

            return ['flat' => [$score], 'byNumber' => null];
        }

        return null;
    }

    /**
     * Skor eksplisit di dalam blok soal: "Skor: 25" / "Poin: 10".
     */
    private function matchInlineScore(string $plain): ?int
    {
        if (! preg_match(self::SCORE_LABEL_PATTERN, trim($plain), $match)) {
            return null;
        }

        $parsed = $this->parseScorePayload($match[1]);

        if ($parsed === null || $parsed['byNumber'] !== null || count($parsed['flat'] ?? []) !== 1) {
            return null;
        }

        return $parsed['flat'][0];
    }

    /**
     * Segmentasi blok → butir soal mentah (belum disanitasi per-butir).
     *
     * Toleran terhadap variasi penulisan yang umum di dokumen guru:
     * penomoran `1.` / `1)` / `1.Teks` / `Soal 1.` / `1 -`, opsi `A.` /
     * `A)` / `(A)` / `A:` / `a.`, tabel opsi 2 kolom, dan penanda kunci
     * yang menempel di baris opsi.
     *
     * @param  list<array{html: string, plain: string, images: list<string>, list?: array{style: string|null, depth: int, format: string|null, start: int}|null}>  $blocks
     * @return array<int, array{
     *     textParts: list<string>,
     *     images: list<string>,
     *     options: array<int, array{label: string, parts: list<string>}>,
     *     key: string|null,
     *     points: int|null,
     *     source_number: int,
     * }>
     */
    private function segment(array $blocks): array
    {
        $raw = [];
        $question = null;
        $lastQuestionNumber = 0;

        /** @var array<string, int> $listCounters nomor terakhir per "style|depth" */
        $listCounters = [];

        /** @var array<string, true> $questionListStyles daftar yang dipakai sebagai nomor soal */
        $questionListStyles = [];

        /** @var array<string, true> $optionListStyles daftar yang dipakai sebagai opsi */
        $optionListStyles = [];

        foreach ($blocks as $index => $block) {
            $plain = ltrim($block['plain']);

            if (trim($plain) === '') {
                // Blok gambar murni: tetap tempel ke soal berjalan supaya
                // gambar tidak hilang. Teks kosong tidak menyisipkan paragraf.
                if ($question !== null && $block['images'] !== []) {
                    $parts = &$question['textParts'];
                    $this->absorbBlock($question, $block, null, $parts);
                    unset($parts);
                }

                continue;
            }

            // Baris hanya berisi huruf A–E (mis. judul kolom tabel kunci).
            if (preg_match('/^[A-E](?:\s+[A-E]){1,4}$/i', trim($plain))) {
                continue;
            }

            $start = null;
            $option = null;

            // ---- Daftar otomatis Word (nomor/huruf tidak ada di teks) ----
            $list = $block['list'] ?? null;

            if ($list !== null) {
                $listKind = $this->classifyListBlock(
                    $blocks,
                    (int) $index,
                    $list,
                    $question,
                    $questionListStyles,
                    $optionListStyles,
                    $listCounters,
                );

                if ($listKind === 'question') {
                    if ($list['style'] !== null) {
                        $questionListStyles[$list['style']] = true;
                    }

                    // Prefix kosong: penanda nomor tidak pernah ikut ke teks,
                    // jadi tidak ada yang perlu dipotong.
                    $start = [
                        'prefix' => '',
                        'number' => $this->nextListNumber($list, $listCounters, $lastQuestionNumber),
                        'rest' => trim($plain),
                    ];
                } elseif ($listKind === 'option') {
                    if ($list['style'] !== null) {
                        $optionListStyles[$list['style']] = true;
                    }

                    // Label diberikan berurutan A–E per soal (bukan dari
                    // counter Word) agar daftar yang tersambung antar-soal
                    // tetap mulai dari A.
                    $option = ['prefix' => '', 'label' => $this->nextListOptionLabel($question)];
                }
            }

            // ---- Penomoran/opsi yang ditulis manual ----
            if ($start === null && $option === null) {
                $start = $this->matchQuestionStart($plain);

                if ($start === null) {
                    $option = $this->matchOptionStart($plain);
                }
            }

            // ---- Mulai butir soal baru ----
            if ($start !== null) {
                if ($question !== null) {
                    $raw[] = $question;
                }

                $lastQuestionNumber = $start['number'];

                $question = [
                    'textParts' => [],
                    'images' => [],
                    'options' => [],
                    'key' => null,
                    'points' => null,
                    'source_number' => $start['number'],
                ];

                if ($start['rest'] !== '') {
                    $parts = &$question['textParts'];
                    $this->absorbBlock($question, $block, $start['prefix'], $parts);
                    unset($parts);
                } elseif ($block['images'] !== []) {
                    // Penomoran di baris sendiri: teks soal menyusul, gambar
                    // tetap milik soal ini.
                    array_push($question['images'], ...$block['images']);
                }

                continue;
            }

            // ---- Mulai opsi jawaban ----
            if ($option !== null) {
                if ($question === null) {
                    continue;
                }

                $label = $option['label'];

                // Baris opsi dengan label yang sama = lanjutan opsi itu;
                // label baru = opsi baru (A→B→C→…).
                $lastIndex = count($question['options']) - 1;
                if ($question['options'] === [] || $question['options'][$lastIndex]['label'] !== $label) {
                    $question['options'][] = ['label' => $label, 'parts' => []];
                    $lastIndex = count($question['options']) - 1;
                }

                // Penanda kunci menempel di baris opsi: "B. 96 (kunci)",
                // "B. 96 *", "B. 96 ✓". Penanda dibuang dari teks opsi dan
                // labelnya jadi kunci bila belum ada kunci eksplisit.
                $optionBlock = $block;
                if ($this->hasOptionKeyMarker($optionBlock['html'])) {
                    $optionBlock['html'] = $this->removeOptionKeyMarker($optionBlock['html']);
                    $question['key'] ??= $label;
                }

                $parts = &$question['options'][$lastIndex]['parts'];
                $this->absorbBlock($question, $optionBlock, $option['prefix'], $parts);
                unset($parts);

                continue;
            }

            // ---- Paragraf biasa: kunci inline atau lanjutan ----
            if ($question === null) {
                continue;
            }

            $inlineKey = $this->matchInlineAnswerKey($plain);
            if ($inlineKey !== null) {
                // Kunci eksplisit menang atas penanda di baris opsi.
                $question['key'] = $inlineKey;

                continue;
            }

            $inlineScore = $this->matchInlineScore($plain);
            if ($inlineScore !== null) {
                // Skor eksplisit menimpa skor global bernomor/urut. Baris
                // skor dan baris kunci punya label masing-masing, jadi tidak
                // saling merebut baris yang sama.
                $question['points'] = $inlineScore;

                continue;
            }

            // Baris berlabel skor yang gagal diparse tetap teks soal — bukan
            // lanjutan opsi terakhir (label "Skor:" jelas meta-data, bukan
            // bagian opsi).
            $isOption = $question['options'] !== []
                && ! preg_match(self::SCORE_LABEL_PATTERN, trim($plain));

            if ($isOption) {
                $target = &$question['options'][count($question['options']) - 1]['parts'];
            } else {
                $target = &$question['textParts'];
            }

            $this->absorbBlock($question, $block, null, $target);
            unset($target);
        }

        if ($question !== null) {
            $raw[] = $question;
        }

        return $raw;
    }

    /**
     * Tentukan peran satu butir daftar otomatis Word.
     *
     * - Format huruf (`upperLetter`/`lowerLetter`) → opsi A–E.
     * - Format angka (`decimal…`) → soal, KECUALI daftar baru yang muncul di
     *   tengah soal yang belum punya opsi/kunci dan panjangnya 2–5 butir
     *   pendek (pola lazim "opsi bernomor"). Heuristik ini sengaja dibatasi
     *   ketat agar daftar soal yang dimulai ulang tidak ikut jadi opsi.
     * - Bullet/format lain → tetap teks biasa.
     *
     * @param  list<array{html: string, plain: string, images: list<string>, list?: array{style: string|null, depth: int, format: string|null, start: int}|null}>  $blocks
     * @param  array{style: string|null, depth: int, format: string|null, start: int}  $list
     * @param  array{textParts: list<string>, images: list<string>, options: array<int, array{label: string, parts: list<string>}>, key: string|null, points: int|null, source_number: int}|null  $question
     * @param  array<string, true>  $questionListStyles
     * @param  array<string, true>  $optionListStyles
     * @param  array<string, int>  $counters
     */
    private function classifyListBlock(
        array $blocks,
        int $index,
        array $list,
        ?array $question,
        array $questionListStyles,
        array $optionListStyles,
        array $counters,
    ): ?string {
        $format = $list['format'];
        $style = $list['style'];

        if ($format === 'upperletter' || $format === 'lowerletter') {
            if ($question === null || count($question['options']) >= 5) {
                return null;
            }

            if ($style !== null && isset($optionListStyles[$style])) {
                return 'option';
            }

            // Satu butir huruf tunggal lebih mungkin sub-daftar di dalam teks.
            return $this->countListRun($blocks, $index, $list) >= 2 ? 'option' : null;
        }

        if (! is_string($format) || ! str_starts_with($format, 'decimal')) {
            return null;
        }

        if ($style === null || isset($questionListStyles[$style])) {
            return 'question';
        }

        if (isset($optionListStyles[$style])) {
            return 'option';
        }

        // Opsi bernomor hanya masuk akal untuk soal yang belum punya opsi
        // maupun kunci, agar soal PG lengkap / soal uraian tidak "menelan"
        // daftar soal berikutnya.
        if ($question === null || $question['key'] !== null || $question['options'] !== []) {
            return 'question';
        }

        $counterKey = $style.'|'.$list['depth'];
        $runLength = $this->countListRun($blocks, $index, $list);
        $textLength = mb_strlen(trim((string) ($blocks[$index]['plain'] ?? '')));

        $looksLikeOption = ! isset($counters[$counterKey])
            && $runLength >= 2
            && $runLength <= 5
            && $textLength <= 300;

        return $looksLikeOption ? 'option' : 'question';
    }

    /**
     * Jumlah butir berurutan dengan style/level daftar yang sama mulai dari
     * indeks tertentu (blok kosong dilewati, bukan memutus hitungan).
     *
     * @param  list<array{html: string, plain: string, images: list<string>, list?: array{style: string|null, depth: int, format: string|null, start: int}|null}>  $blocks
     * @param  array{style: string|null, depth: int, format: string|null, start: int}  $list
     */
    private function countListRun(array $blocks, int $index, array $list): int
    {
        $count = 0;

        for ($i = $index, $total = count($blocks); $i < $total; $i++) {
            $candidate = $blocks[$i]['list'] ?? null;

            if ($candidate === null
                || $candidate['style'] !== $list['style']
                || $candidate['depth'] !== $list['depth']) {
                break;
            }

            if (trim((string) $blocks[$i]['plain']) === '') {
                continue;
            }

            $count++;
        }

        return $count;
    }

    /**
     * Nomor soal untuk butir daftar angka. Counter per "style|depth" meniru
     * perilaku Word, dan level yang lebih dalam di-reset saat level dangkal
     * muncul.
     *
     * Daftar baru (`numId` baru) selalu kembali ke `start`; bila soal sudah
     * ada, nomor dilanjutkan dari soal terakhir supaya soal 6–10 pada daftar
     * yang dimulai ulang tidak berubah jadi 1–5.
     *
     * @param  array{style: string|null, depth: int, format: string|null, start: int}  $list
     * @param  array<string, int>  $counters
     */
    private function nextListNumber(array $list, array &$counters, int $lastQuestionNumber): int
    {
        $style = $list['style'] ?? '';
        $depth = $list['depth'];
        $key = $style.'|'.$depth;

        foreach (array_keys($counters) as $otherKey) {
            $otherKey = (string) $otherKey;

            if (! str_starts_with($otherKey, $style.'|')) {
                continue;
            }

            if ((int) substr($otherKey, strlen($style) + 1) > $depth) {
                unset($counters[$otherKey]);
            }
        }

        $isFirst = ! isset($counters[$key]);
        $number = $isFirst ? $list['start'] : $counters[$key] + 1;

        if ($isFirst && $lastQuestionNumber > 0) {
            $number = $lastQuestionNumber + 1;
        }

        $counters[$key] = $number;

        return max(1, $number);
    }

    /**
     * Label opsi untuk butir daftar huruf: A–E sesuai urutan opsi pada soal
     * berjalan. Batas 5 opsi tetap dijaga `classifyListBlock()`.
     *
     * @param  array{textParts: list<string>, images: list<string>, options: array<int, array{label: string, parts: list<string>}>, key: string|null, points: int|null, source_number: int}|null  $question
     */
    private function nextListOptionLabel(?array $question): string
    {
        $position = $question === null ? 0 : count($question['options']);

        return chr(ord('A') + min($position, 4));
    }

    /**
     * Deteksi awal butir soal yang toleran terhadap variasi penomoran.
     *
     * Diterima: "1. ", "1) ", "1.Teks", "1)Teks", "1 - Teks", "1. " di
     * baris sendiri, "Soal 1.", "Nomor 1)", "No. 1", "Q1.".
     *
     * @return array{prefix: string, number: int, rest: string}|null
     */
    private function matchQuestionStart(string $plain): ?array
    {
        $plain = ltrim($plain);

        /*
         * Paragraf soal sering MEMILIH BARIS (Shift+Enter): "Bacalah pantun
         * berikut!" lalu baris pantunnya, "Bacalah kutipan berikut!" lalu
         * baris kutipannya. Regex di bawah memakai `$` tanpa flag /m — `$`
         * hanya cocok di akhir string dan `.` tidak melewati `\n`, sehingga
         * string ber-`\n` internal GAGAL cocok: soal itu tidak pernah
         * terdeteksi (teksnya diserap butir sebelumnya, opsi/kunci/skornya
         * menempel ke butir yang salah).
         *
         * Solusi: deteksi awal soal hanya melihat BARIS PERTAMA blok; baris
         * lanjutan tetap milik blok ini dan ikut diserap sebagai teks soal —
         * `absorbBlock`/`stripPrefix` memotong prefix dari awal blok, jadi
         * prefix dari baris pertama tetap menghapus penandanya dengan benar.
         */
        $head = $plain;
        $lineEnd = strpos($plain, "\n");
        if ($lineEnd !== false) {
            $head = substr($plain, 0, $lineEnd);
        }

        // Label eksplisit: "Soal 1.", "Nomor 1)", "No. 1", "Q1."
        if (preg_match(
            '/^(?:soal|nomor|no|q)\s*[.:\-)]?\s*(\d{1,3})\s*(?:([.)\]:]|[-–—])\s*|\s+)(.*)$/iu',
            $head,
            $match,
        )) {
            $rest = $match[3];
            $prefix = substr($head, 0, strlen($head) - strlen($rest));

            return ['prefix' => $prefix, 'number' => (int) $match[1], 'rest' => $rest];
        }

        // Nomor polos: "1. Teks", "1) Teks", "1.Teks", "1 - Teks".
        if (preg_match('/^(\d{1,3})\s*([.)\]:]|[-–—])(\s*)(.*)$/u', $head, $match)) {
            $separator = $match[2];
            $space = $match[3];
            $rest = $match[4];

            // "3.14" / "1.2" bukan nomor soal (titik langsung diikuti angka).
            if ($space === '' && preg_match('/^\d/', $rest)) {
                return null;
            }

            // Strip hanya sah bila diikuti spasi ("1 - Teks").
            if (($separator === '-' || $separator === '–' || $separator === '—') && $space === '') {
                return null;
            }

            $prefix = substr($head, 0, strlen($head) - strlen($rest));

            return ['prefix' => $prefix, 'number' => (int) $match[1], 'rest' => $rest];
        }

        return null;
    }

    /**
     * Deteksi awal opsi: "A. ", "A) ", "(A) ", "A: ", "A - ", "a. ",
     * "A.Teks", "• A. Teks", dan sel tabel "A  Teks".
     *
     * @return array{prefix: string, label: string}|null
     */
    private function matchOptionStart(string $plain): ?array
    {
        $plain = ltrim($plain);

        // "(A) Teks"
        if (preg_match('/^(\(\s*([A-Ea-e])\s*\))\s*/u', $plain, $match)) {
            return ['prefix' => $match[0], 'label' => strtoupper($match[2])];
        }

        // "A. Teks", "A) Teks", "A: Teks", "A - Teks", "A.Teks", bullet.
        if (preg_match('/^(?:[•▪·*]\s*|[-–—]\s+)?([A-Ea-e])\s*([.):]|[-–—])\s*/u', $plain, $match)) {
            return ['prefix' => $match[0], 'label' => strtoupper($match[1])];
        }

        // Sel tabel / opsi dipisah dua spasi atau lebih: "A   Teks".
        if (preg_match('/^(?:[•▪·*]\s*|[-–—]\s+)?([A-Ea-e])\s{2,}/u', $plain, $match)) {
            return ['prefix' => $match[0], 'label' => strtoupper($match[1])];
        }

        return null;
    }

    /**
     * Kunci eksplisit di dalam blok soal: "Kunci Jawaban: B", "Kunci: b",
     * "Jawaban: (B)", "Jawaban Benar: B", "Answer: B", "Kunci: B. 96".
     */
    private function matchInlineAnswerKey(string $plain): ?string
    {
        if (! preg_match(self::ANSWER_KEY_LABEL_PATTERN, trim($plain), $match)) {
            return null;
        }

        $parsed = $this->parseAnswerKeyPayload($match[1]);

        if ($parsed === null || $parsed['byNumber'] !== null || count($parsed['flat'] ?? []) !== 1) {
            return null;
        }

        return $parsed['flat'][0];
    }

    private function hasOptionKeyMarker(string $text): bool
    {
        return (bool) preg_match(self::OPTION_KEY_MARKER_PATTERN, $text);
    }

    private function removeOptionKeyMarker(string $text): string
    {
        return rtrim((string) preg_replace(self::OPTION_KEY_MARKER_PATTERN, '', $text));
    }

    /**
     * Tempel satu blok ke tujuan (teks soal atau bagian opsi) sembari
     * mengumpulkan gambarnya. Prefix penanda (mis. "1. " / "A. ") dibuang.
     *
     * @param  array<string, mixed>  $question
     * @param  array{html: string, plain: string, images: list<string>}  $block
     * @param  list<string>  $parts
     */
    private function absorbBlock(array &$question, array $block, ?string $prefix, array &$parts): void
    {
        $html = $block['html'];

        if ($prefix !== null) {
            $html = $this->stripPrefix($html, $prefix);
        }

        // Baris kosong setelah penandaan → jangan sisipkan paragraf <p></p>,
        // tapi gambar di blok itu tetap diserap ke soal.
        if (trim(strip_tags($html)) !== '') {
            $parts[] = $html;
        }

        array_push($question['images'], ...$block['images']);
    }

    /**
     * Buang penanda polos di awal teks ("1. ", "A. "). Kalau penanda
     * dibungkus tag (angka tebal), prefix sampai akhir penanda ikut dibuang.
     */
    private function stripPrefix(string $html, string $prefix): string
    {
        if ($prefix === '') {
            return $html;
        }

        // Teks blok bisa membawa spasi awal sementara prefix diambil dari
        // teks yang sudah di-ltrim; samakan dulu supaya tetap terpotong.
        $html = ltrim($html);

        if (str_starts_with($html, $prefix)) {
            return substr($html, strlen($prefix));
        }

        if (preg_match('/^<[^>]+>'.preg_quote($prefix, '/').'/', $html, $match)) {
            return substr($html, strlen($match[0]));
        }

        return $html;
    }

    /**
     * Opsi final per label A–E yang terisi (teks polos, sudah disanitasi).
     * Bank Soal menyimpan opsi sebagai string satu baris, jadi bagian
     * lanjutan digabung dengan spasi (bukan paragraf `<p>`).
     *
     * @param  array<int, array{label: string, parts: list<string>}>  $optionRows
     * @return array<string, string>
     */
    private function finalizeOptions(array $optionRows): array
    {
        $options = [];

        foreach ($optionRows as $row) {
            $text = HtmlSanitizer::sanitize(trim(implode(' ', $row['parts'])));
            if ($text !== '') {
                $options[$row['label']] = $text;
            }
        }

        return $options;
    }

    /**
     * Gabungkan bagian-bagian paragraf sebuah soal menjadi satu teks.
     *
     * SENGAJA TIDAK dibungkus `<p>`. Alasannya bukan sekadar "<p> di dalam
     * <p>", melainkan karena teks soal diperlakukan sebagai teks polos yang
     * dipisah baris baru: pratinjau import menampilkannya apa adanya di
     * dalam `<textarea>`, dan ruang ujian merendernya dengan
     * `whitespace-pre-line`. Dulu parser selalu emits `<p>...</p>`, sehingga
     * guru harus menghapus tag itu manual sebelum menyimpan, dan siswa
     * melihat `<p>` literal di layar ujian.
     *
     * Catatan: semua situs render teks soal memakai pagar kedua
     * `HtmlSanitizer::display()` lewat `{!! !!}`, dan pagar pertama sudah
     * berjalan di `parse()` baris di atas — jadi kalau someday teks ini
     * memang perlu `<p>`, yang harus dirapikan adalah pembungkus `<p>` di
     * tiap situs render, bukan teks yang dihasilkan parser ini.
     * Dikunci `QuestionTextRenderContractTest`.
     *
     * @param  list<string>  $parts
     */
    private function joinParagraphs(array $parts): string
    {
        if ($parts === []) {
            return '';
        }

        return implode("\n", $parts);
    }
}
