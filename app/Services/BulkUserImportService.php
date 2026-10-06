<?php

declare(strict_types=1);

namespace App\Services;

use App\Contracts\BulkUserParser;
use App\Enums\UserRole;
use App\Models\User;
use App\Support\ClassLabel;
use App\Support\UserProfileRules;
use Illuminate\Contracts\Validation\Factory as ValidatorFactory;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;
use RuntimeException;

/**
 * Impor massal akun siswa/guru dari CSV/Excel (tasklist 8.3, Tahap 1–2).
 *
 * **Alur tiga langkah, bukan insert langsung** — keputusan yang sudah diambil
 * di item 8.3: unggah → pratinjau + validasi per baris → pilih baris →
 * simpan. Alasannya konsekuensi teknis CSV, bukan selera: CSV tidak bertipe
 * kolom, jadi `role` dan `class_name` harus diperiksa baris demi baris, dan
 * angka NIS tidak punya format aman. Insert langsung akan menggagalkan
 * seluruh impor pada baris ke-47 tanpa memberi tahu admin baris mana yang
 * salah.
 *
 * **Data baris disimpan di server, tidak dikirim balik dari klien.**
 * Pratinjau disimpan di session; permintaan simpan hanya membawa NOMOR baris
 * yang dicentang. Kalau formulir mengirim isi baris, dua hal rusak sekaligus:
 * admin bisa membaca session milik request lain, dan `unique('users',
 * 'username')` bisa dilewati karena validasi dijalankan atas nilai yang
 * dikendalikan klien. Karena itu {@see import()} tidak pernah mempercayai isi
 * baris — hanya indeksnya, lalu mengambil data kembali dari session.
 *
 * **Aturan validasi bukan milik kelas ini.** Semuanya dari
 * {@see UserProfileRules}, sumber yang sama dengan form tambah pengguna, jadi
 * definisi "NIS/NIP" di form dan di impor tidak mungkin berbeda.
 *
 * **Penyimpanan lewat {@see UserManagementService}**, bukan `User::create()`
 * langsung, supaya normalisasi nama/username/kelas dan aturan `is_active` ada
 * di satu tempat.
 */
final class BulkUserImportService
{
    public function __construct(
        private readonly BulkUserParser $parser,
        private readonly ValidatorFactory $validator,
        private readonly UserManagementService $users,
    ) {}

    /**
     * Baca berkas, petakan kolom per nama, lalu validasi tiap baris.
     *
     * Tidak ada satu baris pun yang menyentuh database selain dua query
     * pembacaan identifier.
     *
     * @return array{
     *     file_name: string,
     *     unknown_columns: array<int, string>,
     *     rows: array<int, array{line:int, data:array<string, string|null>, errors:array<string, array<int, string>>}>,
     *     skipped_lines: array<int, int>
     * }
     *
     * @throws RuntimeException bila berkas tidak terbaca atau kosong
     * @throws ValidationException bila kolom wajib tidak ada di header
     */
    public function preview(UploadedFile $file): array
    {
        $parsed = $this->parser->parse(
            (string) $file->getRealPath(),
            $file->getClientOriginalExtension()
        );

        $map = $this->columnMap($parsed['header']);

        // Identifier yang sudah terpakai, sekalian diisi ulang dari baris
        // yang sedang dibaca. Jadi "sudah dipakai" berarti hal yang sama
        // untuk data lama maupun duplikat di dalam berkas yang sama.
        $seen = $this->existingIdentifiers();

        $rows = [];

        foreach ($parsed['rows'] as $line => $cells) {
            $data = $this->normalize($this->pick($map, $cells));

            $validator = $this->validator->make(
                $data,
                $this->rules($seen),
                UserProfileRules::messages(),
            );

            $errors = [];

            foreach ($validator->errors()->messages() as $field => $messages) {
                $errors[$field] = array_values($messages);
            }

            /*
             * Catat identifier baris ini SEKALUS, termasuk kalau baris ini
             * sendiri gagal validasi.
             *
             * Kalau tidak, `24001` yang muncul di baris 47 dan baris 90 akan
             * lolos hanya karena baris 47 tidak ikut dihitung — dan
             * kesalahannya baru terlihat sebagai ledakan kolom unik saat
             * INSERT, jauh setelah admin menekan tombol Simpan.
             */
            if (($data['username'] ?? null) !== null) {
                $seen['username'][(string) $data['username']] = true;
            }

            if (($data['email'] ?? null) !== null) {
                $seen['email'][(string) $data['email']] = true;
            }

            $rows[$line] = ['line' => $line, 'data' => $data, 'errors' => $errors];
        }

        return [
            'file_name' => $file->getClientOriginalName(),
            'unknown_columns' => $this->unknownColumns($parsed['header']),
            'rows' => $rows,
            'skipped_lines' => $parsed['skipped'],
        ];
    }

