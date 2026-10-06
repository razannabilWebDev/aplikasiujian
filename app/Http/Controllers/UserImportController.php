<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Contracts\BulkUserParser;
use App\Http\Requests\User\ImportUserParseRequest;
use App\Http\Requests\User\ImportUserStoreRequest;
use App\Models\User;
use App\Services\BulkUserImportService;
use App\Support\UserProfileRules;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

/**
 * Impor massal akun siswa/guru (tasklist 8.3, Tahap 1–2 — CSV dan .xlsx).
 *
 * Tiga langkah, bukan insert langsung: unggah → pratinjau + validasi per baris
 * → pilih baris → simpan. Alasan lengkapnya ada di {@see BulkUserImportService}.
 *
 * Sesi pratinjau memakai pola yang sama dengan impor soal dari Word
 * (`QuestionImportController`): hasil parse disimpan di session, dan halaman
 * simpan hanya membaca dari sana. Bedanya, halaman simpan di sini **tidak**
 * menerima isi baris sama sekali — hanya nomor baris yang dicentang.
 *
 * Halaman ini Admin saja, seperti seluruh `users.*`: middleware `role:admin`
 * di routes + `UserPolicy`.
 */
class UserImportController extends Controller
{
    /**
     * Kunci session yang menampung hasil pratinjau.
     *
     * User id disimpan di dalam **nilai**, bukan di dalam kunci, supaya
     * session milik satu admin tidak bisa dibaca admin lain pada browser yang
     * sama. Polanya meniru `QuestionImportController::validSession()`.
     */
    private const SESSION_KEY = 'users.import.preview';

    /**
     * Baris yang ditampilkan per halaman pada pratinjau terpaginasi.
     *
     * 5.000 baris tidak mungkin ditinjau dalam satu tabel: HTML-nya
     * beberapa megabita dan mata manusia berhenti membaca jauh lebih cepat.
     */
    private const PER_PAGE = 100;

    /**
     * BOM UTF-8 untuk berkas yang diunduh.
     *
     * Tanpa BOM, Excel di Windows membaca CSV sebagai ANSI/Windows-1252 dan
     * nama beraksara ("Rina Ærnåati") rusak begitu disimpan. Parser di sisi
     * server sudah membuang BOM saat membaca (lihat `CsvUserParser`), jadi
     * kedua sisi konsisten: BOM ditambahkan saat mengunduh, dibuang saat
     * membaca.
     */
    private const UTF8_BOM = "\xEF\xBB\xBF";

    public function __construct(private readonly BulkUserImportService $importer) {}

    /**
     * Form unggah + panduan format + unduh template.
     */
    public function create(BulkUserParser $parser): View
    {
        $this->authorize('create', User::class);

        return view('users.import', [
            'columns' => UserProfileRules::IMPORT_COLUMNS,
            'requiredColumns' => UserProfileRules::REQUIRED_IMPORT_COLUMNS,
            // Diambil dari kontrak parser, bukan konstanta parser tunggal:
            // begitu format bertambah, angka ini ikut benar tanpa disentuh.
            'maxRows' => BulkUserParser::MAX_ROWS,
            'maxKilobytes' => BulkUserParser::MAX_KILOBYTES,
            'templateRows' => self::templateRows(),
            'extensions' => $parser->extensions(),
        ]);
    }

    /**
     * Baca berkas, simpan hasil validasi ke session, arahkan ke pratinjau.
     *
     * Kesalahan format dikembalikan sebagai error pada field `file` (bukan
     * fatal), supaya admin bisa langsung memilih berkas lain tanpa kehilangan
     * isi halaman.
     */
    public function parse(ImportUserParseRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        try {
            $preview = $this->importer->preview($request->file('file'));
        } catch (ValidationException $exception) {
            // Kolom wajib tidak lengkap → pesan per kolom, kembali ke form.
            return back()->withInput()->withErrors($exception->errors());
        } catch (\RuntimeException $exception) {
            return back()->withInput()->withErrors(['file' => $exception->getMessage()]);
        } catch (\Throwable $throwable) {
            return back()->withInput()->withErrors([
                'file' => 'Berkas tidak dapat dibaca.',
            ]);
        }

        // `token` acak membuat penyimpanan seleksi lintas halaman di browser
        // (`sessionStorage`) punya kunci yang unik per pratinjau: seleksi dari
        // berkas lama tidak akan bocor ke berkas baru.
        session()->put(self::SESSION_KEY, [
            'user_id' => (int) $request->user()->id,
            'token' => Str::random(40),
            'preview' => $preview,
        ]);

        return redirect()
            ->route('users.import.preview')
            ->with(
                'success',
                $preview['file_name'].' dibaca: '.count($preview['rows']).' baris, '
                .count($this->validRows($preview)).' siap diimpor.',
            );
    }

