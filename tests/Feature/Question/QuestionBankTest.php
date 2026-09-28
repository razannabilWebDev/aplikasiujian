<?php

declare(strict_types=1);

namespace Tests\Feature\Question;

use App\Enums\QuestionType;
use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

/**
 * Bank Soal (PRD § 2D — item 4.1): CRUD, RBAC per-guru, sanitasi teks,
 * opsi pilihan ganda, dan unggah gambar.
 */
final class QuestionBankTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private User $guruLain;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = User::factory()->guru()->create();
        $this->guruLain = User::factory()->guru()->create();
        $this->subject = Subject::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function payloadPg(): array
    {
        return [
            'subject_id' => $this->subject->id,
            'type' => QuestionType::MultipleChoice->value,
            'text' => 'Hasil dari 15 + 6 x 2 adalah ...',
            'category' => 'Bilangan Bulat',
            'default_points' => 10,
            'options' => [
                'A' => '21',
                'B' => '27',
                'C' => '42',
                'D' => '45',
            ],
            'correct_answer' => 'B',
        ];
    }

    public function test_tamu_diarahkan_ke_halaman_masuk(): void
    {
        $this->get(route('questions.index'))->assertRedirect(route('login'));
        $this->get(route('questions.create'))->assertRedirect(route('login'));
    }

    public function test_siswa_tidak_boleh_membuka_bank_soal(): void
    {
        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('questions.create'))
            ->assertForbidden();
    }

    public function test_guru_bisa_membuka_form_tambah_dan_ubah(): void
    {
        $soal = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);

        $this->actingAs($this->guru)
            ->get(route('questions.create'))
            ->assertOk()
            ->assertSee('data-question-form', false)
            ->assertSee('data-option-add', false)
            ->assertSee('data-rte-editor', false);

        $this->actingAs($this->guru)
            ->get(route('questions.edit', $soal))
            ->assertOk()
            ->assertSee('Ubah Soal')
            ->assertSee((string) $this->subject->id, false);
    }

    public function test_guru_membuat_soal_pilihan_ganda(): void
    {
        $this->actingAs($this->guru)
            ->post(route('questions.store'), $this->payloadPg())
            ->assertRedirect(route('questions.index'));

        $soal = Question::query()->firstOrFail();

        $this->assertSame($this->subject->id, $soal->subject_id);
        $this->assertSame($this->guru->id, $soal->created_by);
        $this->assertSame(QuestionType::MultipleChoice, $soal->type);
        $this->assertSame('B', $soal->correct_answer);
        $this->assertSame(
            ['A' => '21', 'B' => '27', 'C' => '42', 'D' => '45'],
            $soal->options_json,
        );
        $this->assertSame(10, $soal->default_points);
    }

    public function test_admin_juga_boleh_membuat_soal(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)
            ->post(route('questions.store'), $this->payloadPg())
            ->assertRedirect(route('questions.index'));

        $this->assertSame($admin->id, Question::query()->firstOrFail()->created_by);
    }

    public function test_soal_uraian_tidak_menyimpan_opsi_dan_kunci(): void
    {
        $payload = $this->payloadPg();
        $payload['type'] = QuestionType::Essay->value;
        // Client nakal tetap mengirim opsi; service wajib mengabaikannya.
        $payload['correct_answer'] = 'A';

        $this->actingAs($this->guru)
            ->post(route('questions.store'), $payload)
            ->assertRedirect(route('questions.index'));

        $soal = Question::query()->firstOrFail();

        $this->assertSame(QuestionType::Essay, $soal->type);
        $this->assertNull($soal->options_json);
        $this->assertNull($soal->correct_answer);
    }

    public function test_teks_dengan_markup_berbahaya_disanitasi_saat_simpan(): void
    {
        $payload = $this->payloadPg();
        $payload['text'] = '<script>alert(1)</script><b onclick="x()">tebal</b>'
            .'<img src=x onerror="alert(2)"> dan <i>miring</i>';

        $this->actingAs($this->guru)
            ->post(route('questions.store'), $payload)
            ->assertRedirect(route('questions.index'));

        $this->assertSame(
            '<b>tebal</b> dan <i>miring</i>',
            Question::query()->firstOrFail()->text,
        );
    }

    public function test_gambar_soal_tersimpan_di_storage(): void
    {
        Storage::fake('public');

        $payload = $this->payloadPg();

        $this->actingAs($this->guru)
            ->post(route('questions.store'), $payload + [
                'image' => $this->gambarPng(),
            ])
            ->assertRedirect(route('questions.index'));

        $soal = Question::query()->firstOrFail();

        $this->assertNotNull($soal->image_path);
        $this->assertStringStartsWith('questions/', $soal->image_path);
        Storage::disk('public')->assertExists($soal->image_path);
    }

    /**
     * PNG 1x1 valid, di-*hardcode* (base64) supaya test tidak bergantung
     * pada ekstensi GD (environment ini tidak memasangnya).
     */
    private function gambarPng(): UploadedFile
    {
        $png = (string) base64_decode(
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==',
            true,
        );

        $path = tempnam(sys_get_temp_dir(), 'soal-png');

        file_put_contents((string) $path, $png);

        return new UploadedFile((string) $path, 'soal.png', 'image/png', null, true);
    }

    public function test_validasi_pilihan_ganda_wajib_punya_kunci_dan_opsi_cukup(): void
    {
        $payload = $this->payloadPg();
        unset($payload['correct_answer']);

        $this->actingAs($this->guru)
            ->post(route('questions.store'), $payload)
            ->assertSessionHasErrors('correct_answer');

        $satuOpsi = $this->payloadPg();
        $satuOpsi['options'] = ['A' => 'hanya satu'];

        $this->actingAs($this->guru)
            ->post(route('questions.store'), $satuOpsi)
            ->assertSessionHasErrors('options');
    }

    public function test_kunci_harus_menunjuk_opsi_yang_terisi(): void
    {
        $payload = $this->payloadPg();
        $payload['options'] = ['A' => 'x', 'B' => 'y'];
        $payload['correct_answer'] = 'D'; // D tidak terisi

        $this->actingAs($this->guru)
            ->post(route('questions.store'), $payload)
            ->assertSessionHasErrors('correct_answer');
    }

    public function test_teks_wajib_diisi_dan_poin_minimal_satu(): void
    {
        $payload = $this->payloadPg();
        $payload['text'] = '';
        $payload['default_points'] = 0;

        $this->actingAs($this->guru)
            ->post(route('questions.store'), $payload)
            ->assertSessionHasErrors(['text', 'default_points']);
    }

    public function test_guru_hanya_melihat_soal_miliknya_sendiri(): void
    {
        $milikSaya = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'text' => 'SOAL-SAYA-UNIK',
            'category' => 'Bab Saya',
        ]);

        Question::factory()->create([
            'created_by' => $this->guruLain->id,
            'subject_id' => $this->subject->id,
            'text' => 'SOAL-ORANG-LAIN',
            'category' => 'Bab Orang Lain',
        ]);

        $this->actingAs($this->guru)
            ->get(route('questions.index'))
            ->assertOk()
            ->assertSee('SOAL-SAYA-UNIK')
            ->assertDontSee('SOAL-ORANG-LAIN');

        // Admin melihat keduanya.
        $this->actingAs(User::factory()->admin()->create())
            ->get(route('questions.index'))
            ->assertOk()
            ->assertSee('SOAL-SAYA-UNIK')
            ->assertSee('SOAL-ORANG-LAIN');

        $this->assertSame(1, Question::query()
            ->where('created_by', $this->guru->id)
            ->count());
    }

    public function test_filter_kategori_hanya_munculkan_soal_yang_cocok(): void
    {
        Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'text' => 'SOAL-KATEGORI-KHUSUS',
            'category' => 'Khusus',
        ]);
        Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'text' => 'SOAL-KATEGORI-LAIN',
            'category' => 'Lainnya',
        ]);

        $this->actingAs($this->guru)
            ->get(route('questions.index', ['category' => 'Khusus']))
            ->assertOk()
            ->assertSee('SOAL-KATEGORI-KHUSUS')
            ->assertDontSee('SOAL-KATEGORI-LAIN');
    }

    public function test_guru_bisa_mengubah_soal_miliknya_sendiri(): void
    {
        $soal = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);

        $optionsLama = $soal->options_json;

        $payload = $this->payloadPg();
        $payload['text'] = 'Teks yang sudah diubah';

        $this->actingAs($this->guru)
            ->put(route('questions.update', $soal), $payload)
            ->assertRedirect(route('questions.index'));

        $this->assertSame('Teks yang sudah diubah', $soal->refresh()->text);
        $this->assertNotSame($optionsLama, $soal->options_json);
    }

    public function test_guru_tidak_boleh_mengubah_atau_menghapus_soal_orang_lain(): void
    {
        $milikLain = Question::factory()->create([
            'created_by' => $this->guruLain->id,
            'subject_id' => $this->subject->id,
        ]);

        $this->actingAs($this->guru)
            ->put(route('questions.update', $milikLain), $this->payloadPg())
            ->assertForbidden();

        $this->actingAs($this->guru)
            ->delete(route('questions.destroy', $milikLain))
            ->assertForbidden();

        $this->assertNotSoftDeleted('questions', ['id' => $milikLain->id]);
    }

    public function test_guru_menghapus_soal_milik_sendiri(): void
    {
        $soal = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);

        $this->actingAs($this->guru)
            ->delete(route('questions.destroy', $soal))
            ->assertRedirect(route('questions.index'));

        $this->assertSoftDeleted('questions', ['id' => $soal->id]);
    }
}