    /**
     * Simpan baris yang dipilih admin.
     *
     * `$rows` adalah pratinjau utuh dari session (dengan `data` DAN `errors`
     * tiap baris), `$selected` berisi nomor baris yang dicentang. Nomor baris
     * dipakai — bukan indeks positional — supaya nomor yang tampil di
     * pratinjau persis sama dengan yang terkirim formulir, sehingga tidak ada
     * penerjemahan yang bisa salah tanpa jejak.
     *
     * **`errors` ikut dibawa dan diperiksa ulang di sini, bukan cuma saat
     * pratinjau dibuat.** Dua alasan: (a) baris bermasalah di UI tidak punya
     * checkbox, tapi formulir bisa direkayasa; (b) pemeriksaan ulang membuat
     * tidak mungkin ada jalur di mana baris yang failed validation tetap
     * tersimpan karena pratinjau lama dipakai ulang.
     *
     * @param  array<int, array{line: int, data: array<string, string|null>, errors: array<string, array<int, string>>}>  $rows
     * @param  array<int, int|string>  $selected
     * @return array{created: int, usernames: array<int, string>}
     *
     * @throws ValidationException bila pilihan tidak cocok dengan pratinjau,
     *                             baris terpilih tidak valid, tidak ada baris
     *                             valid terpilih, kata sandi tidak memenuhi
     *                             syarat, atau ada konflik unik yang baru muncul
     *                             sejak pratinjau dibuat
     */
    public function import(array $rows, array $selected, string $password): array
    {
        $lines = [];
        $invalid = [];

        foreach ($selected as $line) {
            $key = (int) $line;

            if (! isset($rows[$key])) {
                // Nomor baris yang tidak ada di session = pratinjau sudah tidak
                // cocok. Ditolak, bukan diam-diam diabaikan: menyimpan sebagian
                // tanpa jejak adalah kegagalan yang paling sulit dijelaskan
                // ke sekolah.
                throw ValidationException::withMessages([
                    'rows' => 'Pratinjau tidak lagi cocok dengan berkas ini. Unggah ulang berkasnya sebelum menyimpan.',
                ]);
            }

            if ($rows[$key]['errors'] !== []) {
                $invalid[] = $key;

                continue;
            }

            $lines[$key] = true;
        }

        if ($invalid !== []) {
            throw ValidationException::withMessages([
                'rows' => 'Baris ini masih punya kesalahan dan tidak bisa disimpan: '
                    .implode(', ', array_map(static fn (int $key): string => 'baris '.$key, $invalid))
                    .'. Perbaiki di berkasnya, lalu unggah ulang.',
            ]);
        }

        if ($lines === []) {
            throw ValidationException::withMessages([
                'rows' => 'Pilih minimal satu baris yang valid untuk disimpan.',
            ]);
        }

        $password = trim($password);

        if (mb_strlen($password) < 6) {
            throw ValidationException::withMessages([
                'password' => 'Kata sandi awal minimal 6 karakter.',
            ]);
        }

        /*
         * Hash SEKALI untuk seluruh batch, bukan per baris.
         *
         * Di BCRYPT_ROUNDS=12 satu hash memakan ±0,6 detik; kalau hash
         * dijalankan per baris, impor 5.000 baris berubah jadi ±50 menit hashing
         * murni — dan impor 500 baris pun sudah ±5 menit. Nilai yang sudah
         * di-hash di sini TIDAK di-hash ulang oleh cast `hashed` di model User
         * selama konfigurasinya cocok (lihat `HasAttributes::castAttributeAsHashedString`),
         * dan dibandingkan dengan hasil hash yang dibuat dengan konfigurasi yang
         * sama, `Hash::verifyConfiguration()` selalu lolos.
         */
        $hash = Hash::make($password);

        /*
         * Satu transaksi untuk seluruh impor, bukan satu per baris.
         *
         * Alasannya bukan kecepatan. Tanpa transaksi, admin lain bisa saja
         * membuat akun dengan NIS yang sama di antara pratinjau dan Simpan;
         * baris itu lalu menabrak kolom unik dan 119 akun sebelumnya sudah
         * tersimpan. Keadaan setengah jadi seperti itu yang paling merepotkan:
         * daftar siswa jadi tidak cocok dengan yang dipegang kepala sekolah,
         * tanpa ada yang bisa menunjukkan mana yang sebenarnya salah.
         */
        try {
            return DB::transaction(function () use ($rows, $lines, $hash): array {
                $usernames = [];

                foreach (array_keys($lines) as $line) {
                    $data = $rows[$line]['data'];

                    // `$hash` sudah di-hash sekali untuk seluruh batch di atas.
                    // Jangan `Hash::make()` per baris di sini — selain lambat,
                    // hash ganda tidak pernah cocok saat login.
                    $user = $this->users->create($data + ['password' => $hash]);

                    $usernames[] = (string) $user->username;
                }

                return ['created' => count($usernames), 'usernames' => $usernames];
            });
        } catch (QueryException $exception) {
            // Konflik unik yang muncul SETELAH pratinjau (akun lain dibuat
            // di antara dua langkah). Diberi tahu per NIS, bukan "QueryException".
            if (! $this->isUniqueViolation($exception)) {
                throw $exception;
            }

            $conflicts = array_values(array_intersect(
                $this->chosenUsernames($rows, array_keys($lines)),
                $this->existingUsernameList(),
            ));

            throw ValidationException::withMessages([
                'rows' => $conflicts === []
                    ? 'Ada akun yang sama sudah dibuat sejak pratinjau ini dibuat. Muat ulang pratinjau lalu simpan ulang.'
                    : 'NIS/NIP sudah dipakai akun lain sejak pratinjau dibuat: '.implode(', ', $conflicts)
                        .'. Muat ulang pratinjau lalu simpan ulang.',
            ]);
        }
    }

