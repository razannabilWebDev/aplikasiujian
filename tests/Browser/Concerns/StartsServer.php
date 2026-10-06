<?php

declare(strict_types=1);

namespace Tests\Browser\Concerns;

use Illuminate\Support\Facades\Process;
use RuntimeException;

/**
 * Menyalakan `php artisan serve --env=dusk.local` untuk test Browser.
 *
 * Kenapa tidak mengandalkan Dusk saja: `php artisan dusk` hanya menjalankan
 * ChromeDriver. Ia TIDAK menyalakan server aplikasi. Karena itu setiap
 * kelas test Browser memakai trait ini untuk memastikan ada server yang
 * benar-benar mendengarkan `config('app.url')`.
 *
 * Dua detail yang tidak boleh disederhanakan:
 *
 * 1. `--env=dusk.local` wajib. Tanpa itu server membaca `.env` pengembangan
 *    (MySQL + data asli), dan test akan mengotori database pengembangan.
 *    `LoadEnvironmentVariables` memang menangani opsi `--env` ini, dan
 *    perilakunya sudah diverifikasi: request pertama ke server membuat baris
 *    di `sessions` sqlite Dusk, bukan di MySQL.
 * 2. Port diambil dari `config('app.url')`, bukan ditulis ulang. Kalau
 *    ditulis dua kali, cepat atau lambat keduanya berbeda dan browser
 *    menabrak server yang salah. Port 8125 sengaja dipilih karena port 8000
 *    dipakai `php artisan serve` pengembangan.
 */
trait StartsServer
{
    /** @var resource|null */
    protected static $duskServerProcess = null;

    /**
     * Nyalakan server sekali untuk seluruh kelas test.
     */
    protected static function startDuskServer(): void
    {
        if (static::duskServerIsRunning()) {
            return;
        }

        $url = rtrim((string) config('app.url'), '/');
        $parts = parse_url($url);

        if ($parts === false || ! isset($parts['host'], $parts['port'])) {
            throw new RuntimeException(
                "APP_URL harus berisi host dan port, diterima: {$url}"
            );
        }

        $command = [
            PHP_BINARY,
            'artisan',
            'serve',
            '--host='.$parts['host'],
            '--port='.(string) $parts['port'],
            '--env=dusk.local',
            '--no-reload',
        ];

        $process = Process::forever()->path(base_path())->start($command);

        static::$duskServerProcess = $process;

        static::waitForDuskServer($url);
    }

    /**
     * Hentikan server setelah seluruh test di kelas selesai.
     *
     * Di Windows, `InvokedProcess::stop()` berakhir di
     * `taskkill /F /T /PID <pid>` (Symfony Process), yang membunuh SELURUH
     * pohon proses -- jadi anak `php -S` ikut berhenti. Argumen sinyal tidak
     * berpengaruh di Windows dan `SIGTERM` tidak tersedia tanpa ekstensi
     * pcntl, maka sinyal sengaja tidak diteruskan.
     */
    protected static function stopDuskServer(): void
    {
        if (static::$duskServerProcess === null) {
            return;
        }

        static::$duskServerProcess->stop(3);
        static::$duskServerProcess = null;
    }

    /**
     * Server sudah hidup kalau halaman login membalas HTTP apa pun.
     *
     * Memeriksa port saja tidak cukup: port yang dipakai proses lain akan
     * lolos, lalu test gagal dengan pesan yang menyesatkan.
     */
    protected static function duskServerIsRunning(): bool
    {
        $url = rtrim((string) config('app.url'), '/');

        $handle = @fsockopen(
            (string) parse_url($url, PHP_URL_HOST),
            (int) parse_url($url, PHP_URL_PORT),
            $errno,
            $errstr,
            1
        );

        if ($handle === false) {
            return false;
        }

        fclose($handle);

        return true;
    }

    /**
     * Tunggu sampai server membalas, dengan batas waktu yang jelas.
     *
     * Tanpa batas ini, kegagalan server (mis. migrasi belum jalan) berubah
     * menjadi test yang menggantung selamanya.
     */
    protected static function waitForDuskServer(string $url): void
    {
        $deadline = microtime(true) + 30;

        while (microtime(true) < $deadline) {
            if (static::duskServerIsRunning()) {
                // Beri jeda satu ketukan supaya `php -S` siap menerima
                // request pertama, bukan hanya membuka soket.
                usleep(300_000);

                return;
            }

            usleep(250_000);
        }

        throw new RuntimeException(
            "Server Dusk tidak siap dalam 30 detik pada {$url}."
        );
    }
}
