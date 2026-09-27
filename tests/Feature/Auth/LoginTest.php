<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class LoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_masuk_dapat_dirender(): void
    {
        $this->get(route('login'))
            ->assertOk()
            ->assertSee('NIS / NIP', false);
    }

    public function test_pengguna_dapat_login_menggunakan_username(): void
    {
        $user = User::factory()->guru()->create([
            'username' => '998877',
            'password' => 'rahasia-kuat',
        ]);

        $response = $this->post(route('login.store'), [
            'username' => '998877',
            'password' => 'rahasia-kuat',
        ]);

        $this->assertAuthenticatedAs($user);
        $response->assertRedirect(route('dashboard'));
    }

    public function test_login_gagal_dengan_kata_sandi_salah(): void
    {
        User::factory()->siswa()->create([
            'username' => '24001',
            'password' => 'password',
        ]);

        $this->post(route('login.store'), [
            'username' => '24001',
            'password' => 'salah-banget',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_username_wajib_diisi(): void
    {
        $this->post(route('login.store'), [
            'username' => '',
            'password' => 'password',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_login_dibatasi_rate_limit(): void
    {
        User::factory()->siswa()->create([
            'username' => '24002',
            'password' => 'password',
        ]);

        // 5 percobaan gagal, percobaan ke-6 harus terkunci.
        for ($i = 0; $i < 5; $i++) {
            $this->post(route('login.store'), [
                'username' => '24002',
                'password' => 'salah',
            ]);
        }

        $this->post(route('login.store'), [
            'username' => '24002',
            'password' => 'password',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_siswa_diarahkan_ke_dasbor_siswa_setelah_login(): void
    {
        User::factory()->siswa()->create([
            'username' => '24003',
            'password' => 'password',
            'role' => UserRole::Siswa,
        ]);

        $this->post(route('login.store'), [
            'username' => '24003',
            'password' => 'password',
        ])->assertRedirect(route('student.dashboard'));
    }

    public function test_pengguna_bisa_keluar(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->post(route('logout'))
            ->assertRedirect(route('login'));

        $this->assertGuest();
    }

    public function test_halaman_masuk_tidak_bisa_diakses_saat_sudah_login(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('login'))
            ->assertRedirect(route('dashboard'));
    }
}