    /**
     * Petakan nama kolom → indeks pada baris.
     *
     * `array_flip`, bukan pencocokan manual, supaya urutan kolom di header
     * bebas — `username,name,role` sama sahnya dengan `name,username,role`.
     *
     * @param  array<int, string>  $header
     * @return array<string, int>
     *
     * @throws ValidationException bila kolom wajib tidak ada
     */
    private function columnMap(array $header): array
    {
        $map = array_flip($header);

        $missing = array_values(array_diff(UserProfileRules::REQUIRED_IMPORT_COLUMNS, array_keys($map)));

        if ($missing !== []) {
            $expected = implode(', ', UserProfileRules::REQUIRED_IMPORT_COLUMNS);

            /*
                 * Kalau SEMUA kolom wajib hilang, jangan sebutkan dua kali:
                 * "wajib ada: A, B, C. Wajib ada: A, B, C" itu membingungkan
                 * dan menyembunyikan bagian yang baru saja dibaca admin —
                 * yaitu bahwa berkasnya mungkin tidak punya header sama sekali.
                 */
            $message = $missing === UserProfileRules::REQUIRED_IMPORT_COLUMNS
                ? 'Baris header tidak memuat kolom yang dibutuhkan. Baris pertama berkasnya harus berisi: '.$expected.'.'
                : 'Kolom wajib belum ada di baris header: '.implode(', ', $missing).'. Wajib ada: '.$expected.'.';

            throw ValidationException::withMessages([
                'file' => $message.' Huruf besar-kecil tidak berpengaruh; kalau nama kolom di berkasnya memang berbeda, ubah saja di Excel.',
            ]);
        }

        return $map;
    }

