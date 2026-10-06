<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Kelola Pengguna (PRD § 2H) — RBAC admin-only, CRUD, reset kata sandi,
 * dan nonaktifkan akun (bukan hard delete, agar riwayat nilai tetap utuh).
 */
final class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    /*
    |--------------------------------------------------------------------------
    | RBAC
    |--------------------------------------------------------------------------
    */

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        $this->get(route('users.index'))->assertRedirect(route('login'));
        $this->get(route('users.create'))->assertRedirect(route('login'));
    }

    public function test_guru_dan_siswa_tidak_boleh_mengakses_kelola_pengguna(): void
    {
        $this->actingAs(User::factory()->guru()->create())
            ->get(route('users.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_admin_dapat_membuka_daftar_pengguna(): void
    {
        $this->actingAs($this->admin)
            ->get(route('users.index'))
            ->assertOk()
            ->assertSee($this->admin->name);
    }

    public function test_admin_dapat_membuka_form_tambah_ubah_dan_reset(): void
    {
        $siswa = User::factory()->siswa('X-A')->create();

        $this->actingAs($this->admin)
            ->get(route('users.create'))
            ->assertOk()
            ->assertSee('Tambah Pengguna');

        $this->actingAs($this->admin)
            ->get(route('users.edit', $siswa))
            ->assertOk()
            ->assertSee('Ubah Pengguna')
            ->assertSee($siswa->username);

        $this->actingAs($this->admin)
            ->get(route('users.password.edit', $siswa))
            ->assertOk()
            ->assertSee('Kata Sandi Baru');
    }

    public function test_guru_tidak_boleh_membuka_form_tambah_pengguna(): void
    {
        $this->actingAs(User::factory()->guru()->create())
            ->get(route('users.create'))
            ->assertForbidden();
    }

    /*
    |--------------------------------------------------------------------------
    | Tambah
    |--------------------------------------------------------------------------
    */

    public function test_admin_dapat_menambah_siswa_baru(): void
    {
        $response = $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Siswa Baru',
            'username' => '25001',
            'email' => '',
            'role' => UserRole::Siswa->value,
            'class_name' => 'x-a',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);

        $response->assertRedirect(route('users.index'));

        $user = User::query()->where('username', '25001')->firstOrFail();

        $this->assertSame('Siswa Baru', $user->name);
        $this->assertSame(UserRole::Siswa, $user->role);
        // Kelas dinormalisasi ke huruf kapital lewat ClassLabel.
        $this->assertSame('X-A', $user->class_name);
        $this->assertTrue($user->isActive());
        $this->assertTrue(Hash::check('rahasia123', $user->password));
        // Kata sandinya ditetapkan admin, jadi akunnya terkunci sampai
        // pemiliknya menggantinya sendiri (tasklist 8.6).
        $this->assertTrue($user->mustChangePassword());
    }

    public function test_username_harus_unik(): void
    {
        User::factory()->siswa()->create(['username' => '24001']);

        $this->actingAs($this->admin)
            ->post(route('users.store'), [
                'name' => 'Duplikat',
                'username' => '24001',
                'role' => UserRole::Siswa->value,
                'class_name' => 'X-A',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])
            ->assertSessionHasErrors('username');
    }

    public function test_siswa_wajib_punya_kelas(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.store'), [
                'name' => 'Tanpa Kelas',
                'username' => '25002',
                'role' => UserRole::Siswa->value,
                'class_name' => '',
                'password' => 'rahasia123',
                'password_confirmation' => 'rahasia123',
            ])
            ->assertSessionHasErrors('class_name');
    }

    public function test_kata_sandi_awal_minimal_enam_karakter(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.store'), [
                'name' => 'Pendek',
                'username' => '25003',
                'role' => UserRole::Siswa->value,
                'class_name' => 'X-A',
                'password' => '123',
                'password_confirmation' => '123',
            ])
            ->assertSessionHasErrors('password');
    }

    public function test_peran_non_siswa_tidak_menyimpan_kelas(): void
    {
        $this->actingAs($this->admin)->post(route('users.store'), [
            'name' => 'Guru Baru',
            'username' => 'G-01',
            'role' => UserRole::Guru->value,
            'class_name' => 'X-A',
            'password' => 'rahasia123',
            'password_confirmation' => 'rahasia123',
        ]);

        $guru = User::query()->where('username', 'G-01')->firstOrFail();

        $this->assertSame(UserRole::Guru, $guru->role);
        $this->assertNull($guru->class_name);
    }

    /*
    |--------------------------------------------------------------------------
    | Ubah
    |--------------------------------------------------------------------------
    */

    public function test_admin_dapat_mengubah_profil_pengguna(): void
    {
        $siswa = User::factory()->siswa('X-A')->create();

        $this->actingAs($this->admin)
            ->put(route('users.update', $siswa), [
                'name' => 'Nama Diubah',
                'username' => $siswa->username,
                'email' => $siswa->email,
                'role' => UserRole::Siswa->value,
                'class_name' => 'X-B',
            ])
            ->assertRedirect(route('users.index'));

        $siswa->refresh();

        $this->assertSame('Nama Diubah', $siswa->name);
        $this->assertSame('X-B', $siswa->class_name);
    }

    public function test_update_tidak_mengubah_kata_sandi(): void
    {
        $siswa = User::factory()->siswa()->create();
        $before = $siswa->password;

        $this->actingAs($this->admin)->put(route('users.update', $siswa), [
            'name' => 'Tetap Sandi',
            'username' => $siswa->username,
            'email' => $siswa->email,
            'role' => UserRole::Siswa->value,
            'class_name' => 'X-A',
        ]);

        $this->assertSame($before, $siswa->fresh()->password);
    }

    /*
    |--------------------------------------------------------------------------
    | Reset kata sandi
    |--------------------------------------------------------------------------
    */

    public function test_admin_dapat_mereset_kata_sandi_tanpa_mengetahui_yang_lama(): void
    {
        $siswa = User::factory()->siswa()->create([
            'password' => Hash::make('sandi-lama'),
        ]);

        $this->assertFalse($siswa->mustChangePassword());

        $this->actingAs($this->admin)
            ->put(route('users.password.update', $siswa), [
                'password' => 'sandi-baru-123',
                'password_confirmation' => 'sandi-baru-123',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertTrue(Hash::check('sandi-baru-123', $siswa->fresh()->password));
        $this->assertFalse(Hash::check('sandi-lama', $siswa->fresh()->password));

        // Reset mengembalikan penanda "sandi ini ditetapkan orang lain",
        // sehingga akunnya kembali terkunci sampai pemiliknya mengganti
        // sandinya sendiri. Tanpa ini, reset menjadi jalan pintas untuk
        // melewati kewajiban ganti sandi (tasklist 8.6).
        $this->assertTrue($siswa->fresh()->mustChangePassword());
    }

    /*
    |--------------------------------------------------------------------------
    | Nonaktifkan / aktifkan (bukan hard delete)
    |--------------------------------------------------------------------------
    */

    public function test_menonaktifkan_akun_tidak_menghapus_baris(): void
    {
        $siswa = User::factory()->siswa()->create();

        $this->actingAs($this->admin)
            ->put(route('users.deactivate', $siswa))
            ->assertRedirect(route('users.index'));

        $siswa->refresh();

        $this->assertFalse($siswa->isActive());
        // Baris tetap ada: riwayat nilai & pelanggaran tetap bisa dibaca.
        $this->assertDatabaseHas('users', ['id' => $siswa->id]);
    }

    public function test_akun_nonaktif_tidak_bisa_login(): void
    {
        $siswa = User::factory()->siswa()->create([
            'username' => '24099',
            'password' => Hash::make('password'),
            'is_active' => false,
        ]);

        $this->post(route('login.store'), [
            'username' => '24099',
            'password' => 'password',
        ])->assertSessionHasErrors('username');

        $this->assertGuest();
    }

    public function test_akun_dapat_diaktifkan_kembali(): void
    {
        $siswa = User::factory()->siswa()->create(['is_active' => false]);

        $this->actingAs($this->admin)
            ->put(route('users.activate', $siswa))
            ->assertRedirect(route('users.index'));

        $this->assertTrue($siswa->fresh()->isActive());
    }

    public function test_admin_tidak_boleh_menonaktifkan_dirinya_sendiri(): void
    {
        $this->actingAs($this->admin)
            ->put(route('users.deactivate', $this->admin))
            ->assertForbidden();

        $this->assertTrue($this->admin->fresh()->isActive());
    }

    /*
    |--------------------------------------------------------------------------
    | Filter
    |--------------------------------------------------------------------------
    */

    public function test_daftar_dapat_difilter_berdasarkan_peran(): void
    {
        User::factory()->guru()->create(['name' => 'Guru Terlihat']);
        User::factory()->siswa()->create(['name' => 'Siswa Tersembunyi']);

        $this->actingAs($this->admin)
            ->get(route('users.index', ['role' => UserRole::Guru->value]))
            ->assertOk()
            ->assertSee('Guru Terlihat')
            ->assertDontSee('Siswa Tersembunyi');
    }

    public function test_daftar_dapat_dicari_berdasarkan_nama(): void
    {
        User::factory()->siswa()->create(['name' => 'Andi Prasetyo']);
        User::factory()->siswa()->create(['name' => 'Bunga Lestari']);

        $this->actingAs($this->admin)
            ->get(route('users.index', ['q' => 'Andi']))
            ->assertOk()
            ->assertSee('Andi Prasetyo')
            ->assertDontSee('Bunga Lestari');
    }
}
