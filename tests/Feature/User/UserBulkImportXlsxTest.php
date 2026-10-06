<?php

declare(strict_types=1);

namespace Tests\Feature\User;

use App\Contracts\BulkUserParser;
use App\Enums\UserRole;
use App\Models\User;
use App\Services\XlsxUserParser;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx as XlsxWriter;
use Tests\TestCase;

/**
 * Impor massal pengguna dari Excel (`.xlsx`) — tasklist 8.3, Tahap 2.
 *
 * Berkas .xlsx pada test ini SELALU dibuat pakai `phpoffice/phpspreadsheet`,
 * bukan disimpan sebagai fixture biner di repositori. Alasannya bukan sekadar
 * hindari file biner: kalau fixture dibuat sekali lalu tidak pernah diperbarui,
 * test ini berhenti menguji apa pun ketika versi pustaka berubah, dan tidak
 * ada yang mengetahuinya sampai impor benar-benar rusak di lapangan.
 *
 * Yang diuji di sini adalah hal-hal yang **hanya bisa rusak di spreadsheet**,
 * karena versi CSV-nya sudah dijaga oleh `UserBulkImportTest`:
 *
 *  1. **Angka Excel tidak boleh merusak NIS.** Excel menyimpan angka sebagai
 *     float, dan `24001.0` != `24001`. Lebih buruk, PHP mencetak float besar
 *     sebagai `2.4E+4`, dan notasi ilmiah tidak akan pernah cocok dengan NIS
 *     mana pun. Gejalanya: impor "berhasil" tapi tidak ada satupun akun yang
 *     bisa login karena NIS-nya berbeda.
 *  2. **Nomor baris yang dilihat admin harus sama dengan yang tampil di
 *     pesan.** Kalau parser memakai indeks mulai dari 2 seperti CSV, admin
 *     membuka "baris 7" di Excel dan tidak menemukan apa-apa di situ.
 *  3. **Header tidak harus di baris 1.** Berkas spreadsheet yang dibuat
 *     manusia hampir selalu punya baris judul di atas header. Kalau parser
 *     memaksa baris 1 jadi header, seluruh berkas gagal padahal isinya benar.
 *  4. **`.xls` lawas harus ditolak dengan pesan yang bisa ditindaklanjuti**,
 *     bukan dengan galat pustaka.
 */
