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
use RuntimeException;
use ZipArchive;

/**
 * Ekstraksi butir soal dari dokumen Microsoft Word (.docx) — PRD § 2C
 * (Import Word) + `skills/docx_question_import.md`.
 *
 * Alur:
 *   1. Baca dokumen via PhpWord menjadi blok paragraf (teks + gambar).
 *   2. Deteksi penomoran soal (`1. `) dan opsi (`A. `, `B. `) memakai regex.
 *   3. Petik baris "Kunci Jawaban: ..." (global maupun di dalam satu soal).
 *   4. Sanitasi SELURUH teks hasil ekstraksi lewat `HtmlSanitizer::sanitize()`
 *      (tasklist 9.2) — strip_tags dengan whitelist ketat, atribut dibuang.
 *      Reader PhpWord meng-escape teks (`htmlspecialchars`); parser
 *      mengembalikan entitasnya (`html_entity_decode`) agar `HtmlSanitizer`
 *      dapat menyaring markup mentah apa pun (mis. `<script>`) — XSS.
 *   5. Gambar bawaan Word disalin ke `storage/app/public/questions` dan
 *      dipakai sebagai `image_path` butir soal (kolom pertama yang muncul).
 *
 * Batas sengaja di-disain sekecil mungkin: format yang dijamin adalah
 * template baku (dapat diunduh dari halaman import). Tabel opsi 2 kolom
 * (huruf | teks) ikut didukung.
 */
final class WordQuestionParser
{
    /**
     * Belokan pengaman: satu dokumen maksimal 100 butir soal.
     */
    public const MAX_QUESTIONS = 100;

