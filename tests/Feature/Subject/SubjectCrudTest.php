<?php

declare(strict_types=1);

namespace Tests\Feature\Subject;

use App\Models\Exam;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * CRUD Mata Pelajaran (tasklist 8.5).
 *
 * Tiga keputusan yang dikunci di sini:
 *  1. Halaman Admin SAJA (middleware `role:admin` + `SubjectPolicy`).
 *  2. Mapel terpakai (soal/ujian) tidak boleh dihapus — 403, bukan diam-diam.
 *  3. `code` dinormalisasi huruf besar + trim, sehingga `unique` tidak bisa
 *     ditipu dengan "mtk" vs "MTK".
 */
final class SubjectCrudTest extends TestCase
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
        $this->get(route('subjects.index'))->assertRedirect(route('login'));
        $this->get(route('subjects.create'))->assertRedirect(route('login'));
    }

    public function test_guru_tidak_boleh_membuka_halaman_mata_pelajaran(): void
    {
        $this->actingAs(User::factory()->guru()->create())
            ->get(route('subjects.index'))
            ->assertForbidden();

        $this->actingAs(User::factory()->guru()->create())
            ->get(route('subjects.create'))
            ->assertForbidden();
    }

    public function test_guru_tidak_boleh_menambah_mapel_langsung_lewat_url(): void
    {
        // Menu sidebar sudah menyembunyikan halaman ini untuk guru, tapi URL
        // masih bisa diketik/di-bookmark. Middleware harus menutupnya.
        $this->actingAs(User::factory()->guru()->create())
            ->post(route('subjects.store'), [
                'name' => 'Diusulkan Guru',
                'code' => 'DUS',
            ])
            ->assertForbidden();

        $this->assertDatabaseMissing('subjects', ['code' => 'DUS']);
    }

    public function test_admin_dapat_membuka_daftar_dan_form(): void
    {
        $subject = Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);

        $this->actingAs($this->admin)
            ->get(route('subjects.index'))
            ->assertOk()
            ->assertSee('Matematika')
            ->assertSee('MTK');

        $this->actingAs($this->admin)
            ->get(route('subjects.create'))
            ->assertOk()
            ->assertSee('Tambah Mata Pelajaran');

        $this->actingAs($this->admin)
            ->get(route('subjects.edit', $subject))
            ->assertOk()
            ->assertSee('Ubah Mata Pelajaran')
            ->assertSee('MTK');
    }

    /*
    |--------------------------------------------------------------------------
    | Tambah
    |--------------------------------------------------------------------------
    */

    public function test_admin_dapat_menambah_mata_pelajaran(): void
    {
        $this->actingAs($this->admin)
            ->post(route('subjects.store'), [
                'name' => 'Bahasa Inggris',
                'code' => 'BIG',
                'description' => 'Pelajaran Bahasa Inggris',
            ])
            ->assertRedirect(route('subjects.index'));

        $this->assertDatabaseHas('subjects', [
            'name' => 'Bahasa Inggris',
            'code' => 'BIG',
        ]);
    }

    public function test_kode_dinormalisasi_menjadi_huruf_besar_dan_bersih(): void
    {
        $this->actingAs($this->admin)
            ->post(route('subjects.store'), [
                'name' => 'Kimia',
                'code' => '  kIm ',
            ])
            ->assertRedirect(route('subjects.index'));

        $this->assertDatabaseHas('subjects', ['code' => 'KIM']);
    }

    public function test_deskripsi_kosong_disimpan_sebagai_null(): void
    {
        $this->actingAs($this->admin)->post(route('subjects.store'), [
            'name' => 'Sejarah',
            'code' => 'SEJ',
            'description' => '   ',
        ]);

        $this->assertNull(Subject::query()->where('code', 'SEJ')->value('description'));
    }

    public function test_nama_harus_unik(): void
    {
        Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);

        $this->actingAs($this->admin)
            ->post(route('subjects.store'), [
                'name' => 'Matematika',
                'code' => 'MTK2',
            ])
            ->assertSessionHasErrors('name');
    }

    public function test_kode_harus_unik_setelah_dinormalisasi(): void
    {
        Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);

        // Huruf kecil + spasi tidak boleh membuat baris kedua dengan kode sama.
        $this->actingAs($this->admin)
            ->post(route('subjects.store'), [
                'name' => 'Matematika Dasar',
                'code' => ' mtk ',
            ])
            ->assertSessionHasErrors('code');

        $this->assertSame(1, Subject::query()->where('code', 'MTK')->count());
    }

    public function test_nama_dan_kode_wajib_diisi(): void
    {
        $this->actingAs($this->admin)
            ->post(route('subjects.store'), ['name' => '', 'code' => ''])
            ->assertSessionHasErrors(['name', 'code']);

        $this->assertSame(0, Subject::query()->count());
    }

    /*
    |--------------------------------------------------------------------------
    | Ubah
    |--------------------------------------------------------------------------
    */

    public function test_admin_dapat_mengubah_mata_pelajaran(): void
    {
        $subject = Subject::factory()->create(['name' => 'Fisika', 'code' => 'FIS']);

        $this->actingAs($this->admin)
            ->put(route('subjects.update', $subject), [
                'name' => 'Fisika Dasar',
                'code' => 'fisika',
                'description' => 'Fisika kelas X',
            ])
            ->assertRedirect(route('subjects.index'));

        $subject->refresh();

        $this->assertSame('Fisika Dasar', $subject->name);
        $this->assertSame('FISIKA', $subject->code);
    }

    public function test_update_tanpa_perubahan_tidak_ditolak_sebagai_duplikat(): void
    {
        $subject = Subject::factory()->create(['name' => 'Biologi', 'code' => 'BIO']);

        $this->actingAs($this->admin)
            ->put(route('subjects.update', $subject), [
                'name' => 'Biologi',
                'code' => 'BIO',
                'description' => 'Deskripsi baru',
            ])
            ->assertSessionHasNoErrors();

        $this->assertSame('Deskripsi baru', $subject->fresh()->description);
    }

    public function test_kode_yang_sudah_di_pakai_mapel_lain_ditolak(): void
    {
        Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);
        $lain = Subject::factory()->create(['name' => 'Fisika', 'code' => 'FIS']);

        $this->actingAs($this->admin)
            ->put(route('subjects.update', $lain), [
                'name' => 'Fisika',
                'code' => 'MTK',
            ])
            ->assertSessionHasErrors('code');

        $this->assertSame('FIS', $lain->fresh()->code);
    }

    /*
    |--------------------------------------------------------------------------
    | Hapus — hanya kalau belum terpakai
    |--------------------------------------------------------------------------
    */

    public function test_mapel_belum_terpakai_bisa_dihapus(): void
    {
        $subject = Subject::factory()->create(['name' => 'Informatika', 'code' => 'INF']);

        $this->actingAs($this->admin)
            ->delete(route('subjects.destroy', $subject))
            ->assertRedirect(route('subjects.index'));

        $this->assertDatabaseMissing('subjects', ['id' => $subject->id]);
    }

    public function test_mapel_yang_sudah_punya_soal_tidak_bisa_dihapus(): void
    {
        $subject = Subject::factory()->create();
        Question::factory()->create(['subject_id' => $subject->id]);

        $this->actingAs($this->admin)
            ->delete(route('subjects.destroy', $subject))
            ->assertForbidden();

        $this->assertDatabaseHas('subjects', ['id' => $subject->id]);
    }

    public function test_mapel_yang_sudah_punya_ujian_tidak_bisa_dihapus(): void
    {
        $subject = Subject::factory()->create();
        Exam::factory()->create([
            'subject_id' => $subject->id,
            'created_by' => $this->admin->id,
        ]);

        $this->actingAs($this->admin)
            ->delete(route('subjects.destroy', $subject))
            ->assertForbidden();

        $this->assertDatabaseHas('subjects', ['id' => $subject->id]);
    }

    public function test_tombol_hapus_tidak_dirender_untuk_mapel_terpakai(): void
    {
        $terpakai = Subject::factory()->create(['name' => 'Terpakai', 'code' => 'TPA']);
        Question::factory()->create(['subject_id' => $terpakai->id]);

        $belumTerpakai = Subject::factory()->create(['name' => 'Belum Terpakai', 'code' => 'BKP']);

        $response = $this->actingAs($this->admin)->get(route('subjects.index'));

        // Hook `data-subject-delete`, bukan URL: `/subjects/1` berawalan sama
        // dengan tautan ubah `/subjects/1/edit`, jadi `assertDontSee(url)`
        // akan salah gagal walau tombolnya memang tidak dirender.
        $response->assertOk()
            ->assertDontSee('data-subject-delete="'.$terpakai->id.'"', escape: false)
            ->assertSee('data-subject-delete="'.$belumTerpakai->id.'"', escape: false);
    }

    /*
    |--------------------------------------------------------------------------
    | Filter
    |--------------------------------------------------------------------------
    */

    public function test_daftar_dapat_dicari_berdasarkan_nama(): void
    {
        Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);
        Subject::factory()->create(['name' => 'Bahasa Indonesia', 'code' => 'BID']);

        $this->actingAs($this->admin)
            ->get(route('subjects.index', ['q' => 'Bahasa']))
            ->assertOk()
            ->assertSee('Bahasa Indonesia')
            ->assertDontSee('Matematika');
    }

    public function test_daftar_dapat_dicari_berdasarkan_kode(): void
    {
        Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);
        Subject::factory()->create(['name' => 'Fisika', 'code' => 'FIS']);

        $this->actingAs($this->admin)
            ->get(route('subjects.index', ['q' => 'FIS']))
            ->assertOk()
            ->assertSee('Fisika')
            ->assertDontSee('Matematika');
    }

    public function test_pencarian_kosong_menampilkan_semua_mapel(): void
    {
        Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);
        Subject::factory()->create(['name' => 'Fisika', 'code' => 'FIS']);

        $this->actingAs($this->admin)
            ->get(route('subjects.index'))
            ->assertOk()
            ->assertSee('Matematika')
            ->assertSee('Fisika');
    }

    /*
    |--------------------------------------------------------------------------
    | Integrasi ke modul yang memakai mapel
    |--------------------------------------------------------------------------
    */

    public function test_mapel_baru_langsung_tampil_di_dropdown_bank_soal(): void
    {
        Subject::query()->delete();

        $this->actingAs($this->admin)->post(route('subjects.store'), [
            'name' => 'Informatika',
            'code' => 'INF',
        ]);

        $this->actingAs($this->admin)
            ->get(route('questions.create'))
            ->assertOk()
            ->assertSee('Informatika');
    }

    public function test_mapel_baru_langsung_tampil_di_filter_kelola_ujian(): void
    {
        Subject::query()->delete();

        $this->actingAs($this->admin)->post(route('subjects.store'), [
            'name' => 'Informatika',
            'code' => 'INF',
        ]);

        $this->actingAs($this->admin)
            ->get(route('exams.index'))
            ->assertOk()
            ->assertSee('Informatika');
    }
}