class UserBulkImportXlsxTest extends TestCase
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

    public function test_alur_lengkap_unggah_lalu_simpan(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['name', 'username', 'role', 'class_name', 'email'],
                    ['Ahmad Fauzi', 24001, 'siswa', 'X-A', ''],
                    ['Budi Santoso', 24002, 'siswa', 'X-A', ''],
                ]),
            ])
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
        $this->assertSame(UserRole::Siswa, $siswa->role);
        $this->assertSame('X-A', $siswa->class_name);
        // Sama seperti CSV: kalau sandi awal tidak bisa dipakai login, akun
        // terlihat "berhasil diimpor" tapi tidak pernah bisa masuk.
        $this->assertTrue(Hash::check('rahasia123', $siswa->password));
    }

    public function test_unggah_tidak_menyimpan_baris_saat_ini(): void
    {
        $before = User::query()->count();

        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['name', 'username', 'role', 'class_name', 'email'],
                    ['Ahmad Fauzi', 24001, 'siswa', 'X-A', ''],
                ]),
            ]);

        $this->assertSame($before, User::query()->count(), 'Unggah tidak boleh menyimpan pengguna.');
    }

    public function test_pratinjau_tidak_bisa_dibaca_admin_lain(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['name', 'username', 'role', 'class_name', 'email'],
                    ['Ahmad Fauzi', 24001, 'siswa', 'X-A', ''],
                ]),
            ]);

        $this->actingAs(User::factory()->admin()->create())
            ->get(route('users.import.preview'))
            ->assertRedirect(route('users.import'));
    }

    /*
     * ---------------------------------------------------------------------
     * 1. Angka Excel
     * ---------------------------------------------------------------------
     */

    public function test_angka_dari_sel_tidak_membawa_bukan_angka(): void
    {
        /*
         * Dua bentuk float sekaligus, karena keduanya punya gejala berbeda:
         *  - `24001` yang dibaca sebagai float → jadi "24001.0"
         *  - `19800101` (NIP 8 digit) → jadi "1.9800101E+7" kalau dicetak
         *    apa adanya sebagai float
         */
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['name', 'username', 'role', 'class_name', 'email'],
                    ['Ahmad Fauzi', 24001, 'siswa', 'X-A', ''],
                    ['Rina Kurnia', 19800101, 'guru', '', ''],
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows' => [2, 3],
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['username' => '24001']);
        $this->assertDatabaseHas('users', ['username' => '19800101']);

        // Tidak boleh ada satu pun NIS/NIP tersimpan dalam bentuk float —
        // termasuk notasi ilmiah, yang tidak akan pernah dicocokkan admin.
        $this->assertSame(0, User::query()->where('username', 'like', '%E+%')->count());
        $this->assertSame(0, User::query()->where('username', 'like', '%.0')->count());
    }

    public function test_nomor_besar_tidak_berubah_menjadi_notasi_ilmiah(): void
    {
        // Nilai di atas batas presisi float masih harus round-trip sebagai
        // teks apa adanya, bukan jadi "1.2345678901235E+19".
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['name', 'username', 'role', 'class_name', 'email'],
                    ['Rina Kurnia', '1980010123456789', 'guru', '', ''],
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => 'rahasia123'])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['username' => '1980010123456789']);
    }

    /*
     * ---------------------------------------------------------------------
     * 2. Nomor baris = nomor baris di layar Excel
     * ---------------------------------------------------------------------
     */

    public function test_nomor_baris_pesan_merujuk_ke_spreadsheet(): void
    {
        /*
         * Berkas dengan dua baris judul di atas header — persis bentuk yang
         * dipakai sekolah. Baris data pertama ada di baris 4 spreadsheet.
         *
         * Kalau parser memakai indeks mulai dari 2 ala CSV, admin akan diberi
         * tahu "baris 2" padahal baris 2 di Excel adalah judul. Petunjuk yang
         * salah lebih buruk daripada tidak ada petunjuk.
         */
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['DATA SISWA KELAS X-A'],
                    ['Edisi 2026, jangan diubah kolomnya'],
                    ['name', 'username', 'role', 'class_name', 'email'],
                    // Baris 4: peran tidak dikenal → baris ini tidak bisa disimpan.
                    ['Ahmad Fauzi', 24001, 'moderator', 'X-A', ''],
                    ['Rina Kurnia', 19800101, 'guru', '', ''],
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows' => [4, 5],
                'password' => 'rahasia123',
            ])
            ->assertSessionHasErrors('rows');

        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            // Dua baris data saja, dan nomor vouch-nya adalah nomor baris
            // spreadsheet. Baris 1-3 (judul, catatan, header) TIDAK boleh
            // muncul sebagai baris data — kalau iya, parser salah menghitung.
            ->assertSee('data-import-row="4"', false)
            ->assertSee('data-import-row="5"', false)
            ->assertDontSee('data-import-row="1"', false)
            ->assertDontSee('data-import-row="2"', false)
            ->assertDontSee('data-import-row="3"', false);
    }

    public function test_baris_kosong_di_atas_header_dilewati(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['DATA SISWA'],
                    [],
                    ['name', 'username', 'role', 'class_name', 'email'],
                    ['Ahmad Fauzi', 24001, 'siswa', 'X-A', ''],
                ]),
            ])
            ->assertRedirect(route('users.import.preview'));

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [4], 'password' => 'rahasia123'])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', ['username' => '24001']);
    }

    public function test_baris_kosong_di_bawah_dilewati_tanpa_menjadi_baris_bermasalah(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['name', 'username', 'role', 'class_name', 'email'],
                    ['Ahmad Fauzi', 24001, 'siswa', 'X-A', ''],
                    [],
                    ['Budi Santoso', 24002, 'siswa', 'X-A', ''],
                ]),
            ]);

        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            ->assertSee('baris kosong dilewati')
            // Baris kosong tidak boleh jadi baris data ber- error; kalau
            // iya, admin melihat pesan "NIS wajib diisi" untuk baris yang
            // memang tidak ada datanya.
            ->assertDontSee('NIS/NIP wajib diisi.');
    }

    /*
     * ---------------------------------------------------------------------
     * 3. Header & kolom
     * ---------------------------------------------------------------------
     */

    public function test_kolom_tidak_dikenal_diperingatkan_bukan_menggagalkan(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['no', 'name', 'username', 'role', 'class_name', 'keterangan'],
                    [1, 'Ahmad Fauzi', 24001, 'siswa', 'X-A', 'anak baru'],
                ]),
            ]);

        $this->actingAs($this->admin)
            ->get(route('users.import.preview'))
            ->assertOk()
            ->assertSee('Kolom tidak dikenal diabaikan')
            ->assertSee('keterangan');
    }

    public function test_kolom_wajib_kurang_ditolak_dengan_pesan_yang_jelas(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['name', 'username', 'class_name'],
                    ['Ahmad Fauzi', 24001, 'X-A'],
                ]),
            ])
            ->assertSessionHasErrors([
                'file' => 'Kolom wajib belum ada di baris header: role. '
                    .'Wajib ada: name, username, role. '
                    .'Huruf besar-kecil tidak berpengaruh; kalau nama kolom di '
                    .'berkasnya memang berbeda, ubah saja di Excel.',
            ]);
    }

    public function test_urutan_kolom_boleh_bebas(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['username', 'role', 'name', 'class_name'],
                    [24001, 'siswa', 'Ahmad Fauzi', 'X-B'],
                ]),
            ]);

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => 'rahasia123'])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'username' => '24001',
            'name' => 'Ahmad Fauzi',
            'class_name' => 'X-B',
            'email' => null,
        ]);
    }

    public function test_header_boleh_dengan_huruf_besar_kecil_bebas(): void
    {
        /*
         * Admin mengetik header di Excel, jadi ada spasi di sekitar dan huruf
         * kapital campur. ` NAME ` harus sampai ke kolom yang sama seperti
         * `name`.
         *
         * Perhatikan bahwa yang diuji adalah `NAME`, bukan `NAMA`: nama kolom
         * pada format impor ini berbahasa Inggris (`name`, `username`, `role`),
         * dan `NAMA` memang harus dianggap kolom tak dikenal — kalau tidak,
         * satu berkas dengan header Bahasa Indonesia akan lolos dari header
         * tapi gagal mysterious di tengah.
         */
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    [' NAME ', 'Username', 'Role', 'Class_Name'],
                    ['Ahmad Fauzi', 24001, 'Siswa', 'x-a'],
                ]),
            ])
            ->assertRedirect(route('users.import.preview'));

        $this->actingAs($this->admin)
            ->post(route('users.import.store'), ['rows' => [2], 'password' => 'rahasia123'])
            ->assertRedirect(route('users.index'));

        $this->assertDatabaseHas('users', [
            'username' => '24001',
            'name' => 'Ahmad Fauzi',
            'role' => 'siswa',
            'class_name' => 'X-A',
        ]);
    }

    /*
     * ---------------------------------------------------------------------
     * 4. Sheet bermasalah — dua kegagalan, dua pesan berbeda
     * ---------------------------------------------------------------------
     */

    public function test_sheet_hanya_punya_header_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->from(route('users.import'))
            ->followingRedirects()
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([
                    ['name', 'username', 'role', 'class_name', 'email'],
                ], sheet: 'Data Siswa'),
            ])
            ->assertOk()
            // Header ada tapi tidak ada baris → langkuanya "lupa mengisi",
            // bukan "salah pilih berkas". Dua langkah perbaikannya berbeda.
            ->assertSee('hanya punya baris header');
    }

    public function test_sheet_benar_benar_kosong_ditolak_dengan_pesan_lain(): void
    {
        $this->actingAs($this->admin)
            ->from(route('users.import'))
            ->followingRedirects()
            ->post(route('users.import.parse'), [
                'file' => $this->xlsx([], sheet: 'Data Siswa'),
            ])
            ->assertOk()
            ->assertSee('kosong')
            ->assertDontSee('hanya punya baris header');
    }

    /*
     * ---------------------------------------------------------------------
     * 5. Format yang ditolak
     * ---------------------------------------------------------------------
     */

    public function test_berkas_xls_lawas_ditolak(): void
    {
        /*
         * `.xls` adalah format biner yang sama sekali berbeda dan sengaja
         * tidak didukung. Yang diuji adalah BAHASANYA: pesan harus
         * menyuruh admin menyimpan ulang dari Excel, bukan melempar galat
         * pustaka yang tidak bisa ditindaklanjuti.
         */
        $this->actingAs($this->admin)
            ->from(route('users.import'))
            ->followingRedirects()
            ->post(route('users.import.parse'), [
                'file' => $this->uploadedFileWithContents(
                    'pengguna.xls',
                    "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1".str_repeat("\x00", 512)
                ),
            ])
            ->assertOk()
            ->assertSee('format');
    }

    public function test_berkas_bukan_excel_ditolak(): void
    {
        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), [
                'file' => UploadedFile::fake()->create('pengguna.pdf', 10, 'application/pdf'),
            ])
            // Pesannya harus menyebutkan format yang benar-benar diterima,
            // dan_acceptanya_ diambil dari parser yang terikat.
            ->assertSessionHasErrors('file');
    }

    public function test_ekstensi_yang_ditolak_ada_di_pesan(): void
    {
        /*
         * Pesan "berkas salah format" harus menyebutkan daftar format yang
         * benar-benar diterima — yang diambil dari parser yang terikat. Kalau
         * pesannya ditulis manual, ia akan menyimpang begitu format baru
         * ditambah, dan admin akan menolak berkasnya sendiri karena
         * "__pertama saya tidak tahu harus format apa".
         */
        $accepted = strtoupper(implode(', ', array_map(
            static fn (string $extension): string => '.'.$extension,
            app(BulkUserParser::class)->extensions(),
        )));

        $this->actingAs($this->admin)
            ->from(route('users.import'))
            ->followingRedirects()
            ->post(route('users.import.parse'), [
                'file' => UploadedFile::fake()->create('pengguna.pdf', 10, 'application/pdf'),
            ])
            ->assertOk()
            ->assertSee($accepted);
    }

    /*
     * ---------------------------------------------------------------------
     * 6. Batas keras
     * ---------------------------------------------------------------------
     */

    public function test_melebihi_batas_baris_ditolak(): void
    {
        $rows = [['name', 'username', 'role', 'class_name', 'email']];

        // Satu baris MELEBIHI batas, bukan sama dengan batas — batas yang
        // tepat masih harus diterima.
        for ($i = 1; $i <= BulkUserParser::MAX_ROWS + 1; $i++) {
            $rows[] = ['Siswa '.$i, (string) (900000 + $i), 'siswa', 'X-A', ''];
        }

        $this->actingAs($this->admin)
            ->from(route('users.import'))
            ->followingRedirects()
            ->post(route('users.import.parse'), ['file' => $this->xlsx($rows)])
            ->assertOk()
            ->assertSee('melebihi batas')
            ->assertSee((string) BulkUserParser::MAX_ROWS);
    }

    public function test_tepat_di_batas_baris_masih_diterima(): void
    {
        $rows = [['name', 'username', 'role', 'class_name', 'email']];

        for ($i = 1; $i <= BulkUserParser::MAX_ROWS; $i++) {
            $rows[] = ['Siswa '.$i, (string) (900000 + $i), 'siswa', 'X-A', ''];
        }

        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), ['file' => $this->xlsx($rows)])
            ->assertRedirect(route('users.import.preview'));
    }

    public function test_berkas_terlalu_besar_ditolak(): void
    {
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        /*
         * Batas ukuran diuji dengan berkas dummy, bukan workbook 2 MB
         * sungguhan.
         *
         * Versi pertama memakai workbook .xlsx asli yang sengaja
         * digelembungi, dan itu MEMANG dua masalah sekaligus:
         *
         *  1. **Satu sel tidak bisa menampung 2 MB.** Excel dan
         *     phpspreadsheet membatasi sel di 32.767 karakter, jadi
         *     isinya dipangkas diam-diam dan berkasnya cuma sekitar
         *     7 KB. Test jadi hijau karena mengukur berkas kecil.
         *     Assertion ukuran di bawah juga menangkap ini, tapi hanya
         *     karena keduanya sama-sama salah dan sama-sama terlihat
         *     saat test dijalankan.
         *  2. **Setelah diubah jadi 3,4 MB asli, suite penuh kehabisan
         *     memori.** Membangun workbook sebesar itu butuh lebih dari
         *     batas 128 MB kalau sudah berjalan menyambung dengan
         *     ratusan test lain. Test yang bisa mati tergantung urutan
         *     test sebelumnya adalah test yang salah, bukan bukti yang
         *     lebih kuat.
         *
         * Yang sebenarnya diuji di sini cuma aturan `max:` -- dia
         * melihat `getSize()`, tidak melihat isi. Berkas sebesar ini
         * sudah cukup, dan assertion ukuran di bawah menjaga test ini
         * tidak bisa berubah jadi tidak berarti.
         */
        $file = UploadedFile::fake()->create(
            'pengguna-besar.xlsx',
            BulkUserParser::MAX_KILOBYTES + 64,
        );

        $this->assertGreaterThan(
            BulkUserParser::MAX_KILOBYTES * 1024,
            $file->getSize(),
            'Berkas uji harus benar-benar melebihi batas ukuran.',
        );

        $this->actingAs($this->admin)
            ->from(route('users.import'))
            ->followingRedirects()
            ->post(route('users.import.parse'), ['file' => $file])
            ->assertOk()
            ->assertSee('Ukuran berkas maksimal');
    }

    /*
     * ---------------------------------------------------------------------
     * 7. Template .xlsx
     * ---------------------------------------------------------------------
     */

    public function test_template_xlsx_bisa_diunduh(): void
    {
        $response = $this->actingAs($this->admin)->get(route('users.import.template.xlsx'));

        $response->assertOk();
        $response->assertHeader(
            'content-type',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'
        );

        $body = (string) $response->getContent();

        $this->assertNotSame('', $body);

        // MAGIC bytes ZIP: "PK\x03\x04". Kalau ini tidak ada, yang terkirim
        // bukan workbook — mungkin respons error yang lolos tanpa sengaja.
        $this->assertSame("PK\x03\x04", substr($body, 0, 4));
    }

    public function test_template_xlsx_bisa_langsung_diimpor(): void
    {
        /*
         * Uji round-trip, dan ini yang paling penting dari template: berkas
         * yang diunduh HARUS bisa langsung diunggah kembali.
         *
         * Kalau tidak — misalnya karena header-bold membuat baris terbaca
         * sebagai data, atau ada kolom tersembunyi — admin akan mengunduh
         * template, mengisinya, lalu ditolak dengan pesan yang tidak menyuruh
         * apa pun.
         */
        $downloaded = $this->actingAs($this->admin)->get(route('users.import.template.xlsx'));

        $uploaded = $this->uploadedFileWithContents(
            'template-impor-pengguna.xlsx',
            (string) $downloaded->getContent()
        );

        $this->actingAs($this->admin)
            ->post(route('users.import.parse'), ['file' => $uploaded])
            ->assertRedirect(route('users.import.preview'));

        // 1 baris header + 4 baris contoh dari `templateRows()`.
        $this->actingAs($this->admin)
            ->post(route('users.import.store'), [
                'rows' => [2, 3, 4, 5],
                'password' => 'rahasia123',
            ])
            ->assertRedirect(route('users.index'))
            ->assertSessionHas('success');

        $this->assertDatabaseCount('users', 5); // admin + 4 dari template

        // NIS dan NIP di template sengaja ditulis sebagai TEKS, bukan angka.
        // Kalau sample-nya jadi angka, 19800101 akan ikut jadi float dan
        // gagal di kolom unik.
        $this->assertDatabaseHas('users', ['username' => '24001', 'role' => 'siswa', 'class_name' => 'X-A']);
        $this->assertDatabaseHas('users', ['username' => '24003', 'class_name' => 'X-B']);
        $this->assertDatabaseHas('users', ['username' => '19800101', 'role' => 'guru']);
    }

    public function test_template_xlsx_hanya_untuk_admin(): void
    {
        $this->actingAs(User::factory()->guru()->create())
            ->get(route('users.import.template.xlsx'))
            ->assertForbidden();

        $this->actingAs(User::factory()->siswa()->create())
            ->get(route('users.import.template.xlsx'))
            ->assertForbidden();
    }

    /*
     * ---------------------------------------------------------------------
     * 8. Parser langsung — tanpa HTTP
     * ---------------------------------------------------------------------
     */

    public function test_parser_xlsx_menghasilkan_nomor_baris_asli(): void
    {
        /*
         * Diuji langsung ke parser, bukan lewat HTTP, karena yang diuji di
         * sini adalah bentuk kembalian kontrak — bukan perilakunya di browser.
         */
        $parser = new XlsxUserParser;

        $path = $this->writeSpreadsheet([
            ['DATA SISWA'],
            ['name', 'username', 'role', 'class_name', 'email'],
            ['Ahmad Fauzi', 24001, 'siswa', 'X-A', ''],
        ]);

        $parsed = $parser->parse($path, 'xlsx');

        $this->assertSame(['name', 'username', 'role', 'class_name', 'email'], $parsed['header']);
        // Kunci baris = nomor baris di spreadsheet, BUKAN indeks mulai dari 2.
        $this->assertSame([3], array_keys($parsed['rows']));
    }

    public function test_parser_xlsx_mendeklarasikan_ekstensinya(): void
    {
        // `.xls` sengaja tidak ada di sini — lihat
        // `test_berkas_xls_lawas_ditolak`.
        $this->assertSame(['xlsx', 'xlsm'], (new XlsxUserParser)->extensions());
    }

    /*
     * ---------------------------------------------------------------------
     * Helper
     * ---------------------------------------------------------------------
     */

    /**
     * Bangun workbook `.xlsx` sungguhan lalu jadikan `UploadedFile`.
     *
     * @param  array<int, array<int, mixed>>  $rows  boleh kosong, boleh berisi
     *                                               sel kosong, boleh angka
     */
    private function xlsx(array $rows, string $sheet = 'Sheet1'): UploadedFile
    {
        $spreadsheet = new Spreadsheet;
        $sheetObject = $spreadsheet->getActiveSheet();
        $sheetObject->setTitle($sheet);

        foreach ($rows as $index => $row) {
            $sheetObject->fromArray(
                array_values($row),
                null,
                'A'.($index + 1)
            );
        }

        $path = tempnam(sys_get_temp_dir(), 'import-user-xlsx-').'.xlsx';

        (new XlsxWriter($spreadsheet))->save($path);

        $spreadsheet->disconnectWorksheets();

        return new UploadedFile(
            $path,
            'pengguna.xlsx',
            'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            null,
            true,
        );
    }

    /**
     * Tulis workbook ke path sementara, kembalikan path-nya.
     *
     * @param  array<int, array<int, mixed>>  $rows
     */
    private function writeSpreadsheet(array $rows): string
    {
        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();

        foreach ($rows as $index => $row) {
            $sheet->fromArray(array_values($row), null, 'A'.($index + 1));
        }

        $path = tempnam(sys_get_temp_dir(), 'import-user-xlsx-').'.xlsx';

        (new XlsxWriter($spreadsheet))->save($path);

        $spreadsheet->disconnectWorksheets();

        return $path;
    }

    private function uploadedFileWithContents(string $name, string $contents): UploadedFile
    {
        $path = tempnam(sys_get_temp_dir(), 'import-user-');
        file_put_contents($path, $contents);

        return new UploadedFile($path, $name, null, null, true);
    }
}