    /**
     * Kolom header yang tidak dikenal — peringatan, bukan error.
     *
     * Menjadikannya error akan membuat fitur ini tidak terpakai, karena
     * sebagian besar berkas nyata punya kolom tambahan (`no`, `keterangan`).
     * Peringatan tetap ditampilkan supaya admin memeriksa apakah ada kolom yang
     * salah nama: kolom yang salah nama diam-diam menganggur, dan akibatnya
     * kolom wajib yang sebenarnya tidak terisi lolos sebagai "lengkap".
     *
     * @param  array<int, string>  $header
     * @return array<int, string>
     */
    private function unknownColumns(array $header): array
    {
        return array_values(array_diff($header, UserProfileRules::IMPORT_COLUMNS));
    }

    /**
     * Ambil hanya kolom yang dikenal; kolom lain diabaikan.
     *
     * @param  array<string, int>  $map
     * @param  array<int, string|null>  $cells
     * @return array<string, string|null>
     */
    private function pick(array $map, array $cells): array
    {
        $data = [];

        foreach (UserProfileRules::IMPORT_COLUMNS as $column) {
            if (! isset($map[$column])) {
                continue;
            }

            $value = $cells[$map[$column]] ?? null;
            $data[$column] = $value === null ? null : trim((string) $value);
        }

        return $data;
    }

    /**
     * Bentuk kanonik tiap kolom sebelum divalidasi.
     *
     * @param  array<string, string|null>  $data
     * @return array<string, string|null>
     */
    private function normalize(array $data): array
    {
        $email = $this->clean($data['email'] ?? null);

        return [
            'name' => $this->clean($data['name'] ?? null),
            'username' => $this->clean($this->stripExcelFloat($data['username'] ?? null)),
            'email' => $email === null ? null : mb_strtolower($email),
            'role' => $this->normalizeRole($data['role'] ?? null),
            'class_name' => ClassLabel::normalize($data['class_name'] ?? null),
        ];
    }

    /**
     * Buang artefak float Excel dari kolom NIS/NIP.
     *
     * Hanya pola `/^\d+\.0+$/` yang dibuang: `24001.0` → `24001`, sedangkan
     * `2.4001` (pemisah ribuan gaya Indonesia) TIDAK disentuh. Mengubahnya
     * berarti menebak format angka pada kode yang memang boleh memuat karakter
     * lain — dan menebak berarti bisa menghasilkan NIS yang salah tanpa ada yang
     * diberi tahu. Admin yang memakai pemisah ribuan cukup meng-kutip
     * kolomnya sebagai teks di Excel.
     */
    private function stripExcelFloat(?string $value): ?string
    {
        if ($value === null || ! preg_match('/^\d+\.0+$/', $value)) {
            return $value;
        }

        return explode('.', $value)[0];
    }

    /**
     * Terima nilai enum maupun label Bahasa Indonesia, mengabaikan huruf besar-kecil.
     *
     * "siswa" dan "Siswa" sama-sama diterima karena admin sering mengetik
     * label yang tampil di UI, bukan nilai yang tersimpan. Yang ditolak adalah
     * apa pun di luar dua bentuk itu: peran yang ditebak lebih baik gagal untuk
     * ditinjau daripada diam-diam berubah menjadi siswa.
     */
    private function normalizeRole(?string $value): ?string
    {
        $value = $this->clean($value);

        if ($value === null) {
            return null;
        }

        // `clean()` hanya memangkas spasi; perbandingan di bawah sudah
        // mengabaikan huruf besar-kecil, jadi "Siswa" dan "Siswa " sama-sama
        // sampai ke sini sebelum dinormalisasi.
        foreach (UserRole::cases() as $role) {
            if (mb_strtolower($role->value) === mb_strtolower($value)
                || mb_strtolower($role->label()) === mb_strtolower($value)) {
                return $role->value;
            }
        }

        // Dikembalikan apa adanya supaya aturan `role.in` menolaknya dengan
        // pesan "Peran tidak dikenali". Dikembalikan null, pesan yang muncul
        // akan "Peran wajib dipilih" — yang menyesatkan, karena peran ISU
        // diisi, hanya isinya salah.
        return $value;
    }

