<?php

declare(strict_types=1);

namespace Tests\Unit;

use App\Support\ViteFonts;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

/**
 * Regresi untuk `Undefined array key "file"` di ViteFonts.
 *
 * Plugin menulis DUA bentuk manifest yang tidak sama, dan path yang dipilih
 * berubah tergantung apakah dev server aktif:
 *
 *   | elemen     | mode build                         | mode dev                             |
 *   |------------|------------------------------------|--------------------------------------|
 *   | preloads[] | `file` -> relatif, prefix `build/` | `url` -> absolut, dari dev server    |
 *   | style      | `file` -> `<link>` ke file CSS      | `inline` -> CSS di-inline             |
 *
 * Test ini memaksa kedua bentuk tanpa menyentuh `public/` yang asli.
 */
class ViteFontsTest extends TestCase
{
    private string $fixtureDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->fixtureDir = storage_path('framework/testing/vite-fonts-'.uniqid());
        File::ensureDirectoryExists($this->fixtureDir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->fixtureDir);

        parent::tearDown();
    }

    public function test_manifest_mode_build_menghasilkan_preload_dan_link_css(): void
    {
        $this->writeManifest('build'.DIRECTORY_SEPARATOR.'fonts-manifest.json', [
            'version' => 1,
            'style' => ['file' => 'assets/fonts-abc123.css'],
            'preloads' => [[
                'alias' => 'inter',
                'weight' => 400,
                'file' => 'assets/inter-400-normal-abc123.woff2',
                'as' => 'font',
                'type' => 'font/woff2',
                'crossorigin' => 'anonymous',
            ]],
        ]);

        $html = (new ViteFonts($this->fixtureDir))->tags();

        $this->assertStringContainsString('rel="preload"', $html);
        $this->assertStringContainsString('as="font"', $html);
        $this->assertStringContainsString('type="font/woff2"', $html);
        $this->assertStringContainsString('/build/assets/inter-400-normal-abc123.woff2', $html);
        $this->assertStringContainsString('rel="stylesheet"', $html);
        $this->assertStringContainsString('/build/assets/fonts-abc123.css', $html);

        // Build memakai file terpisah, bukan inline.
        $this->assertStringNotContainsString('<style>', $html);
    }

    public function test_manifest_mode_dev_menggunakan_url_absolut_dan_inline_css(): void
    {
        $devUrl = 'http://localhost:5173/__laravel_vite_plugin__/fonts/deadbeef.woff2';

        $this->writeManifest('fonts-manifest.dev.json', [
            'version' => 1,
            'style' => [
                'inline' => '@font-face { font-family: "Inter"; src: url("'.$devUrl.'") format("woff2"); }',
            ],
            'preloads' => [[
                'alias' => 'inter',
                'weight' => 400,
                'url' => $devUrl,
                'as' => 'font',
                'type' => 'font/woff2',
                'crossorigin' => 'anonymous',
            ]],
        ]);

        // Inilah kasus yang dulu melempar "Undefined array key \"file\"".
        $html = (new ViteFonts($this->fixtureDir))->tags();

        $this->assertStringContainsString('rel="preload"', $html);
        $this->assertStringContainsString(e($devUrl), $html);
        $this->assertStringContainsString('<style>', $html);
        $this->assertStringContainsString('@font-face', $html);

        // Mode dev tidak punya file CSS terpisah.
        $this->assertStringNotContainsString('rel="stylesheet"', $html);
    }

    public function test_dev_lebih_diprioritaskan_daripada_build(): void
    {
        $this->writeManifest('build'.DIRECTORY_SEPARATOR.'fonts-manifest.json', [
            'style' => ['file' => 'assets/fonts-build.css'],
        ]);

        $this->writeManifest('fonts-manifest.dev.json', [
            'style' => ['inline' => '/* DEV */'],
        ]);

        $html = (new ViteFonts($this->fixtureDir))->tags();

        $this->assertStringContainsString('/* DEV */', $html);
        $this->assertStringNotContainsString('assets/fonts-build.css', $html);
    }

    public function test_entri_preload_tanpa_file_maupun_url_dilewati_bukan_error(): void
    {
        $this->writeManifest('build'.DIRECTORY_SEPARATOR.'fonts-manifest.json', [
            'style' => ['file' => 'assets/fonts-abc.css'],
            'preloads' => [
                ['as' => 'font', 'type' => 'font/woff2'],          // href kosong
                ['file' => '', 'url' => '', 'as' => 'font'],        // string kosong
                'bukan-array',                                      // salah bentuk
            ],
        ]);

        $html = (new ViteFonts($this->fixtureDir))->tags();

        $this->assertStringNotContainsString('rel="preload"', $html);
        $this->assertStringContainsString('assets/fonts-abc.css', $html);
    }

    public function test_tanpa_manifest_apa_pun_tag_kosong(): void
    {
        $this->assertSame('', (new ViteFonts($this->fixtureDir))->tags());
    }

    public function test_manifest_rusak_tidak_melempar_exception(): void
    {
        $path = $this->fixtureDir.DIRECTORY_SEPARATOR.'build'.DIRECTORY_SEPARATOR.'fonts-manifest.json';

        File::ensureDirectoryExists(dirname($path));
        File::put($path, '{bukan json');

        $this->assertSame('', (new ViteFonts($this->fixtureDir))->tags());
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function writeManifest(string $relative, array $manifest): void
    {
        $path = $this->fixtureDir.DIRECTORY_SEPARATOR.$relative;

        File::ensureDirectoryExists(dirname($path));
        File::put($path, json_encode($manifest, JSON_THROW_ON_ERROR));
    }
}