    /**
     * Pratinjau + validasi per baris + pemilih baris (terpaginasi).
     *
     * Baris difilter dan dipecah per halaman di sini, bukan di view: 5.000
     * baris dalam satu tabel membuat browser tersendat dan mustahil untuk
     * ditinjau. Filter (`status`, `search`) dan halaman (`page`) datang
     * sebagai query string; `$paginator->links()` mempertahankan keduanya.
     */
    public function preview(Request $request): View|RedirectResponse
    {
        $this->authorize('create', User::class);

        $payload = $this->previewFromSession($request);

        if ($payload === null) {
            return redirect()
                ->route('users.import')
                ->with('info', 'Unggah berkas terlebih dahulu untuk melihat pratinjau.');
        }

        $data = $payload['preview'];
        $filtered = $this->filterRows($data['rows'], $request);

        $page = max(1, $request->integer('page', 1));
        $lastPage = max(1, (int) ceil(count($filtered) / self::PER_PAGE));
        $page = min($page, $lastPage);

        $slice = array_slice($filtered, ($page - 1) * self::PER_PAGE, self::PER_PAGE, true);

        $paginator = new LengthAwarePaginator($slice, count($filtered), self::PER_PAGE, $page);
        $paginator->withQueryString();

        return view('users.import-preview', [
            'preview' => $data,
            'validRows' => $this->validRows($data),
            'errorRows' => $this->errorRows($data),
            'rows' => $slice,
            'paginator' => $paginator,
            // Semua nomor baris valid — dipakai JS untuk "pilih semua" lintas
            // halaman dan penghitung jumlah terpilih, bukan hanya halaman ini.
            'validLines' => array_values(array_map('intval', array_keys($this->validRows($data)))),
            'token' => (string) ($payload['token'] ?? ''),
            'status' => (string) $request->query('status', 'all'),
            'search' => trim((string) $request->query('search', '')),
        ]);
    }

    /**
     * Simpan baris yang dipilih admin.
     */
    public function store(ImportUserStoreRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $payload = $this->previewFromSession($request);

        if ($payload === null) {
            return redirect()
                ->route('users.import')
                ->with('info', 'Sesi pratinjau tidak ditemukan. Unggah ulang berkasnya.');
        }

        $data = $payload['preview'];

        // Baris diteruskan **apa adanya** dari session — termasuk `errors`,
        // supaya service bisa menolak baris bermasalah lagi di sini. Isi baris
        // dari formulir tidak pernah dipakai; lihat ImportUserStoreRequest.
        try {
            $result = $this->importer->import(
                $data['rows'],
                $request->validated('rows', []),
                $request->validated('password'),
            );
        } catch (ValidationException $exception) {
            return back()->withInput()->withErrors($exception->errors());
        }

        // Pratinjau yang sudah dipakai dibuang. Kalau tidak, menekan Simpan
        // dua kali tanpa refresh akan mencoba mengimpor NIS yang sama lagi dan
        // gagal dengan pesan "sudah dipakai" yang membingungkan.
        session()->forget(self::SESSION_KEY);

        return redirect()
            ->route('users.index')
            ->with(
                'success',
                $result['created'].' akun berhasil diimpor. Seluruhnya masih memakai kata sandi awal '
                .'yang sama, dan akan terkunci sampai tiap penggunanya mengganti sendiri setelah masuk.',
            );
    }

