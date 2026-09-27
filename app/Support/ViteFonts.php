<?php

declare(strict_types=1);

namespace App\Support;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\File;

/**
 * Menyuntikkan CSS + preload untuk font yang di-self-host oleh
 * `laravel-vite-plugin` (opsi `fonts: [bunny('Inter', ...)]` di vite.config.js).
 *
 * Plugin menulis manifestnya sendiri —
 * `public/fonts-manifest.dev.json` saat dev server aktif, dan
 * `public/build/fonts-manifest.json` setelah `npm run build` —
 * tetapi TIDAK menyuntikkannya ke HTML. Kelas ini menjadi jembatan kecil
 * agar Blade bisa memakainya lewat direktif `@fonts`.
 *
 * PENTING: bentuk kedua manifest TIDAK sama, dan ini sumber bug saat
 * `npm run dev` aktif — field href build memakai `file`, sedangkan dev
 * memakai `url`:
 *
 *   | elemen     | mode build                      | mode dev                          |
 *   |------------|---------------------------------|-----------------------------------|
 *   | preloads[] | `file` -> relatif, prefix `build/` | `url` -> absolut, dari dev server |
 *   | style      | `file` -> `<link>` ke file CSS   | `inline` -> CSS di-inline          |
 *
 * `href()` memeriksa keduanya; kalau keduanya tidak ada, entri dilewati
 * alih-alih melempar error.
 */
class ViteFonts
{
    /** Nama file manifest untuk mode dev (relatif terhadap `public/`). */
    private const DEV_MANIFEST = 'fonts-manifest.dev.json';

    /** Nama file manifest untuk mode build (relatif terhadap `public/`). */
    private const BUILD_MANIFEST = 'build'.DIRECTORY_SEPARATOR.'fonts-manifest.json';

    /**
     * Cache key ikut memuat mtime manifest, sehingga `npm run build`
     * berikutnya otomatis membatalkan cache tanpa perlu `cache:clear`.
     */
    private const CACHE_TTL_SECONDS = 3600;

    /**
     * @param  string|null  $publicPath  DiKosongkan agar default ke `public_path()`.
     *                                   Disuntik di test supaya fixture tidak
     *                                   menyentuh direktori publik yang asli.
     */
    public function __construct(private readonly ?string $publicPath = null) {}

    private function publicDir(): string
    {
        return $this->publicPath ?? public_path();
    }

    /**
     * Tag HTML yang disisipkan ke <head>.
     *
     * Semua nilai di-escape, kecuali `style.inline` yang sengaja dicetak apa
     * adanya karena isinya @font-face hasil build, bukan input pengguna.
     */
    public function tags(): string
    {
        $path = $this->manifestPath();

        if ($path === null) {
            return '';
        }

        // Mode dev: dev server menulis ulang manifest saat HMR, jadi jangan
        // cache agar tidak pernah membaca data basi.
        if ($this->isDevPath($path)) {
            return $this->render($this->decode($path));
        }

        return Cache::remember(
            'vite-fonts:'.md5($path.'|'.File::lastModified($path)),
            self::CACHE_TTL_SECONDS,
            fn (): string => $this->render($this->decode($path)),
        );
    }

    /**
     * @param  array<string, mixed>  $manifest
     */
    private function render(array $manifest): string
    {
        $style = $manifest['style'] ?? [];

        $html = '';

        // `preloads` berada di level atas manifest, bukan di dalam `style`.
        foreach ((array) ($manifest['preloads'] ?? []) as $preload) {
            if (! is_array($preload)) {
                continue;
            }

            $href = $this->href($preload);

            if ($href === null) {
                continue;
            }

            $html .= sprintf(
                '<link rel="preload" as="%s" type="%s" href="%s" crossorigin="anonymous">'."\n",
                e((string) ($preload['as'] ?? 'font')),
                e((string) ($preload['type'] ?? 'font/woff2')),
                $href,
            );
        }

        // Mode dev: plugin menyertakan CSS-nya secara inline, tanpa file terpisah.
        $inline = $style['inline'] ?? null;

        if (is_string($inline) && trim($inline) !== '') {
            return $html.'<style>'.$inline."</style>\n";
        }

        $href = $this->href((array) $style);

        if ($href !== null) {
            $html .= '<link rel="stylesheet" href="'.$href.'">'."\n";
        }

        return $html;
    }

    /**
     * Resolusi href untuk satu entri manifest.
     *
     * Mode build memakai `file` (path relatif yang perlu prefix `build/`);
     * mode dev memakai `url` (URL absolut dari dev server, dipakai apa adanya).
     * Selain keduanya menghasilkan `null` supaya pemanggil bisa melewati entri
     * alih-alih melempar error.
     *
     * @param  array<string, mixed>  $entry
     */
    private function href(array $entry): ?string
    {
        $url = $entry['url'] ?? null;

        if (is_string($url) && trim($url) !== '') {
            return e($url);
        }

        $file = $entry['file'] ?? null;

        if (is_string($file) && trim($file) !== '') {
            return e(asset('build/'.ltrim($file, '/')));
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function decode(string $path): array
    {
        $decoded = json_decode((string) File::get($path), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * Path manifest pertama yang ada, atau null bila keduanya tidak ada
     * (mis. `npm run build` belum pernah dijalankan dan dev server mati).
     */
    private function manifestPath(): ?string
    {
        $public = $this->publicDir();

        foreach ([self::DEV_MANIFEST, self::BUILD_MANIFEST] as $relative) {
            $path = $public.DIRECTORY_SEPARATOR.$relative;

            if (File::exists($path)) {
                return $path;
            }
        }

        return null;
    }

    private function isDevPath(string $path): bool
    {
        return str_ends_with($path, self::DEV_MANIFEST);
    }
}
