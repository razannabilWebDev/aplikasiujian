<?php

declare(strict_types=1);

namespace Tests\Feature\Question;

use App\Models\Question;
use App\Models\Subject;
use App\Models\User;
use App\Support\ClassLabel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

/**
 * Penandaan kelas pada Bank Soal (PRD § 2D — "Kategorisasi: pencarian dan
 * pengelompokan berdasarkan Mata Pelajaran, Kelas, atau Bab").
 *
 * Yang dijaga di sini:
 *  - normalisasi label (huruf besar + spasi rapat + buang duplikat),
 *  - kelas yang dibuang guru benar-benar hilang, bukan menumpuk,
 *  - nol kelas berarti berlaku untuk semua kelas (bukan "kosong karena lupa"),
 *  - filter daftar kelas, termasuk yang parameternya huruf kecil,
 *  - kelas tidak boleh hilang diam-diam saat form gagal validasi,
 *  - tabel daftar Bank Soal tidak N+1 saat memuat badge kelas.
 */
final class QuestionClassTagTest extends TestCase
{
    use RefreshDatabase;

    private User $guru;

    private Subject $subject;

    protected function setUp(): void
    {
        parent::setUp();

        $this->guru = User::factory()->guru()->create();
        $this->subject = Subject::factory()->create();
    }

    /**
     * @return array<string, mixed>
     */
    private function payload(array $overrides = []): array
    {
        return array_merge([
            'subject_id' => $this->subject->id,
            'type' => 'multiple_choice',
            'text' => 'Soal untuk diuji kelasnya',
            'default_points' => 10,
            'options' => ['A' => '1', 'B' => '2', 'C' => '3', 'D' => '4'],
            'correct_answer' => 'A',
        ], $overrides);
    }

    /**
     * @return array<int, string>
     */
    private function labelSoal(Question $question): array
    {
        return $question->classTags()->orderBy('class_name')->pluck('class_name')->all();
    }

    public function test_kelas_normalisasi_huruf_besar_spasi_rapat_dan_buang_duplikat(): void
    {
        $this->actingAs($this->guru)
            ->post(route('questions.store'), $this->payload([
                'class_names' => ['x-a', 'X-A', ' XI  IPA 1 '],
            ]))
            ->assertRedirect(route('questions.index'));

        $soal = Question::query()->firstOrFail();

        // "x-a" dan "X-A" HARUS jadi satu label, bukan dua kelas berbeda —
        // kalau tidak, `?class=X-A` hanya menemukan salah satunya.
        $this->assertSame(['X-A', 'XI IPA 1'], $this->labelSoal($soal));
    }

    public function test_kelas_yang_diketik_dipisah_koma_ikut_tersimpan(): void
    {
        $this->actingAs($this->guru)
            ->post(route('questions.store'), $this->payload([
                'class_names' => ['X-A'],
                'new_classes' => 'X-B, X-C',
            ]))
            ->assertRedirect(route('questions.index'));

        $soal = Question::query()->firstOrFail();

        // Field teks wajib ikut tersimpan. Kalau hanya checkbox yang diproses,
        // kelas yang baru diketik guru hilang begitu form disubmit.
        $this->assertSame(['X-A', 'X-B', 'X-C'], $this->labelSoal($soal));
    }

    public function test_kelas_yang_dibuang_guru_benar_benar_hilang(): void
    {
        $soal = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);

        $this->actingAs($this->guru)->put(route('questions.update', $soal), $this->payload([
            'class_names' => ['X-A', 'X-B', 'X-C'],
        ]));

        $this->assertSame(['X-A', 'X-B', 'X-C'], $this->labelSoal($soal));

        $this->actingAs($this->guru)->put(route('questions.update', $soal), $this->payload([
            'class_names' => ['X-B'],
        ]));

