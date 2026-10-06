<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Halaman pemulihan akun (tasklist 8.6).
 *
 * Halaman ini sengaja tanpa form dan tanpa email — lihat docblock
 * `ForgotPasswordController`. Test di bawah menjaga keputusan itu tetap
 * terbuka: begitu ada input yang ditambahkan tanpa mempertimbangkan ulang
 * alasan di baliknya, `test_halaman_lupa_sandi_tidak_menerima_input`
 * akan gagal lebih dulu.
 */
class ForgotPasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_lupa_sandi_dapat_dirender(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Lupa Kata Sandi?', false)
            ->assertSee('wali kelas');
    }

    public function test_halaman_lupa_sandi_tidak_menerima_input(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            // Satu bentuk pun di halaman ini sudah cukup untuk membuka
            // jalur enumeration: pengisian yang salah akan membalas pesan
            // berbeda untuk akun yang ada dan yang tidak ada.
            ->assertDontSee('<form', false)
            ->assertDontSee('name="username"', false)
            ->assertDontSee('name="email"', false);
    }

    public function test_halaman_lupa_sandi_menjelaskan_jalur_resmi(): void
    {
        $this->get(route('password.request'))
            ->assertOk()
            ->assertSee('Kelola Pengguna', false)
            ->assertSee('Ganti Kata Sandi', false);
    }

    public function test_tautan_lupa_sandi_tersedia_di_halaman_masuk(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee(route('password.request'), false);
    }

    public function test_halaman_lupa_sandi_tidak_bisa_diakses_saat_sudah_login(): void
    {
        // `guest`: pengguna yang sudah masuk tidak lagi membutuhkannya, dan
        // melewatinya hanya menambah satu tempat yang harus dikelola.
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('password.request'))
            ->assertRedirect(route('dashboard'));
    }
}
