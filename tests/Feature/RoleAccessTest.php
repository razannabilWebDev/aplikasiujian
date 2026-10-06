<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\Exam;
use App\Models\ExamSession;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Verifikasi aturan RBAC (skills/laravel_rbac.md):
 * Admin = akses penuh, Guru = miliknya sendiri, Siswa = sangat dibatasi.
 */
class RoleAccessTest extends TestCase
{
    use RefreshDatabase;

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        $this->get(route('dashboard'))->assertRedirect(route('login'));
        $this->get(route('questions.index'))->assertRedirect(route('login'));
    }

    public function test_admin_dan_guru_bisa_membuka_dasbor(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('dashboard'))
            ->assertOk();

        $this->actingAs(User::factory()->guru()->create())
            ->get(route('dashboard'))
            ->assertOk();
    }

    public function test_siswa_tidak_boleh_membuka_dasbor_admin(): void
    {
        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('dashboard'))
            ->assertForbidden();
    }

    public function test_siswa_tidak_boleh_membuka_bank_soal_maupun_ujian(): void
    {
        $siswa = User::factory()->siswa()->create();

        $this->actingAs($siswa)->get(route('questions.index'))->assertForbidden();
        $this->actingAs($siswa)->get(route('exams.index'))->assertForbidden();
        $this->actingAs($siswa)->get(route('subjects.index'))->assertForbidden();
        $this->actingAs($siswa)->get(route('reports.index'))->assertForbidden();
    }

    public function test_guru_tidak_boleh_membuka_halaman_mata_pelajaran(): void
    {
        // Keputusan 8.5: halaman "Mata Pelajaran" Admin saja. Guru tetap
        // memakai mapel lewat dropdown di Bank Soal & Kelola Ujian.
        $this->actingAs(User::factory()->guru()->create())
            ->get(route('subjects.index'))
            ->assertForbidden();
    }

    public function test_admin_boleh_membuka_halaman_mata_pelajaran(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('subjects.index'))
            ->assertOk();
    }

    public function test_mapel_terpakai_tidak_boleh_dihapus_admin_manapun(): void
    {
        $admin = User::factory()->admin()->create();
        $subject = Subject::factory()->create();

        $this->assertTrue($admin->can('delete', $subject));

        Question::factory()->create(['subject_id' => $subject->id]);

        $this->assertFalse($admin->can('delete', $subject));
    }

    public function test_siswa_tidak_boleh_membuka_halaman_kelola_pengguna(): void
    {
        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_guru_tidak_boleh_membuka_halaman_kelola_pengguna(): void
    {
        $this->actingAs(User::factory()->guru()->create())
            ->get(route('users.index'))
            ->assertForbidden();
    }

    public function test_admin_boleh_membuka_halaman_kelola_pengguna(): void
    {
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('users.index'))
            ->assertOk();
    }

    public function test_guru_hanya_boleh_mengelola_soal_miliknya_sendiri(): void
    {
        $guru = User::factory()->guru()->create();
        $guruLain = User::factory()->guru()->create();
        $subject = Subject::factory()->create();

        $soalMilikGuru = Question::factory()->create([
            'created_by' => $guru->id,
            'subject_id' => $subject->id,
        ]);

        $soalMilikGuruLain = Question::factory()->create([
            'created_by' => $guruLain->id,
            'subject_id' => $subject->id,
        ]);

        $this->actingAs($guru);

        $this->assertTrue($guru->can('update', $soalMilikGuru));
        $this->assertTrue($guru->can('delete', $soalMilikGuru));

        $this->assertFalse($guru->can('update', $soalMilikGuruLain));
        $this->assertFalse($guru->can('delete', $soalMilikGuruLain));
    }

    public function test_admin_boleh_mengelola_semua_soal(): void
    {
        $admin = User::factory()->admin()->create();
        $soal = Question::factory()->create();

        $this->assertTrue($admin->can('update', $soal));
        $this->assertTrue($admin->can('delete', $soal));
    }

    public function test_ujian_yang_sudah_ada_sesi_tidak_boleh_dihapus(): void
    {
        $admin = User::factory()->admin()->create();
        $ujian = Exam::factory()->create(['created_by' => $admin->id]);

        // Belum ada sesi -> masih boleh dihapus
        $this->assertTrue($admin->can('delete', $ujian));

        // Sudah ada sesi siswa -> dikunci agar rekap nilai tetap konsisten
        ExamSession::factory()->create(['exam_id' => $ujian->id]);

        $this->assertFalse($admin->can('delete', $ujian));
    }

    public function test_admin_tidak_bisa_menghapus_akunnya_sendiri(): void
    {
        $admin = User::factory()->admin()->create();
        $lain = User::factory()->siswa()->create();

        $this->assertFalse($admin->can('delete', $admin));
        $this->assertTrue($admin->can('delete', $lain));
    }

    /**
     * Regresi: Blade mengirim ekspresi ke direktif custom *beserta* tanda
     * kutipnya. Kalau kutip luar tidak dibuang, `@role('admin,guru')`
     * menghasilkan hasRole('admin,guru') -> satu argumen -> selalu false,
     * sehingga seluruh menu sidebar hilang untuk Admin maupun Guru.
     */
    public function test_direktif_role_blade_menerima_lebih_dari_satu_peran(): void
    {
        $admin = User::factory()->admin()->create();
        $guru = User::factory()->guru()->create();
        $siswa = User::factory()->siswa()->create();

        // Baris baru wajib: Blade mencocokkan direktif dengan pola `\B@`,
        // jadi `@endrole` harus didahului karakter non-word.
        $template = "@role('admin,guru')\nRAHASIA\n@endrole";

        $this->actingAs($admin);
        $this->assertStringContainsString(
            'RAHASIA',
            (string) $this->blade($template),
            'Menu admin+guru harus tampil untuk Admin',
        );

        $this->actingAs($guru);
        $this->assertStringContainsString(
            'RAHASIA',
            (string) $this->blade($template),
            'Menu admin+guru harus tampil untuk Guru',
        );

        $this->actingAs($siswa);
        $this->assertStringNotContainsString(
            'RAHASIA',
            (string) $this->blade($template),
            'Menu admin+guru tidak boleh tampil untuk Siswa',
        );
    }
}
