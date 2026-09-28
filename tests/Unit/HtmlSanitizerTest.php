<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\HtmlSanitizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * Verifikasi pagar sanitasi HTML teks soal (Catatan Teknis № 31; tasklist 9.2
 * memakai utilitas yang sama untuk import Word).
 */
final class HtmlSanitizerTest extends TestCase
{
    public function test_null_dan_kosong_menghasilkan_string_kosong(): void
    {
        $this->assertSame('', HtmlSanitizer::sanitize(null));
        $this->assertSame('', HtmlSanitizer::sanitize(''));
    }

    public function test_blok_script_dibuang_seluruhnya(): void
    {
        $this->assertSame('', HtmlSanitizer::sanitize('<script>alert(1)</script>'));
    }

    public function test_konten_css_dan_komentar_tidak_bocor_ke_teks(): void
    {
        $this->assertSame('isi', HtmlSanitizer::sanitize(
            '<style>@page{mso-page-orientation:landscape}</style>isi',
        ));
        $this->assertSame('isi', HtmlSanitizer::sanitize('<!-- komentar Word -->isi'));
    }

    public function test_tag_terlarang_dengan_atribut_dibuang_beserta_atributnya(): void
    {
        $this->assertSame(
            'ok',
            HtmlSanitizer::sanitize('<img src="x" onerror="alert(1)">ok'),
        );
        $this->assertSame(
            'klik',
            HtmlSanitizer::sanitize('<a href="javascript:alert(1)" onclick="pwn()">klik</a>'),
        );
    }

    public function test_tag_whitelist_bertahan_tanpa_atribut(): void
    {
        $html = '<b style="color:red" onclick="x()">tebal</b>'
            .'<i class="x" id="i1">miring</i>'
            .'<ul><li>satu</li><li>dua</li></ul>'
            .'<p>paragraf<br>baris baru</p>';

        $this->assertSame(
            '<b>tebal</b><i>miring</i><ul><li>satu</li><li>dua</li></ul><p>paragraf<br>baris baru</p>',
            HtmlSanitizer::sanitize($html),
        );
    }

    public function test_teks_mentah_tidak_diubah(): void
    {
        $this->assertSame('15 + 6 x 2 = 27', HtmlSanitizer::sanitize('15 + 6 x 2 = 27'));
    }

    public function test_perbandingan_kurang_dari_tidak_disangka_tag(): void
    {
        // `< 3` bukan tag (tidak ada huruf tepat setelah `<`), jadi utuh.
        $this->assertSame('x < 3 dan y > 2', HtmlSanitizer::sanitize('x < 3 dan y > 2'));
    }

    public function test_spasi_ganda_dirapikan(): void
    {
        $this->assertSame('a b', HtmlSanitizer::sanitize('a    b'));
    }

    public function test_panjang_dibatasi(): void
    {
        $long = str_repeat('a', HtmlSanitizer::MAX_LENGTH + 100);

        $this->assertSame(
            HtmlSanitizer::MAX_LENGTH,
            mb_strlen(HtmlSanitizer::sanitize($long)),
        );
    }

    public function test_display_menyaring_ulang_data_lama(): void
    {
        $this->assertSame(
            '<b>aman</b>',
            HtmlSanitizer::display('<b onclick="x()">aman</b><script>jebol()</script>'),
        );
    }

    #[DataProvider('fragmentProvider')]
    public function test_fragment_umum_sanitasi_aman(string $input, string $expected): void
    {
        $this->assertSame($expected, HtmlSanitizer::sanitize($input));
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function fragmentProvider(): array
    {
        return [
            'entitas aman' => ['&lt;script&gt;', '&lt;script&gt;'],
            'iframe dibuang' => ['<iframe src="//evil"></iframe>teks', 'teks'],
            'style dibuang' => ['<style>body{display:none}</style>isi', 'isi'],
            'onattribute dibuang' => ['<b onmouseover="x()">t</b>', '<b>t</b>'],
        ];
    }
}
