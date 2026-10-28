<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Tests\TestCase;

/**
 * Ikon tab browser (favicon) — DESIGN_SYSTEM.md § 2.1 (Logo & Favicon).
 *
 * Ketiga layout wajib memuat partial `partials/head-icons` yang sama, dan
 * aset ikon harus benar-benar ada (file 0 byte pernah membuat tab browser
 * menampilkan ikon default tanpa error apa pun).
 */
final class FaviconTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_masuk_memuat_ikon_tab(): void
    {
        $this->assertIconLinks(
            $this->get(route('login'))->assertOk()->getContent(),
        );
    }

    public function test_halaman_dasbor_memuat_ikon_tab(): void
    {
        $guru = User::factory()->guru()->create();

        $this->assertIconLinks(
            $this->actingAs($guru)->get(route('dashboard'))->assertOk()->getContent(),
        );
    }

    public function test_layout_ruang_ujian_memuat_ikon_tab(): void
    {
        $html = Blade::render('<x-layouts.exam title="Ruang Ujian">konten</x-layouts.exam>');

        $this->assertIconLinks($html);
    }

    public function test_aset_ikon_tersedia_dan_valid(): void
    {
        $ico = public_path('favicon.ico');

        $this->assertFileExists($ico);
        $this->assertGreaterThan(1024, (int) filesize($ico));

        $header = (string) file_get_contents($ico, false, null, 0, 6);
        $this->assertSame("\x00\x00\x01\x00", substr($header, 0, 4), 'favicon.ico bukan berkas ICO.');
        $this->assertSame(3, unpack('v', substr($header, 4, 2))[1], 'favicon.ico harus memuat 3 ukuran.');

        $expected = [
            'images/favicon-16.png' => 16,
            'images/favicon-32.png' => 32,
            'images/apple-touch-icon.png' => 180,
        ];

        foreach ($expected as $relative => $size) {
            $path = public_path($relative);

            $this->assertFileExists($path);

            $info = getimagesize($path);
            $this->assertNotFalse($info, $relative.' bukan gambar yang valid.');
            $this->assertSame(IMAGETYPE_PNG, $info[2], $relative.' harus PNG.');
            $this->assertSame([$size, $size], [$info[0], $info[1]], $relative.' ukurannya tidak sesuai.');
        }
    }

    private function assertIconLinks(string $html): void
    {
        $this->assertStringContainsString('rel="icon"', $html);
        $this->assertStringContainsString('images/favicon-32.png', $html);
        $this->assertStringContainsString('images/favicon-16.png', $html);
        $this->assertStringContainsString('rel="apple-touch-icon"', $html);
        $this->assertStringContainsString('images/apple-touch-icon.png', $html);
        $this->assertStringContainsString('favicon.ico', $html);
    }
}
