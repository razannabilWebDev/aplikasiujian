<?php

declare(strict_types=1);

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Ganti kata sandi mandiri & akun terkunci (tasklist 8.6).
 *
 * Tiga hal yang dijaga test ini:
 *
 *  1. Akun yang sandinya ditetapkan orang lain TIDAK bisa memakai halaman
 *     mana pun sebelum menggantinya (middleware `password.changed`).
 *  2. "Mengganti" dengan sandi yang sama persis ditolak — kalau tidak,
 *     flag terangkat tanpa ada perubahan nyata.
 *  3. Sandi lama tetap harus benar, supaya form ini tidak menjadi pintu
 *     pengganti akun bagi orang yang sudah kebetulan memegang sesi.
 */
class ChangePasswordTest extends TestCase
{
    use RefreshDatabase;

    public function test_halaman_ganti_sandi_dapat_dirender(): void
    {
        $this->actingAs(User::factory()->guru()->create())
            ->get(route('account.password.edit'))
            ->assertOk()
            ->assertSee('Ganti Kata Sandi')
            ->assertSee('Kata Sandi Saat Ini', false);
    }

    public function test_pengguna_dapat_mengganti_kata_sandi_sendiri(): void
    {
        $user = User::factory()->siswa()->create([
            'username' => '24001',
            'password' => 'kata-sandi-lama',
        ]);

        $response = $this->actingAs($user)->put(route('account.password.update'), [
            'current_password' => 'kata-sandi-lama',
            'password' => 'kata-sandi-baru-99',
            'password_confirmation' => 'kata-sandi-baru-99',
        ]);

        $response->assertRedirect(route('student.dashboard'));
        $response->assertSessionHas('success');

        $this->assertTrue(Hash::check('kata-sandi-baru-99', $user->fresh()->password));
        $this->assertAuthenticatedAs($user);
    }

    public function test_kata_sandi_baru_wajib_berbeda_dari_kata_sandi_sekarang(): void
    {
        $user = User::factory()->siswa()->create([
            'username' => '24002',
            'password' => 'sandi-sama-aja',
        ]);

        $this->actingAs($user)
            ->put(route('account.password.update'), [
                'current_password' => 'sandi-sama-aja',
                'password' => 'sandi-sama-aja',
                'password_confirmation' => 'sandi-sama-aja',
            ])
            ->assertSessionHasErrors('password');

        $this->assertTrue(Hash::check('sandi-sama-aja', $user->fresh()->password));
    }

    public function test_kata_sandi_saat_ini_wajib_dikonfirmasi_dengan_benar(): void
    {
        $user = User::factory()->guru()->create([
            'username' => '776655',
            'password' => 'kata-sandi-asli',
        ]);

        $this->actingAs($user)
            ->put(route('account.password.update'), [
                'current_password' => 'ditebak-orang-lain',
                'password' => 'kata-sandi-baru',
                'password_confirmation' => 'kata-sandi-baru',
            ])
            ->assertSessionHasErrors('current_password');

        $this->assertTrue(Hash::check('kata-sandi-asli', $user->fresh()->password));
    }

    public function test_konfirmasi_kata_sandi_baru_harus_cocok(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->put(route('account.password.update'), [
                'current_password' => 'password',
                'password' => 'kata-sandi-baru',
                'password_confirmation' => 'berbeda-tidak-sama',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_kata_sandi_baru_minimal_enam_karakter(): void
    {
        $user = User::factory()->admin()->create();

        $this->actingAs($user)
            ->put(route('account.password.update'), [
                'current_password' => 'password',
                'password' => 'abc',
                'password_confirmation' => 'abc',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_akun_terkunci_dipantulkan_dari_semua_halaman(): void
    {
        $siswa = User::factory()->siswa()->mustChangePassword()->create([
            'username' => '24003',
            'password' => 'sandioranglain',
        ]);

        // Halaman yang paling sering dituju — dipantulkan ke form.
        $this->actingAs($siswa)
            ->get(route('student.dashboard'))
            ->assertRedirect(route('account.password.edit'));

        $this->actingAs($siswa)
            ->get(route('student.exams'))
            ->assertRedirect(route('account.password.edit'));

        // Halaman admin pun ditahan, walaupun siswa sudah pasti 403 oleh
        // `role:` — yang diuji di sini adalah middleware-nya, bukan RBAC-nya.
        $this->actingAs($siswa)
            ->get(route('users.index'))
            ->assertRedirect(route('account.password.edit'));

        // Form ganti sandi sendiri tetap terbuka.
        $this->actingAs($siswa)
            ->get(route('account.password.edit'))
            ->assertOk();

        // Dan jalan keluar tetap ada.
        $this->actingAs($siswa)
            ->post(route('logout'))
            ->assertRedirect(route('login'));
    }

    public function test_permintaan_json_membalas_403_bila_sandi_belum_diganti(): void
    {
        $siswa = User::factory()->siswa()->mustChangePassword()->create([
            'username' => '24004',
            'password' => 'sandioranglain',
        ]);

        /*
         * Endpoint ruang ujian memakai jalur JSON yang sama: ia tidak bisa
         * mengikuti redirect ke halaman HTML, dan galat yang tidak dipahami
         * akan membuat autosave/heartbeat gagal diam-diam. Karena itu
         * middleware membalas 403, bukan 302.
         *
         * `student.dashboard` dipakai sebagai wakilnya karena seluruh rute
         * `api/exam/*` mewajibkan `sessions/{session}` yang sudah ada di
         * basis data — binding model menemui 404 jauh sebelum middleware
         * sempat berbicara, dan membuat sesi ujian lengkap hanya untuk satu
         * asersi menambah setup yang panjang tanpa menambah nilai.
         */
        $this->actingAs($siswa)
            ->getJson(route('student.dashboard'))
            ->assertForbidden();

        // Bentuk HTML-nya tetap redirect, bukan 403.
        $this->actingAs($siswa)
            ->get(route('student.dashboard'))
            ->assertRedirect(route('account.password.edit'));
    }

    public function test_login_mengarahkan_langsung_ke_form_ganti_sandi(): void
    {
        User::factory()->siswa()->mustChangePassword()->create([
            'username' => '24005',
            'password' => 'sandioranglain',
        ]);

        $this->post(route('login.store'), [
            'username' => '24005',
            'password' => 'sandioranglain',
        ])->assertRedirect(route('account.password.edit'));
    }

    public function test_setelah_berhasil_mengganti_sandi_seluruh_sistem_terbuka(): void
    {
        $siswa = User::factory()->siswa()->mustChangePassword()->create([
            'username' => '24006',
            'password' => 'sandioranglain',
        ]);

        $this->post(route('login.store'), [
            'username' => '24006',
            'password' => 'sandioranglain',
        ])->assertRedirect(route('account.password.edit'));

        $this->put(route('account.password.update'), [
            'current_password' => 'sandioranglain',
            'password' => 'sandi-punya-saya',
            'password_confirmation' => 'sandi-punya-saya',
        ])->assertRedirect(route('student.dashboard'));

        $this->assertFalse($siswa->fresh()->mustChangePassword());
        $this->get(route('student.dashboard'))->assertOk();
    }

    public function test_akun_bawaan_factory_tidak_terkunci(): void
    {
        // Jaminan regresi: kalau suatu hari default kolom berubah menjadi
        // `true`, hampir seluruh suite (login, ujian, Dusk) mendadak gagal
        // dengan galat yang sulit dilacak. Lebih baik gagal di sini.
        $user = User::factory()->siswa()->create();

        $this->assertFalse($user->mustChangePassword());
        $this->get(route('login'))->assertOk();
    }
}
