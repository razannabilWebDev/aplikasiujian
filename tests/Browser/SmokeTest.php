<?php

declare(strict_types=1);

namespace Tests\Browser;

use Illuminate\Foundation\Testing\DatabaseTruncation;
use Laravel\Dusk\Browser;
use Tests\DuskTestCase;

/**
 * Smoke test infrastruktur Dusk (item 10.6).
 *
 * Test ini sengaja TIDAK menguji fitur apa pun. Tujuannya membuktikan
 * bahwa rangkaian yang rapuh sudah benar sebelum flow ujian yang panjang
 * ditulis di atasnya:
 *
 *   1. ChromeDriver bisa dijalankan dan versinya cocok dengan Chrome.
 *   2. `StartsServer` menyalakan server di port dari `APP_URL`.
 *   3. Server itu memakai `.env.dusk.local` (sqlite Dusk), bukan MySQL
 *      pengembangan.
 *   4. `DatabaseTruncation` menyiapkan skema di file sqlite yang sama yang
 *      dilihat server.
 *
 * Kalau test ini gagal, tidak ada gunanya membaca kegagalan flow ujian:
 * yang rusak ada di infrastruktur, bukan di fitur.
 */
class SmokeTest extends DuskTestCase
{
    use DatabaseTruncation;

    public function test_halaman_login_benar_benar_dirender_browser(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visit('/login')
                ->waitFor('input[name="username"]')
                ->assertPresent('input[name="username"]')
                ->assertPresent('input[name="password"]')
                ->assertSee('Masuk');
        });
    }

    public function test_middleware_mengalihkan_tamu_dari_dashboard(): void
    {
        $this->browse(function (Browser $browser): void {
            $browser->visit('/dashboard')
                ->waitForLocation('/login')
                ->assertPathIs('/login');
        });
    }
}