    private function clean(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $value = trim($value);

        return $value === '' ? null : $value;
    }

    /**
     * Username & email yang sudah terpakai, dimuat sekali ke memori.
     *
     * Menggantikan `unique:users,...` dengan pengecekan luring bukan hanya
     * soal kecepatan: aturan `unique` dievaluasi sekali per baris, jadi
     * pratinjau 500 baris akan menembak 1000 query index. Yang menentukan
     * adalah bahwa **pesan error tetap sama** — keduanya diambil dari
     * `UserProfileRules::messages()` — sehingga pratinjau impor dan form tambah
     * tidak berbeda dalam hal apa yang disebut "sudah dipakai".
     *
     * @return array{username: array<string, true>, email: array<string, true>}
     */
    private function existingIdentifiers(): array
    {
        $username = [];
        $email = [];

        foreach (User::query()->select(['username', 'email'])->cursor() as $user) {
            $username[(string) $user->username] = true;

            if ($user->email !== null && $user->email !== '') {
                $email[mb_strtolower((string) $user->email)] = true;
            }
        }

        return ['username' => $username, 'email' => $email];
    }

    /**
     * Aturan per baris: `UserProfileRules` dengan `unique` diganti cek luring.
     *
     * @param  array{username: array<string, true>, email: array<string, true>}  $seen
     * @return array<string, mixed>
     *
     * `$seen` diterima dan ditangkap **oleh referensi**, bukan by value.
     * Menyalinnya per baris berarti validasi 5.000 baris menyalin array
     * identifier 5.000 kali — total O(n²) memori (±750 MB untuk 5.000 baris)
     * yang meledakkan batas memori. Dengan referensi, tiap Validator membaca
     * keadaan `$seen` TERKINI saat validasi berjalan — dan karena validasi
     * selalu sinkron (dipicu `errors()->messages()` di {@see preview()}
     * sebelum identifier baris itu sendiri didaftarkan), semantiknya tetap
     * persis: satu baris tidak pernah menandai dirinya sendiri duplikat.
     */
    private function rules(array &$seen): array
    {
        $rules = UserProfileRules::withoutPassword();

        $rules['username'] = [
            'required',
            'string',
            'max:50',
            function (string $attribute, mixed $value, \Closure $fail) use (&$seen): void {
                if (is_string($value) && isset($seen['username'][$value])) {
                    $fail(UserProfileRules::messages()['username.unique']);
                }
            },
        ];

        $rules['email'] = [
            'nullable',
            'email',
            'max:150',
            function (string $attribute, mixed $value, \Closure $fail) use (&$seen): void {
                if (is_string($value) && $value !== '' && isset($seen['email'][mb_strtolower($value)])) {
                    $fail(UserProfileRules::messages()['email.unique']);
                }
            },
        ];

        return $rules;
    }

    /**
     * @param  array<int, array{data: array<string, string|null>, errors: array<string, array<int, string>>}>  $rows
     * @param  array<int, int>  $lines
     * @return array<int, string>
     */
    private function chosenUsernames(array $rows, array $lines): array
    {
        $usernames = [];

        foreach ($lines as $line) {
            $username = $rows[$line]['data']['username'] ?? null;

            if ($username !== null && $username !== '') {
                $usernames[] = (string) $username;
            }
        }

        return $usernames;
    }

    /**
     * @return array<int, string>
     */
    private function existingUsernameList(): array
    {
        return User::query()
            ->select('username')
            ->cursor()
            ->map(fn (User $user): string => (string) $user->username)
            ->all();
    }

    private function isUniqueViolation(QueryException $exception): bool
    {
        // MySQL 1062 & SQLSTATE 23000/23505 (PostgreSQL, SQLite). diperiksa
        // lewat kode SQLSTATE supaya tidak bergantung pada driver.
        return in_array((string) $exception->getCode(), ['23000', '23505'], true)
            || str_contains(strtolower($exception->getMessage()), 'unique');
    }
}