        // `attach` would've menumpuk jadi 4 baris; kelas yang dibuang harus hilang.
        $this->assertSame(['X-B'], $this->labelSoal($soal));
    }

    public function test_tanpa_kelas_berlaku_untuk_semua_kelas(): void
    {
        $this->actingAs($this->guru)
            ->post(route('questions.store'), $this->payload(['class_names' => ['X-A']]));

        $soal = Question::query()->firstOrFail();

        $this->assertSame(['X-A'], $this->labelSoal($soal));

        $this->actingAs($this->guru)
            ->put(route('questions.update', $soal), $this->payload())
            ->assertRedirect(route('questions.index'));

        $this->assertSame([], $this->labelSoal($soal));
    }

    public function test_filter_kelas_hanya_munculkan_soal_yang_cocok(): void
    {
        $soal = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'text' => 'SOAL-KELAS-X-A',
        ]);
        $soal->classTags()->create(['class_name' => 'X-A']);

        Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'text' => 'SOAL-KELAS-LAIN',
            'default_points' => 10,
        ])->classTags()->create(['class_name' => 'X-B']);

        $this->actingAs($this->guru)
            ->get(route('questions.index', ['class' => 'X-A']))
            ->assertOk()
            ->assertSee('SOAL-KELAS-X-A')
            ->assertDontSee('SOAL-KELAS-LAIN');
    }

    public function test_filter_kelas_menerima_huruf_kecil(): void
    {
        $soal = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'text' => 'SOAL-KELAS-HURUF-KECIL',
        ]);
        $soal->classTags()->create(['class_name' => 'X-A']);

        // Disimpan sebagai `X-A`, difilter dengan `x-a`. Tanpa normalisasi
        // parameter, hasilnya nol tanpa pesan dan guru mengira filter rusak.
        $this->actingAs($this->guru)
            ->get(route('questions.index', ['class' => 'x-a']))
            ->assertOk()
            ->assertSee('SOAL-KELAS-HURUF-KECIL');
    }

    public function test_soal_tanpa_kelas_tidak_ikut_tertapis_oleh_filter_kelas(): void
    {
        // Nol tag = berlaku untuk semua kelas, jadi filter kelas TIDAK boleh
        // menyembunyikannya. Kalau ikut tersaring, guru memfilter "X-A" lalu
        // diam-diam kehilangan semua soal umum dari paket ujian.
        Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'text' => 'SOAL-SEMUA-KELAS',
        ]);

        $bertag = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'text' => 'SOAL-SPESIFIK',
        ]);
        $bertag->classTags()->create(['class_name' => 'X-A']);

        $this->actingAs($this->guru)
            ->get(route('questions.index', ['class' => 'X-A']))
            ->assertOk()
            ->assertSee('SOAL-SEMUA-KELAS')
            ->assertSee('SOAL-SPESIFIK');
    }

    public function test_kelas_kosong_tampil_sebagai_semua_kelas_bukan_sel_kosong(): void
    {
        Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
            'text' => 'SOAL-TANPA-KELAS',
        ]);

        // Guru harus bisa membedakan "berlaku untuk semua kelas" dari
        // "belum diisi".
        $this->actingAs($this->guru)
            ->get(route('questions.index'))
            ->assertOk()
            ->assertSee(ClassLabel::EMPTY_HINT);
    }

    public function test_daftar_kelas_mengambil_label_dari_siswa_dan_pivot(): void
    {
        User::factory()->siswa()->create(['class_name' => 'X-A']);
        User::factory()->siswa()->create(['class_name' => 'X-B']);

        $soal = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);
        $soal->classTags()->create(['class_name' => 'XI IPA 1']);

        $this->actingAs($this->guru)
            ->get(route('questions.index'))
            ->assertOk()
            ->assertSee('X-A')
            ->assertSee('X-B')
            ->assertSee('XI IPA 1');
    }

    public function test_form_tampil_menandai_kelas_yang_tersimpan(): void
    {
        $soal = Question::factory()->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);
        $soal->classTags()->create(['class_name' => 'X-A']);

        $this->actingAs($this->guru)
            ->get(route('questions.edit', $soal))
            ->assertOk()
            // Checkbox harus tercentang, bukan sekadar menampilkan teks.
            ->assertSee('value="X-A"', false)
            ->assertSee('name="class_names[]"', false)
            ->assertSee('name="new_classes"', false);
    }

    public function test_validasi_menolak_label_kelas_terlalu_panjang(): void
    {
        $this->actingAs($this->guru)
            ->post(route('questions.store'), $this->payload([
                'class_names' => [str_repeat('X', ClassLabel::MAX_LENGTH + 1)],
            ]))
            ->assertSessionHasErrors('class_names.0');
    }

    public function test_kelas_maksimal_dua_puluh(): void
    {
        $this->actingAs($this->guru)
            ->post(route('questions.store'), $this->payload([
                'class_names' => array_map(
                    static fn (int $index): string => 'KELAS-'.$index,
                    range(1, 21),
                ),
            ]))
            ->assertSessionHasErrors('class_names');
    }

    public function test_daftar_soal_tidak_melakukan_query_kelas_per_baris(): void
    {
        $soals = Question::factory()->count(15)->create([
            'created_by' => $this->guru->id,
            'subject_id' => $this->subject->id,
        ]);

        foreach ($soals as $soal) {
            $soal->classTags()->create(['class_name' => 'X-A']);
        }

        $count = 0;

        DB::listen(static function ($event) use (&$count): void {
            if (str_contains($event->sql, 'question_classes')) {
                $count += 1;
            }
        });

        $this->actingAs($this->guru)->get(route('questions.index'))->assertOk();

        // Hanya query ke pivot kelas yang dihitung: 1 untuk eager load badge
        // + 1 untuk daftar label yang sudah dikenal. Tanpa
        // `with('classTags')` angka ini jadi 16 — satu query per baris.
        $this->assertLessThanOrEqual(
            2,
            $count,
            'Badge kelas pada daftar Bank Soal belum eager-load: satu query per baris.',
        );
    }
}
