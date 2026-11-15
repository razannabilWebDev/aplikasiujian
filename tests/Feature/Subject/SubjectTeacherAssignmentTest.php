<?php

declare(strict_types=1);

namespace Tests\Feature\Subject;

use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Penetapan guru pengampu mapel (PRD § 4H "Guru Pengampu Mapel").
 *
 * Hanya Admin yang bisa sampai ke halaman ini (middleware `role:admin` +
 * SubjectPolicy). Pivot `teacher_subjects` bersifat many-to-many: satu guru
 * boleh mengampu beberapa mapel (guru yang mengajar mapel berbeda per
 * tingkat kelas), satu mapel boleh diampu beberapa guru.
 */
final class SubjectTeacherAssignmentTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    private User $guru;

    private Subject $mtk;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
        $this->guru = User::factory()->guru()->create();
        $this->mtk = Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);
    }

    /**
     * @param  array<int, int>  $teacherIds
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function payload(array $teacherIds = [], array $overrides = []): array
    {
        return array_merge([
            'name' => 'Matematika',
            'code' => 'MTK',
            'description' => 'Mapel utama.',
            'teacher_ids' => $teacherIds,
        ], $overrides);
    }

    public function test_admin_menetapkan_dan_melepas_guru_pengampu(): void
    {
        $guruDua = User::factory()->guru()->create();

        $this->actingAs($this->admin)
            ->put(route('subjects.update', $this->mtk), $this->payload([$this->guru->id, $guruDua->id]))
            ->assertRedirect(route('subjects.index'))
            ->assertSessionHas('success');

        $this->assertSame(
            [$this->guru->id, $guruDua->id],
            $this->mtk->teachers()->pluck('users.id')->sort()->values()->all(),
        );

        // Satu guru boleh mengampu BEBERAPA mapel (skenario guru multi-mapel).
        $fis = Subject::factory()->create(['name' => 'Fisika', 'code' => 'FIS']);

        $this->actingAs($this->admin)
            ->put(route('subjects.update', $fis), $this->payload([$this->guru->id], [
                'name' => 'Fisika',
                'code' => 'FIS',
                'description' => 'Mapel kedua untuk guru yang sama.',
            ]))
            ->assertRedirect(route('subjects.index'));

        $this->assertTrue($this->guru->teachesSubject($fis->id));
        $this->assertSame(2, $this->guru->subjects()->count());

        // Menyimpan tanpa field `teacher_ids` TIDAK melepas penetapan yang ada.
        $this->actingAs($this->admin)
            ->put(route('subjects.update', $this->mtk), [
                'name' => 'Matematika',
                'code' => 'MTK',
                'description' => 'Tanpa field pengampu.',
            ])
            ->assertRedirect(route('subjects.index'));

        $this->assertSame(2, $this->mtk->teachers()->count());

        // Melepas semua: array kosong berarti daftar pengampu final kosong.
        $this->actingAs($this->admin)
            ->put(route('subjects.update', $this->mtk), $this->payload([]))
            ->assertRedirect(route('subjects.index'));

        $this->assertSame(0, $this->mtk->teachers()->count());
    }

    public function test_form_edit_menampilkan_daftar_guru_dan_yang_diampu(): void
    {
        $this->guru->subjects()->attach($this->mtk->id);

        $this->actingAs($this->admin)
            ->get(route('subjects.edit', $this->mtk))
            ->assertOk()
            ->assertSee($this->guru->name);
    }

    public function test_id_siswa_ditolak_sebagai_pengampu(): void
    {
        $siswa = User::factory()->siswa()->create();

        $this->actingAs($this->admin)
            ->put(route('subjects.update', $this->mtk), $this->payload([$siswa->id]))
            ->assertSessionHasErrors('teacher_ids');

        $this->assertSame(0, $this->mtk->teachers()->count());
    }

    public function test_guru_nonaktif_ditolak_sebagai_pengampu(): void
    {
        $guruNonaktif = User::factory()->guru()->inactive()->create();

        $this->actingAs($this->admin)
            ->put(route('subjects.update', $this->mtk), $this->payload([$guruNonaktif->id]))
            ->assertSessionHasErrors('teacher_ids');

        $this->assertSame(0, $this->mtk->teachers()->count());
    }

    public function test_pivot_menolak_kombinasi_duplikat(): void
    {
        // `sync` dengan ID ganda tidak boleh melanggar unique(user_id, subject_id).
        $this->actingAs($this->admin)
            ->put(route('subjects.update', $this->mtk), $this->payload([$this->guru->id, $this->guru->id]))
            ->assertRedirect(route('subjects.index'));

        $this->assertSame(1, $this->mtk->teachers()->count());
    }

    public function test_daftar_mapel_menampilkan_jumlah_pengampu(): void
    {
        $this->guru->subjects()->attach($this->mtk->id);

        $this->actingAs($this->admin)
            ->get(route('subjects.index'))
            ->assertOk()
            ->assertSee('1 guru');
    }
}
