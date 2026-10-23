<?php

declare(strict_types=1);

namespace Tests\Feature\Question;

use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Bank Soal — daftar dikelompokkan per mapel + edit cepat di dalam panel.
 *
 * Yang dijaga:
 *  - halaman daftar menampilkan satu baris per mapel dan tetap memuat teks
 *    soal di dalam panel (tanpa JavaScript pun soal terbaca);
 *  - form cepat hanya bisa dibuka pemilik soal / admin;
 *  - simpan AJAX mengembalikan ringkasan yang sudah tersanitasi dan tidak
 *    mengubah perilaku submit biasa (redirect) yang sudah ada;
 *  - validasi AJAX tetap memakai UpdateQuestionRequest (422 + errors).
 */
final class QuestionInlineEditTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private User $guruLain;

    private Subject $matematika;

    private Subject $fisika;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = User::factory()->guru()->create();
        $this->guruLain = User::factory()->guru()->create();
        $this->matematika = Subject::factory()->create(['name' => 'Matematika', 'code' => 'MTK']);
        $this->fisika = Subject::factory()->create(['name' => 'Fisika', 'code' => 'FIS']);
    }

    public function test_daftar_bank_soal_dikelompokkan_per_mapel_dan_memuat_isi_panel(): void
    {
        Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->matematika->id,
            'text' => 'SOAL-MTK-PERTAMA',
        ]);

        Question::factory()->essay()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->matematika->id,
            'text' => 'SOAL-MTK-KEDUA',
        ]);

        Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->fisika->id,
            'text' => 'SOAL-FISIKA',
        ]);

        $this->actingAs($this->guru)
            ->get(route('questions.index'))
            ->assertOk()
            // Satu baris per mapel (bukan per soal) + panel yang bisa dibuka.
            ->assertSee('data-subject-group', false)
            ->assertSee('data-subject-toggle', false)
            ->assertSee('Jumlah Soal')
            ->assertSee('Matematika')
            ->assertSee('Fisika')
            // Isi panel tetap dirender server-side: teks soal harus ada di
            // HTML meskipun panel sedang tertutup.
            ->assertSee('SOAL-MTK-PERTAMA')
            ->assertSee('SOAL-MTK-KEDUA')
            ->assertSee('SOAL-FISIKA');
    }

    public function test_form_inline_hanya_bisa_dibuka_pemilik_soal_atau_admin(): void
    {
        $milikSaya = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->matematika->id,
            'text' => 'SOAL-UNTUK-FORM-INLINE',
        ]);

        $this->actingAs($this->guru)
            ->get(route('questions.inline-form', $milikSaya))
            ->assertOk()
            ->assertSee('data-inline-question-form', false)
            ->assertSee('Simpan Perubahan')
            // Mapel dikunci: hanya hidden input, bukan select.
            ->assertSee('name="subject_id"', false)
            ->assertDontSee('<select name="subject_id"', false);

        // Guru lain tidak boleh membuka form soal orang lain.
        $this->actingAs($this->guruLain)
            ->get(route('questions.inline-form', $milikSaya))
            ->assertForbidden();

        // Admin boleh mengelola semua soal.
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('questions.inline-form', $milikSaya))
            ->assertOk();
    }

    public function test_simpan_ajax_mengembalikan_ringkasan_yang_sudah_disanitasi(): void
    {
        $soal = Question::factory()->essay()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->matematika->id,
            'text' => 'Teks lama',
        ]);

        $response = $this->actingAs($this->guru)
            ->putJson(route('questions.update', $soal), [
                'subject_id' => $this->matematika->id,
                'type' => 'essay',
                'text' => '<script>alert(1)</script><p>Teks <strong>baru</strong></p>',
                'category' => 'Bab Baru',
                'default_points' => 15,
            ])
            ->assertOk()
            ->assertJsonPath('message', 'Soal berhasil diperbarui.');

        $summary = (string) $response->json('summary_html');

        // Ringkasan dirender sebagai markup aman, bukan HTML ter-escape.
        $this->assertStringContainsString('<strong>baru</strong>', $summary);
        $this->assertStringNotContainsString('&lt;strong&gt;', $summary);
        $this->assertStringNotContainsString('alert(1)', $summary);
        $this->assertStringContainsString('Bab Baru', $summary);
        $this->assertStringContainsString('15 poin', $summary);

        $this->assertSame(
            '<p>Teks <strong>baru</strong></p>',
            $soal->refresh()->text,
        );
    }

    public function test_validasi_ajax_mengembalikan_422_dan_error_per_field(): void
    {
        $soal = Question::factory()->essay()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->matematika->id,
        ]);

        $this->actingAs($this->guru)
            ->putJson(route('questions.update', $soal), [
                'subject_id' => $this->matematika->id,
                'type' => 'essay',
                'text' => '',
                'default_points' => 0,
            ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['text', 'default_points']);
    }

    public function test_submit_biasa_tetap_redirect_ke_daftar_soal(): void
    {
        $soal = Question::factory()->essay()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->matematika->id,
        ]);

        // Tanpa header Accept: application/json, perilaku lama harus utuh
        // (fallback tanpa JavaScript memakai jalur ini).
        $this->actingAs($this->guru)
            ->put(route('questions.update', $soal), [
                'subject_id' => $this->matematika->id,
                'type' => 'essay',
                'text' => 'Teks dari submit biasa',
                'default_points' => 10,
            ])
            ->assertRedirect(route('questions.index'))
            ->assertSessionHas('success');

        $this->assertSame('Teks dari submit biasa', $soal->refresh()->text);
    }
}
