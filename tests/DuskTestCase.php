<?php

declare(strict_types=1);

namespace Tests;

use Facebook\WebDriver\Chrome\ChromeOptions;
use Facebook\WebDriver\Remote\DesiredCapabilities;
use Facebook\WebDriver\Remote\RemoteWebDriver;
use Illuminate\Support\Collection;
use Laravel\Dusk\TestCase as BaseTestCase;
use PHPUnit\Framework\Attributes\BeforeClass;
use Tests\Browser\Concerns\StartsServer;

/**
 * Basis test E2E (item 10.6).
 *
 * Test Dusk menjalankan browser Chrome sungguhan terhadap server yang
 * dikelola `tests/Browser/Concerns/StartsServer.php`, lalu memakai database
 * sqlite terpisah di `database/dusk/dusk.sqlite` (lihat `.env.dusk.local`).
 *
 * Semua test Browser memakai `DatabaseTruncation`: skema tetap ada,
 * sedangkan isinya dikosongkan di antara test. `RefreshDatabase` TIDAK bisa
 * dipakai di sini -- ia menjalankan migrasi ulang dari nol di dalam proses
 * PHPUnit, sedangkan server HTTP adalah proses terpisah yang sudah memegang
 * koneksi ke file sqlite yang sama. `DatabaseTruncation` sendiri sudah
 * menjalankan `migrate:fresh` pada test pertama, jadi `prepare()` di bawah
 * tidak perlu (dan tidak boleh) memanggil migrasi: method itu static dan
 * dipanggil SEBELUM application boot, sehingga facade belum tersedia.
 */
abstract class DuskTestCase extends BaseTestCase
{
    use StartsServer;

    /**
     * Siapkan ChromeDriver sekali per kelas test.
     */
    #[BeforeClass]
    public static function prepare(): void
    {
        if (! static::runningInSail()) {
            static::startChromeDriver(['--port=9515']);
        }
    }

    /**
     * Nyalakan server aplikasi.
     *
     * Dipanggil dari `setUp()` (bukan `setUpBeforeClass`) karena
     * `config('app.url')` baru tersedia setelah application boot, dan
     * `parent::setUp()` yang melakukannya.
     */
    protected function setUp(): void
    {
        parent::setUp();

        static::startDuskServer();
    }

    /**
     * Matikan server aplikasi setelah kelas test selesai.
     */
    public static function tearDownAfterClass(): void
    {
        static::stopDuskServer();

        parent::tearDownAfterClass();
    }

    /**
     * Konfigurasi Chrome.
     *
     * Dijalankan headless secara default supaya bisa ikut dijalankan tanpa
     * jendela di mesin ini. Untuk melihat jalannya test secara visual:
     * `php artisan dusk --browse`.
     */
    protected function driver(): RemoteWebDriver
    {
        $options = (new ChromeOptions)->addArguments(collect([
            $this->shouldStartMaximized() ? '--start-maximized' : '--window-size=1920,1080',
            '--disable-search-engine-choice-screen',
            '--disable-smooth-scrolling',
            // Chrome 109+ butuh ini agar ChromeDriver bisa mengendalikan
            // profil sementara tanpa prompt.
            '--no-sandbox',
        ])->unless($this->hasHeadlessDisabled(), function (Collection $items) {
            return $items->merge([
                '--disable-gpu',
                '--headless=new',
            ]);
        })->all());

        return RemoteWebDriver::create(
            $_ENV['DUSK_DRIVER_URL'] ?? env('DUSK_DRIVER_URL') ?? 'http://localhost:9515',
            DesiredCapabilities::chrome()->setCapability(
                ChromeOptions::CAPABILITY, $options
            )
        );
    }
}