    /**
     * Parse dokumen docx menjadi butir-butir soal siap pratinjau.
     *
     * @return list<array{
     *     number: int,
     *     type: string,
     *     text: string,
     *     options: array<string, string>,
     *     key: string|null,
     *     image_path: string|null,
     * }>
     */
    public function parse(string $docxPath): array
    {
        $document = $this->loadDocument($docxPath);
        $blocks = $this->extractBlocks($document);

        // 1) Baris kunci jawaban global ("Kunci Jawaban: B, C, ...") dipetik
        //    dan dilepas dari alur paragraf — dipasang urut per soal sebagai
        //    saran kunci bila soal itu tidak punya kunci sendiri.
        [$keptBlocks, $globalKeys] = $this->collectGlobalAnswerKeys($blocks);

        // 2) Segmentasi blok menjadi butir soal.
        $raw = $this->segment($keptBlocks);

        // 3) Rampungkan: nomor urut, kunci, tipe, sanitasi, gambar.
        $questions = [];

        foreach ($raw as $index => $question) {
            $options = $this->finalizeOptions($question['options']);

            $isMultipleChoice = count($options) >= 2;
            $type = $isMultipleChoice
                ? QuestionType::MultipleChoice->value
                : QuestionType::Essay->value;

            // Kunci: baris di dalam soal menang; global jadi cadangan urut.
            $keyLetter = $question['key'] ?? $globalKeys[$index] ?? null;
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
        $section->addText('Tulis butir soal dengan format berikut:');
        $section->addText('- Nomor soal: awali dengan angka lalu titik, misal "1. Teks soal".');
        $section->addText('- Opsi pilihan ganda: awali dengan huruf lalu titik, misal "A. opsi pertama" (huruf A–E). Soal tanpa opsi otomatis menjadi Uraian.');
        $section->addText('- Kunci jawaban: tulis di dalam blok soalnya, misal "Kunci Jawaban: B", atau sekaligus di akhir dokumen urut sesuai nomor soal, misal "Kunci Jawaban: B, C".');
        $section->addText('- Soal bergambar: sisipkan gambar di dalam blok soal (di bawah teks soal, di antara opsi, atau di dalam tabel). Gambar pertama tiap soal yang disimpan; gambar berikutnya diabaikan.');
        $section->addText('- Batas unggah: maksimal 100 soal per berkas, berkas maksimal 5 MB (.docx).');
        $section->addText('- Satu soal = satu paragraf nomor diikuti opsi-opsinya. Di antara soal boleh diberi baris kosong.');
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
        $section->addTextBreak();

        $essayRun = $section->addTextRun();
        $essayRun->addText('4. ');
        $essayRun->addText('Sebutkan tiga contoh perubahan wujud benda beserta contoh kegiatannya.', ['bold' => true]);
        $section->addTextBreak();

        $section->addText('Kunci Jawaban: B, C');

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
                    || $element instanceof ListItem
                    || $element instanceof ListItemRun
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
        return html_entity_decode((string) $element->getText(), ENT_QUOTES | ENT_HTML5, 'UTF-8');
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
     * Petik baris kunci jawaban global; kembalikan [blok tersisa, urutan huruf].
     *
     * @param  list<array{html: string, plain: string, images: list<string>}>  $blocks
     * @return array{0: list<array{html: string, plain: string, images: list<string>}>, 1: list<string>}
     */
    private function collectGlobalAnswerKeys(array $blocks): array
    {
        $keys = [];
        $kept = [];

        foreach ($blocks as $block) {
            $plain = $block['plain'];

            if (preg_match('/^\s*(?:kunci\s*jawaban|kunci|jawaban|answer\s*key|answers?)\s*[:.\-)]?\s*([A-E](?:\s*[,;:]?\s*[A-E])*)\s*\.?\s*$/i', $plain, $match)) {
                foreach (preg_split('/[\s,;:]+/', strtoupper($match[1])) as $letter) {
                    if (strlen($letter) === 1 && str_contains('ABCDE', $letter)) {
                        $keys[] = $letter;
                    }
                }

                continue;
            }

            $kept[] = $block;
        }

        return [$kept, $keys];
    }

    /**
     * Segmentasi blok → butir soal mentah (belum disanitasi per-butir).
     *
     * State: soal berjalan menyimpan paragraf teks, opsi per label, dan
     * kunci inline (jika ada). Baris di luar soal pertama diabaikan.
     *
     * @param  list<array{html: string, plain: string, images: list<string>}>  $blocks
     * @return array<int, array{
     *     textParts: list<string>,
     *     images: list<string>,
     *     options: array<int, array{label: string, parts: list<string>}>,
     *     key: string|null,
     * }>
     */
    private function segment(array $blocks): array
    {
        $raw = [];
        $question = null;

        foreach ($blocks as $block) {
            $plain = ltrim($block['plain']);

            if ($plain === '') {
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
            if (preg_match('/^[A-E](?:\s+[A-E]){1,4}$/i', $plain)) {
                continue;
            }

            // Mulai butir soal baru: "12. " / "12)".
            if (preg_match('/^(\d{1,3})\s*[.)]\s+/', $plain, $match)) {
                if ($question !== null) {
                    $raw[] = $question;
                }

                $question = [
                    'textParts' => [],
                    'images' => [],
                    'options' => [],
                    'key' => null,
                ];
                $parts = &$question['textParts'];
                $this->absorbBlock($question, $block, $match[0], $parts);
                unset($parts);

                continue;
            }

            // Mulai opsi: "A. teks", "A) teks", "A   teks".
            if (preg_match('/^([A-E])\s*(?:[.)]\s+|\s{2,})/', $plain, $match)) {
                if ($question === null) {
                    continue;
                }

                $label = $match[1];

                // Baris opsi dengan penanda yang sama = lanjutan opsi itu;
                // label baru = opsi baru (A→B→C→…).
                $lastIndex = count($question['options']) - 1;
                if ($question['options'] === [] || $question['options'][$lastIndex]['label'] !== $label) {
                    $question['options'][] = ['label' => $label, 'parts' => []];
                    $lastIndex = count($question['options']) - 1;
                }

                $parts = &$question['options'][$lastIndex]['parts'];
                $this->absorbBlock($question, $block, $match[0], $parts);
                unset($parts);

                continue;
            }

            // Paragraf biasa: kunci inline atau kontinuasi pertanyaan/opsi.
            if ($question === null) {
                continue;
            }

            if (preg_match('/^\s*(?:kunci\s*jawaban|kunci|jawaban)\s*[:.\-)]?\s*([A-E])\b/i', $plain, $keyMatch)) {
                $question['key'] = strtoupper($keyMatch[1]);

                continue;
            }

            $isOption = $question['options'] !== [];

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