    /**
     * Unduh template CSV baku.
     *
     * Dibuat langsung sebagai teks, bukan diekspor dari pustaka spreadsheet:
     * satu template kecil tidak layak menarik dependensi hanya untuk menulis
     * lima baris.
     */
    public function template(): Response
    {
        $this->authorize('create', User::class);

        $lines = [];

        foreach (self::templateRows() as $row) {
            $lines[] = implode(',', $row);
        }

        return response(self::UTF8_BOM.implode("\n", $lines)."\n", 200, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="template-impor-pengguna.csv"',
        ]);
    }

    /**
     * Unduh template Excel (.xlsx) baku.
     */
    public function templateXlsx(): Response
    {
        $this->authorize('create', User::class);

        $spreadsheet = new Spreadsheet;
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray(self::templateRows(), null, 'A1');
        $sheet->getStyle('A1:E1')->getFont()->setBold(true);

        ob_start();
        $writer = IOFactory::createWriter($spreadsheet, 'Xlsx');
        $writer->save('php://output');
        $bytes = (string) ob_get_clean();
        $spreadsheet->disconnectWorksheets();

        return response($bytes, 200, [
            'Content-Type' => 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet',
            'Content-Disposition' => 'attachment; filename="template-impor-pengguna.xlsx"',
        ]);
    }

    /**
     * Isi template baku.
     *
     * Satu sumber untuk route unduh DAN tabel contoh di halaman unggah — kalau
     * dua-duanya ditulis terpisah, admin akan melihat contoh yang berbeda dari
     * berkas yang diunduh, dan gagal_import karena mengisinya mengikuti yang
     * salah.
     *
     * @return array<int, array<int, string>>
     */
    public static function templateRows(): array
    {
        return [
            ['name', 'username', 'role', 'class_name', 'email'],
            ['Ahmad Fauzi', '24001', 'siswa', 'X-A', ''],
            ['Budi Santoso', '24002', 'siswa', 'X-A', ''],
            ['Dewi Lestari', '24003', 'siswa', 'X-B', ''],
            ['Rina Kurnia', '19800101', 'guru', '', ''],
        ];
    }

    /**
     * Pratinjau milik pengguna yang sedang login, atau null.
     *
     * Mengembalikan payload session UTUH (`user_id`, `token`, `preview`) —
     * bukan pratinjau saja — supaya pemanggil bisa membaca `token` tanpa
     * membuka session dua kali.
     *
     * `rows` wajib array DAN tidak kosong. Hanya mengecek `=== null` membuat
     * array kosong lolos, lalu halaman merender tabel tanpa satu pun baris untuk
     * dicentang — persis gejala "The rows field is required" saat tombol Simpan
     * ditekan.
     *
     * @return array<string, mixed>|null
     */
    private function previewFromSession(Request $request): ?array
    {
        $data = session(self::SESSION_KEY);

        if (! is_array($data)) {
            return null;
        }

        $preview = $data['preview'] ?? null;

        if (! is_array($preview) || ! is_array($preview['rows'] ?? null) || $preview['rows'] === []) {
            return null;
        }

        if ((int) ($data['user_id'] ?? 0) !== (int) $request->user()->id) {
            return null;
        }

        return $data;
    }

    /**
     * Terapkan filter status + pencarian pada daftar baris pratinjau.
     *
     * Filter dijalankan di sisi server agar konsisten dan cepat: daftar baris
     * utuh sudah ada di session, jadi memfilternya di klien hanya menambah
     * JavaScript yang bisa di-rekayasa.
     *
     * @param  array<int, array<string, mixed>>  $rows
     * @return array<int, array<string, mixed>>
     */
    private function filterRows(array $rows, Request $request): array
    {
        $status = (string) $request->query('status', 'all');
        $search = trim((string) $request->query('search', ''));

        if ($status === 'valid' || $status === 'error') {
            $keeps = $status === 'valid';

            $rows = array_filter(
                $rows,
                fn (array $row): bool => ($row['errors'] === []) === $keeps,
            );
        }

        if ($search !== '') {
            $needle = mb_strtolower($search);

            $rows = array_filter(
                $rows,
                fn (array $row): bool => mb_strpos(mb_strtolower((string) ($row['data']['name'] ?? '')), $needle) !== false
                    || mb_strpos(mb_strtolower((string) ($row['data']['username'] ?? '')), $needle) !== false,
            );
        }

        return $rows;
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private function validRows(array $data): array
    {
        return array_filter($data['rows'], fn (array $row): bool => $row['errors'] === []);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<int, array<string, mixed>>
     */
    private function errorRows(array $data): array
    {
        return array_filter($data['rows'], fn (array $row): bool => $row['errors'] !== []);
    }
}
