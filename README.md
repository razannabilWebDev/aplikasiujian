# Ujian Digital Aman (CBT)

Aplikasi Ujian Digital berbasis Laravel 13 + PHP 8.3 + MySQL + TailwindCSS + Vanilla JS.

> Sumber kebenaran fitur: `prd.md` · Referensi UI/UX: `DESIGN_SYSTEM.md` · Aturan agent: `AGENTS.md`.

## Prasyarat

- **PHP 8.3+**
- **Composer 2**
- **Node.js 20+** (untuk build aset)
- **MySQL 8**

### Ekstensi PHP wajib

Fitur **Import Soal dari Word (.docx)** membaca paket OOXML lewat library
`phpoffice/phpword`, sehingga ekstensi berikut **harus aktif**:

| Ekstensi     | Dipakai untuk                                  |
| ------------ | ---------------------------------------------- |
| `zip`        | Membuka paket `.docx` (ZipArchive) — **wajib** |
| `dom`        | Membaca `word/document.xml`                    |
| `xml`        | Parsing XML (SimpleXML/XMLReader)              |
| `mbstring`   | Penanganan teks multibyte                      |

Periksa dengan:

```bash
php -m
```

Jika `zip` belum ada, aktifkan di `php.ini` lalu restart PHP/web server:

```ini
extension=zip
```

> Di Windows, buka `php.ini`, cari baris `;extension=zip`, hapus tanda `;`,
> lalu simpan dan restart Apache/Nginx/PHP built-in server.
>
> Tanpa `ext-zip`, halaman unggah .docx akan menampilkan pesan error yang
> menjelaskan ekstensi yang kurang (bukan "dokumen rusak").

## Setup setelah `git clone`

`vendor/`, `.env`, `node_modules/`, dan `public/storage` **tidak ikut di
GitHub** (lihat `.gitignore`), jadi wajib di-generate di tiap mesin:

```bash
# 1. Dependensi PHP (termasuk phpoffice/phpword)
composer install

# 2. Salin konfigurasi & buat kunci aplikasi
cp .env.example .env        # Windows: copy .env.example .env
php artisan key:generate

# 3. Sesuaikan kredensial database di .env (DB_DATABASE, DB_USERNAME, ...)
#    lalu buat database dan jalankan migrasi
php artisan migrate

# 4. Symlink storage publik — WAJIB agar gambar soal hasil import
#    (disimpan di storage/app/public/questions) bisa diakses browser
php artisan storage:link

# 5. Aset frontend
npm install
npm run build

# 6. Jalankan
php artisan serve
```

Atau lewat satu perintah:

```bash
composer setup   # composer install + .env + key + migrate + npm install + build
php artisan storage:link
php artisan serve
```

## Troubleshooting: Import Word (.docx) tidak jalan

Fitur ini paling sering gagal di komputer hasil clone karena langkah berikut
terlewat. Urutan pemeriksaan:

1. **`vendor/` belum di-install** → jalankan `composer install`.
   Tanpa ini, class `PhpOffice\PhpWord\...` tidak ditemukan.
2. **Ekstensi `zip` tidak aktif** → jalankan `php -m`, pastikan ada `zip`.
3. **`public/storage` belum ada** → jalankan `php artisan storage:link`.
   Soal tanpa gambar masih bisa diimport, tetapi gambar akan gagal tampil.
4. **Cache config lama** → `php artisan config:clear` (khususnya setelah
   mengubah `.env`).
5. **Berkas benar-benar `.docx`**, bukan `.doc`/PDF yang di-rename.
   Simpan ulang dari Word: *File → Save As → Word Document (.docx)*.

## Testing

```bash
php artisan test      # atau: composer test
./vendor/bin/pint     # gaya kode
```
