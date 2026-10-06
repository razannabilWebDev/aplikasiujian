<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Contracts\BulkUserParser;
use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

/**
 * Impor massal pengguna dari CSV — tasklist 8.3, Tahap 1.
 *
 * Fokus tes ini bukan "berapa baris tersimpan", melainkan tiga hal yang
 * kalau bocor tidak akan muncul sebagai error yang jelas:
 *
 *  1. **Baris tidak pernah tersimpan sebelum admin menekan Simpan.** Unggah
 *     saja harus nol perubahan pada tabel `users`.
 *  2. **Data baris tidak pernah datang dari klien.** Formulir hanya boleh
 *     mengirim nomor baris; isinya selalu diambil dari session pratinjau.
 *  3. **Penolakan itu menjelaskan, bukan diam-diam.** Baris duplikat, peran
 *     salah, kelas kosong untuk siswa — semuanya harus muncul sebagai pesan
 *     di baris yang salah, bukan sebagai gagal sporadis saat INSERT.
 */
class UserBulkImportTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();

        $this->admin = User::factory()->admin()->create();
    }

    /*
     * ---------------------------------------------------------------------
     * Alur 4 langkah
     * ---------------------------------------------------------------------
     */

    public function test_halaman_impor_hanya_untuk_admin(): void
    {
        $this->actingAs(User::factory()->guru()->create())
            ->get(route('users.import'))
            ->assertForbidden();

        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('users.import'))
            ->assertForbidden();

        $this->actingAs($this->admin)
            ->get(route('users.import'))
            ->assertOk()
            // Tahap 2 menambah format Excel, jadi judul kartu menyebut keduanya.
            ->assertSee('Unggah Berkas (CSV atau Excel)')
            // `accept` diambil dari parser yang terikat, bukan ditulis manual.
            ->assertSee('.xlsx', false);
    }

    public function test_pratinjau_tidak_boleh_diakses_tanpa_unggahan(): void
    {
        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertRedirect(route('users.import'));
    }

    public function test_simpan_tanpa_pratinjau_menolak_dan_tidak_menulis_apa_pun(): void
    {
        $before = User::query()->count();

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows' => [2],
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.import'));

        $this->assertSame($before, User::query()->count());
    }

    public function test_alur_lengkap_unggah_lalu_simpan(): void
    {
        $csv = $this->csv([
            'name,username,role,class_name,email',
            'Ahmad Fauzi,24001,siswa,X-A,',
            'Budi Santoso,24002,siswa,X-A,',
        ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), ['file' => $csv])
            ->assertRedirect(route('users.import.preview'));

        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            ->assertSee('Ahmad Fauzi')
            ->assertSee('Budi Santoso')
            ->assertSee('Siap');

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows' => [2, 3],
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('users', 3); // admin + 2 siswa

        $siswa = User::query()->where('username', '24001')->firstOrFail();

        $this->assertSame('Ahmad Fauzi', $siswa->name);
        // `role` di-cast jadi enum di model, jadi dibandingkan dengan enum,
        // bukan string — membandingkan dengan string akan selalu gagal meski
        // datanya benar.
        $this->assertSame(UserRole::Siswa, $siswa->role);
        $this->assertSame('X-A', $siswa->class_name);
        $this->assertTrue($siswa->is_active);
        // Penting: sandi awal harus bisa dipakai login. Kalau ter-hash dua
        // kali, akun terlihat "berhasil diimpor" tapi tidak pernah bisa masuk.
        $this->assertTrue(Hash::check('rahasia123', $siswa->password));

        // Seluruh akun hasil impor masih memakai SATU sandi yang sama, jadi
        // semuanya ditandai wajib ganti sandi (tasklist 8.6).
        $this->assertTrue($siswa->mustChangePassword());
    }

    public function test_akun_hasil_impor_terkunci_sampai_mengganti_kata_sandi(): void
    {
        $csv = $this->csv([
            'name,username,role,class_name,email',
            'Ahmad Fauzi,24001,siswa,X-A,',
        ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), ['file' => $csv])
            ->assertRedirect(route('users.import.preview'));

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows' => [2],
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.index'));

        // Keluar dulu: `guest` akan memantulkan siapa pun yang masih login
        // menjauhi halaman masuk, jadi login siswa tidak akan pernah
        // dijalankan kalau sesi admin masih hidup.
        $this->post(route('logout'))->assertRedirect(route('login'));

        $this->post(route('login.store'), [
            'username' => '24001',
            'password' => 'rahasia123',
        ])->assertRedirect(route('account.password.edit'));
    }

    /*
     * ---------------------------------------------------------------------
     * 1. Unggah tidak boleh menulis apa pun
     * ---------------------------------------------------------------------
     */

    public function test_unggah_tidak_menyimpan_baris_saat_ini(): void
    {
        $before = User::query()->count();

        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ])
            ->assertRedirect(route('users.import.preview'));

        $this->assertSame($before, User::query()->count(), 'Unggah tidak boleh menyimpan pengguna.');
    }

    /*
     * ---------------------------------------------------------------------
     * 2. Data baris hanya dari server
     * ---------------------------------------------------------------------
     */

    public function test_isi_baris_yang_dikirim_klien_diabaikan(): void
    {
        // Admin benar-benar malicious: mencoba menyuntikkan baris dengan
        // data sendiri di luar pratinjau. Karena formulir hanya menerima
        // nomor baris, data tambahan ini tidak punya jalur untuk tersimpan.
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows' => [2],
                'password' => 'rahasia123',
                // Upaya injeksi — tidak boleh jadi sumber data apa pun.
                'name' => 'Admin Tersusup',
                'username' => '99999',
                'role' => 'admin',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseMissing('users', ['username' => '99999']);
        $this->assertDatabaseMissing('users', ['username' => 'admin']);
        $this->assertDatabaseHas('users', ['username' => '24001', 'name' => 'Ahmad Fauzi']);
    }

    public function test_nomor_baris_di_luar_pratinjau_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ]);

        $before = User::query()->count();

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows' => [2, 9999],
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('rows');

        // Penolakan disengaja total, bukan "impor yang bisa": impor sebagian
        // tanpa jejak adalah kegagalan yang paling sulit dijelaskan.
        $this->assertSame($before, User::query()->count());
    }

    /*
     * ---------------------------------------------------------------------
     * 3. Validasi per baris
     * ---------------------------------------------------------------------
     */

    public function test_nis_yang_sudah_terpakai_ditandai_di_pratinjau(): void
    {
        User::factory()->create(['username' => '24001']);

        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            ->assertSee('NIS/NIP ini sudah dipakai pengguna lain.')
            // Baris bermasalah tidak boleh punya checkbox: kalau punya, admin
            // bisa mencentangnya dan mengira baris itu akan disimpan.
            ->assertDontSee('value="2"', false);
    }

    public function test_nis_kembar_dalam_satu_berkas_menandai_baris_kedua(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                    'Budi Santoso,24001,siswa,X-A,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            ->assertSee('NIS/NIP ini sudah dipakai pengguna lain.');

        // Baris kedua tidak bisa dipilih, jadi menyimpan baris 3 saja tidak
        // akan menabrak kolom unik.
        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [3], 'password' => 'rahasia123'])
            ->assertSessionHasErrors('rows');

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => 'rahasia123'])
            ->assertRedirect(route('users.index'));
    }

    public function test_siswa_tanpa_kelas_ditandai(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            ->assertSee('Kelas wajib diisi untuk pengguna dengan peran Siswa.');
    }

    public function test_peran_tidak_dikenali_ditandai_bukan_dianggap_kosong(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,moderator,X-A,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            // "Peran tidak dikenali", bukan "Peran wajib dipilih": peran ISU
            // diisi, hanya isinya salah.
            ->assertSee('Peran tidak dikenali.')
            ->assertDontSee('Peran wajib dipilih.');
    }

    public function test_tidak_ada_baris_valid_ditolak_saat_menyimpan(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    ',,siswa,X-A,',
                ]),
            ]);

        $before = User::query()->count();

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => 'rahasia123'])
            ->assertSessionHasErrors('rows');

        $this->assertSame($before, User::query()->count());
    }

    /*
     * ---------------------------------------------------------------------
     * Normalisasi
     * ---------------------------------------------------------------------
     */

    public function test_peran_menerima_label_dan_huruf_besar_kecil_bebas(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,Siswa,x-a,',
                    'Rina Kurnia,19800101,GURU,,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows' => [2, 3],
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.index'));

        // "Siswa" → siswa, "x-a" → X-A (label kanonik fitur kelas).
        $this->assertDatabaseHas('users', ['username' => '24001', 'role' => 'siswa', 'class_name' => 'X-A']);
        $this->assertDatabaseHas('users', ['username' => '19800101', 'role' => 'guru']);
    }

    public function test_kolom_nis_dari_excel_tidak_membawa_koma_desimal(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001.0,siswa,X-A,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => 'rahasia123'])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['username' => '24001']);
    }

    public function test_urutan_kolom_boleh_bebas(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'username,role,name,class_name',
                    '24001,siswa,Ahmad Fauzi,X-B',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => 'rahasia123'])
            ->assertRedirect(route('users.index'));

        // Kolom `email` tidak ada sama sekali di berkas — itu boleh, dan
        // kolom yang ada harus tetap dipetakan ke kolom yang benar.
        $this->assertDatabaseHas('users', [
            'username' => '24001',
            'name' => 'Ahmad Fauzi',
            'class_name' => 'X-B',
            'email' => null,
        ]);
    }

    public function test_kolom_tidak_dikenal_diperingatkan_bukan_menggagalkan(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'no,name,username,role,class_name,keterangan',
                    '1,Ahmad Fauzi,24001,siswa,X-A,anak baru',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            ->assertSee('Kolom tidak dikenal diabaikan')
            ->assertSee('keterangan');
    }

    /*
     * ---------------------------------------------------------------------
     * Header & format berkas
     * ---------------------------------------------------------------------
     */

    public function test_header_tanpa_kolom_wajib_ditolak_dengan_pesan_yang_jelas(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'nis,nama,peran',
                    '24001,Ahmad Fauzi,siswa',
                ]),
            ])
            // Header `nis,nama,peran` tidak cocok dengan satu pun nama kolom
            // yang diharapkan. Karena itu pesan menyebut daftar yang
            // dibutuhkan, bukan "yang hilang: <daftar yang sama>".
            ->assertSessionHasErrors([
                'file' => 'Baris header tidak memuat kolom yang dibutuhkan. '
                    .'Baris pertama berkasnya harus berisi: name, username, role. '
                    .'Huruf besar-kecil tidak berpengaruh; kalau nama kolom di '
                    .'berkasnya memang berbeda, ubah saja di Excel.',
            ]);

        // Pesan itu harus benar-benar tampil di halaman, bukan cuma ada di
        // session — admin tidak akan pernah membuka isi session. `from()`
        // meniru admin yang sedang berada di halaman unggah, supaya `back()`
        // di controller kembali ke sana (tanpa itu, `back()` jatuh ke "/"
        // dan pesan tidak pernah dirender).
        $this->actingAs($this->admin)
            ->from(route('users.import'))
            ->followingRedirects()
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'nis,nama,peran',
                    '24001,Ahmad Fauzi,siswa',
                ]),
            ])
            ->assertOk()
            ->assertSee('Baris header tidak memuat kolom yang dibutuhkan');
    }

    public function test_berkas_tanpa_baris_data_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv(['name,username,role,class_name,email']),
            ])
            ->assertSessionHasErrors('file');
    }

    public function test_header_kurang_satu_kolom_wajib_menyebut_kolom_yang_kurang(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,class_name',
                    'Ahmad Fauzi,24001,X-A',
                ]),
            ])
            ->assertSessionHasErrors([
                'file' => 'Kolom wajib belum ada di baris header: role. '
                    .'Wajib ada: name, username, role. '
                    .'Huruf besar-kecil tidak berpengaruh; kalau nama kolom di '
                    .'berkasnya memang berbeda, ubah saja di Excel.',
            ]);
    }

    public function test_berkosong_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), ['file' => $this->csv([])])
            ->assertSessionHasErrors('file');
    }

    public function test_berkas_bukan_csv_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => UploadedFile::fake()->create('pengguna.pdf', 10, 'application/pdf'),
            ])
            ->assertSessionHasErrors('file');
    }

    public function test_bom_dan_pemisah_titik_koma_terbaca(): void
    {
        // Berkas dari Excel di Windows: ada BOM, pemisah titik koma (karena
        // koma dipakai sebagai desimal di locale itu). Dua hal yang kalau
        // tidak ditangani membuat header pertama terbaca sebagai kolom asing
        // dan seluruh baris gagal tanpa pesan.
        $contents = "\xEF\xBB\xBF"
            .'name;username;role;class_name;email'."\n"
            .'Ahmad Fauzi;24001;siswa;X-A;'."\n";

        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->uploadedFileWithContents('pengguna.csv', $contents),
            ])
            ->assertRedirect(route('users.import.preview'));

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => 'rahasia123'])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['username' => '24001', 'name' => 'Ahmad Fauzi']);
    }

    public function test_baris_kosong_di_berkas_dilewati(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                    '',
                    'Budi Santoso,24002,siswa,X-A,',
                    '',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            ->assertSee('baris kosong dilewati')
            // Baris kosong harus TIDAK menjadi baris data ber-errors.
            ->assertDontSee('NIS/NIP wajib diisi.');
    }

    /*
     * ---------------------------------------------------------------------
     * Kata sandi
     * ---------------------------------------------------------------------
     */

    public function test_kata_sandi_pendek_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => '123'])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['username' => '24001']);
    }

    public function test_tanpa_kata_sandi_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2]])
            ->assertSessionHasErrors('password');

        $this->assertDatabaseMissing('users', ['username' => '24001']);
    }

    public function test_tanpa_baris_terpilih_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['password' => 'rahasia123'])
            ->assertSessionHasErrors('rows');
    }

    /*
     * ---------------------------------------------------------------------
     * Sesi pratinjau
     * ---------------------------------------------------------------------
     */

    public function test_pratinjau_admin_lain_tidak_bisa_dibaca(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ]);

        $otherAdmin = User::factory()->admin()->create();

        $this->actingAs($otherAdmin)
            ->get(route('users.import.preview'))
            ->assertRedirect(route('users.import'));
    }

    public function test_menekan_simpan_dua_tidak_menggandakan_data(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => 'rahasia123'])
            ->assertRedirect(route('users.index'));

        // Session pratinjau harus dibuang; tanpa itu, klik ganda akan
        // mengimpor NIS yang sama dan gagal dengan pesan yang membingungkan.
        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => 'rahasia123'])
            ->assertRedirect(route('users.import'));

        $this->assertSame(1, User::query()->where('username', '24001')->count());
    }

    /*
     * ---------------------------------------------------------------------
     * Template
     * ---------------------------------------------------------------------
     */

    public function test_template_csv_bisa_diunduh_dan_membawa_bom(): void
    {
        $response = $this->actingAs($this->admin)->get(route('users.import.template'));

        $response->assertOk();
        $response->assertHeader('content-type', 'text/csv; charset=UTF-8');

        // Rute ini mengembalikan respons biasa (bukan streamed) — memang
        // begitu, template-nya lima baris.
        $body = (string) $response->getContent();

        // BOM wajib ada: tanpa itu Excel di Windows membaca CSV sebagai
        // Windows-1252 dan nama beraksara rusak begitu disimpan.
        $this->assertStringStartsWith("\xEF\xBB\xBF", (string) $body);
        $this->assertStringContainsString('name,username,role,class_name,email', (string) $body);
    }

    public function test_template_hanya_untuk_admin(): void
    {
        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('users.import.template'))
            ->assertForbidden();
    }

    /*
     * ---------------------------------------------------------------------
     * Kapasitas: 5.000 baris, rentang terkompresi, pratinjau terpaginasi
     * ---------------------------------------------------------------------
     */

    public function test_impor_5000_baris_end_to_end_dengan_rentang_terkompresi(): void
    {
        $lines = ['name,username,role,class_name,email'];

        for ($i = 1; $i <= BulkUserParser::MAX_ROWS; $i++) {
            $lines[] = 'Siswa '.$i.','.(900000 + $i).',siswa,X-A,';
        }

        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), ['file' => $this->csv($lines)])
            ->assertRedirect(route('users.import.preview'));

        // Pratinjau terpaginasi: halaman pertama hanya 100 baris (baris data
        // 2..101 = Siswa 1..100), sisanya di halaman berikutnya.
        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            ->assertSee('Siswa 2')
            ->assertDontSee('Siswa 150')
            ->assertSee('page=2', false);

        // SELURUH pilihan dikirim dalam SATU field POST, bentuk rentang
        // "2-5001". Ini yang membuat 5.000 baris tidak menabrak max_input_vars.
        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows_compact' => '2-'.(BulkUserParser::MAX_ROWS + 1),
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('users', BulkUserParser::MAX_ROWS + 1);

        $first = User::query()->where('username', (string) (900000 + 1))->firstOrFail();
        $last = User::query()->where('username', (string) (900000 + BulkUserParser::MAX_ROWS))->firstOrFail();

        // Seluruh batch berbagi hash yang SAMA: bukti hash dijalankan sekali
        // per impor, bukan per baris. Di BCRYPT_ROUNDS=12, hash per baris
        // berarti ±50 menit untuk 5.000 baris.
        $this->assertSame(
            $first->password,
            $last->password,
            'Seluruh batch harus berbagi SATU hash (hash dilakukan sekali per impor).',
        );
        $this->assertTrue(Hash::check('rahasia123', $first->password));
        $this->assertTrue($first->mustChangePassword());
    }

    public function test_melebihi_batas_baris_ditolak_saat_parse(): void
    {
        $lines = ['name,username,role,class_name,email'];

        for ($i = 1; $i <= BulkUserParser::MAX_ROWS + 1; $i++) {
            $lines[] = 'Siswa '.$i.','.(900000 + $i).',siswa,X-A,';
        }

        $this->actingAs($this->admin)
            ->from(route('users.import'))
            ->followingRedirects()
            ->post(route('users.import.parse'), ['file' => $this->csv($lines)])
            ->assertOk()
            ->assertSee('melebihi batas')
            ->assertSee((string) BulkUserParser::MAX_ROWS);

        $this->assertSame(1, User::query()->count(), 'Tidak boleh ada baris yang tersimpan.');
    }

    public function test_rentang_terkompresi_hanya_baris_yang_dipilih(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                    'Budi Santoso,24002,siswa,X-A,',
                    'Cici Rahma,24003,siswa,X-A,',
                ]),
            ]);

        // "2,4" → baris 2 dan 4; baris 3 dilewati walau valid.
        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows_compact' => '2,4',
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['username' => '24001']);
        $this->assertDatabaseMissing('users', ['username' => '24002']);
        $this->assertDatabaseHas('users', ['username' => '24003']);
    }

    public function test_rentang_terkompresi_bentuk_rentang_diterima(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                    'Budi Santoso,24002,siswa,X-A,',
                    'Cici Rahma,24003,siswa,X-A,',
                ]),
            ]);

        // Bentuk rentang "2-4" = baris 2,3,4.
        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows_compact' => '2-4',
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['username' => '24001']);
        $this->assertDatabaseHas('users', ['username' => '24002']);
        $this->assertDatabaseHas('users', ['username' => '24003']);
    }

    public function test_rentang_terkompresi_digabung_dengan_checkbox_halaman(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                    'Budi Santoso,24002,siswa,X-A,',
                ]),
            ]);

        // Tanpa JavaScript: checkbox halaman aktif mengirim 3, dan JS mengirim
        // seluruh pilihan lintas halaman di rows_compact (2). Keduanya
        // digabung server tanpa baris ganda.
        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows' => [3],
                'rows_compact' => '2',
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['username' => '24001']);
        $this->assertDatabaseHas('users', ['username' => '24002']);
    }

    public function test_rentang_terkompresi_format_rusak_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ]);

        $before = User::query()->count();

        // Format yang bukan rentang dikenal — semuanya harus ditolak, bukan
        // dianggap sebagian.
        foreach (['2-a', '1-5', '4-2', '2,,3', 'abc', '2,'] as $compact) {
            $this->actingAs($this->admin)
                ->post(route('users.import.store'), [
                    'rows_compact' => $compact,
                    'password' => 'rahasia123',
                ])
                ->assertSessionHasErrors('rows_compact');
        }

        $this->assertSame($before, User::query()->count());
    }

    public function test_rentang_terkompresi_melebihi_batas_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                ]),
            ]);

        $before = User::query()->count();

        // 5001 baris — satu di atas batas.
        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows_compact' => '2-'.(BulkUserParser::MAX_ROWS + 2),
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('rows_compact');

        $this->assertSame($before, User::query()->count());
    }

    public function test_pratinjau_terpaginasi_menampilkan_halaman_sesuai_parameternya(): void
    {
        $lines = ['name,username,role,class_name,email'];

        for ($i = 1; $i <= 250; $i++) {
            $lines[] = 'Siswa '.$i.','.(900000 + $i).',siswa,X-A,';
        }

        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), ['file' => $this->csv($lines)]);

        // Halaman 1: baris data 2..101 (NIS 900001..900100).
        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            ->assertSee('900001')
            ->assertDontSee('900101');

        // Halaman 2: baris data 102..201 (NIS 900101..900200).
        $this->actingAs($this->admin)
            ->get(route('users.import.preview', ['page' => 2]))
            ->assertOk()
            ->assertSee('900101')
            ->assertDontSee('900001');

        // Halaman 3: baris data 202..251 (NIS 900201..900250).
        $this->actingAs($this->admin)
            ->get(route('users.import.preview', ['page' => 3]))
            ->assertOk()
            ->assertSee('900201')
            ->assertDontSee('900101');
    }

    public function test_pratinjau_filter_status_dan_pencarian(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->csv([
                    'name,username,role,class_name,email',
                    'Ahmad Fauzi,24001,siswa,X-A,',
                    'Budi Santoso,24002,siswa,X-A,',
                    // Baris ini gagal validasi: siswa tanpa kelas.
                    'Cici Rahma,24003,siswa,,',
                ]),
            ]);

        // Hanya baris bermasalah.
        $this->actingAs($this->admin)
            ->get(route('users.import.preview', ['status' => 'error']))
            ->assertOk()
            ->assertSee('Kelas wajib diisi untuk pengguna dengan peran Siswa.')
            ->assertDontSee('Ahmad Fauzi');

        // Hanya baris siap diimpor.
        $this->actingAs($this->admin)
            ->get(route('users.import.preview', ['status' => 'valid']))
            ->assertOk()
            ->assertSee('Ahmad Fauzi')
            ->assertSee('Budi Santoso')
            ->assertDontSee('Cici Rahma');

        // Pencarian NIS.
        $this->actingAs($this->admin)
            ->get(route('users.import.preview', ['search' => '24002']))
            ->assertOk()
            ->assertSee('Budi Santoso')
            ->assertDontSee('Ahmad Fauzi');
    }

    /*
     * ---------------------------------------------------------------------
     * Helper
     * ---------------------------------------------------------------------
     */

    /**
     * @param  array<int, string>  $lines
     */
    private function csv(array $lines): UploadedFile
    {
        return $this->uploadedFileWithContents('pengguna.csv', implode("\n", $lines)."\n");
    }

    private function uploadedFileWithContents(string $name, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'import-user-');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, 'text/csv', null, true);
    }
}
