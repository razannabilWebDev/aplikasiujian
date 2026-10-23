<?php

declare(strict_types=1);

namespace Tests\Feature\Dashboard;

use App\Enums\ExamStatus;
use App\Models\Exam;
use App\Models\ExamClass;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Kartu "Ujian Terakhir" & "Ujian Mendatang" pada dasbor guru.
 *
 * Dua hal yang dijaga di sini:
 *  1. Isi kartu mengikuti jadwal (end_time lewat / start_time di depan),
 *     bukan kolom `status` yang bisa basi.
 *  2. Cakupan data = ujian milik guru itu sendiri, konsisten dengan
 *     `ExamController::index()` dan janji pada alert "Cakupan akses".
 */
class GuruDashboardTest extends TestCase
{
    use RefreshDatabase;

    public function test_kartu_menampilkan_ujian_terakhir_dan_mendatang_milik_guru(): void
    {
        $guru = User::factory()->guru()->create();
        $subject = Subject::factory()->create(['name' => 'Matematika']);

        $recent = Exam::factory()->create([
            'created_by' => $guru->id,
            'subject_id' => $subject->id,
            'title' => 'PAS Matematika',
            'start_time' => now()->subDays(2),
            'end_time' => now()->subDay(),
        ]);

        ExamClass::create([
            'exam_id' => $recent->id,
            'class_name' => 'XI-A',
        ]);

        $upcoming = Exam::factory()->create([
            'created_by' => $guru->id,
            'subject_id' => $subject->id,
            'title' => 'Ulangan Fisika',
            'start_time' => now()->addDay(),
            'end_time' => now()->addDays(2),
        ]);

        ExamClass::create([
            'exam_id' => $upcoming->id,
            'class_name' => 'XII-B',
        ]);

        $this->actingAs($guru)
            ->get(route('dashboard'))
            ->assertOk()
            // Kartu ujian terakhir
            ->assertSee('Ujian Terakhir')
            ->assertSee('PAS Matematika')
            ->assertSee('Selesai '.$recent->end_time->format('d M Y H:i'))
            ->assertSee('XI-A')
            // Kartu ujian mendatang
            ->assertSee('Ujian Mendatang')
            ->assertSee('Ulangan Fisika')
            ->assertSee('Mulai '.$upcoming->start_time->format('d M Y H:i'))
            ->assertSee('XII-B');
    }

    /**
     * Regresi: kartu "Rata-rata Nilai" pada dasbor guru dihapus (2026-10-23).
     *
     * Isinya dulu hanya placeholder "—" dengan hint "Tersedia pada Fase 3
     * (PRD)"; angka rata-rata yang sebenarnya ada di halaman Rekap Nilai.
     * Assertion ini menjaga placeholder itu tidak muncul kembali.
     */
    public function test_kartu_placeholder_rata_rata_nilai_tidak_ditampilkan(): void
    {
        $guru = User::factory()->guru()->create();

        $this->actingAs($guru)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Soal Milik Saya')
            ->assertSee('Total Ujian')
            ->assertDontSee('Rata-rata Nilai')
            ->assertDontSee('Tersedia pada Fase 3');
    }

    public function test_kartu_tidak_menampilkan_ujian_guru_lain_dan_ujian_berlangsung(): void
    {
        $guru = User::factory()->guru()->create();
        $guruLain = User::factory()->guru()->create();

        Exam::factory()->create([
            'created_by' => $guruLain->id,
            'title' => 'Ujian Milik Guru Lain',
            'start_time' => now()->addDay(),
            'end_time' => now()->addDays(2),
        ]);

        Exam::factory()->ongoing()->create([
            'created_by' => $guru->id,
            'title' => 'Ujian Sedang Berlangsung',
            'status' => ExamStatus::Ongoing,
        ]);

        $this->actingAs($guru)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('Belum ada ujian yang telah selesai dilaksanakan.')
            ->assertSee('Belum ada ujian yang dijadwalkan.')
            ->assertDontSee('Ujian Milik Guru Lain')
            ->assertDontSee('Ujian Sedang Berlangsung');
    }
}
