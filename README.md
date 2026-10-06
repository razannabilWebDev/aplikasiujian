# Ujian Digital Aman (CBT)

Aplikasi Ujian Digital berbasis Laravel 13 + PHP 8.3 + MySQL + TailwindCSS + Vanilla JS.

> Sumber kebenaran fitur: `prd.md` · Referensi UI/UX: `DESIGN_SYSTEM.md` · Aturan agent: `AGENTS.md`.

## Prasyarat

- **PHP 8.3+**
- **Composer 2**
- **Node.js 20+** (untuk build aset)
- **MySQL 8**

### Ekstensi PHP wajib

Dua fitur impor membaca berkas biner, masing-masing lewat library berbeda:

| Fitur                                    | Library                    |
| ---------------------------------------- | -------------------------- |
| **Import Soal dari Word (.docx)**        | `phpoffice/phpword`        |
| **Import Massal Pengguna (Excel .xlsx)** | `phpoffice/phpspreadsheet` |

Keduanya membuka paket OOXML, jadi ekstensi berikut **harus aktif**:

| Ekstensi   | Dipakai untuk                                         |
| ---------- | ----------------------------------------------------- |
| `zip`      | Membuka paket `.docx` / `.xlsx` (ZipArchive) — **wajib** |
| `dom`      | Membaca `word/document.xml` dan `xl/sharedStrings.xml`  |
| `xml`      | Parsing XML (SimpleXML/XMLReader)                      |
| `mbstring` | Penanganan teks multibyte                              |
| `gd`       | Wajib oleh `phpspreadsheet`                            |

> Kelima ekstensi itu juga dideklarasikan di `composer.json` (`ext-dom`,
> `ext-gd`, `ext-mbstring`, `ext-xml`, `ext-zip`). Jadi `composer install`
> **menolak jalan** dan menyebutkan nama ekstensi yang kurang — lebih cepat
> daripada baru ketahuan saat membuka halaman unggah.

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
>
> `gd` sering dalam keadaan sama: aktif di `php.ini` bawaan XAMPP, tapi
> dikomentari di build PHP lain. Tanpa `gd`, `composer install` berhenti
> dengan pesan `requires ext-gd * -> it is missing from your system`.

## Setup setelah `git clone`

`vendor/`, `.env`, `node_modules/`, dan `public/storage` **tidak ikut di
GitHub** (lihat `.gitignore`), jadi wajib di-generate di tiap mesin:

```bash
# 1. Dependensi PHP (phpoffice/phpword + phpoffice/phpspreadsheet).
#    Butuh ext-zip, ext-dom, ext-xml, ext-mbstring, dan ext-gd aktif.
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

## Troubleshooting: Import tidak jalan

Fitur impor paling sering gagal di komputer hasil clone karena langkah berikut
terlewat. Urutan pemeriksaan:

1. **`vendor/` belum di-install** → jalankan `composer install`.
   Tanpa ini, class `PhpOffice\PhpWord\...` dan
   `PhpOffice\PhpSpreadsheet\...` tidak ditemukan.
2. **Ekstensi `zip` tidak aktif** → jalankan `php -m`, pastikan ada `zip`.
3. **`gd` tidak aktif** → hanya dibutuhkan fitur impor Excel
   (`.xlsx`/`.xlsm`). `composer install` sendiri yang menolak jalan bila
   `ext-gd` belum ada, jadi kalau install sudah berhasil, bagian ini aman.
4. **`public/storage` belum ada** → jalankan `php artisan storage:link`.
   Soal tanpa gambar masih bisa diimport, tetapi gambar akan gagal tampil.
5. **Cache config lama** → `php artisan config:clear` (khususnya setelah
   mengubah `.env`).
6. **Format berkasnya salah:**
   - Word: harus benar-benar `.docx`, bukan `.doc`/PDF yang di-rename.
     Simpan ulang dari Word: *File → Save As → Word Document (.docx)*.
   - Excel: harus `.xlsx` atau `.xlsm`. Format `.xls` lawas **sengaja
     ditolak** — buka di Excel lalu *Simpan ulang* sebagai `.xlsx`, atau
     ekspor ulang datanya sebagai CSV.

## Testing

```bash
php artisan test      # atau: composer test
./vendor/bin/pint     # gaya kode
```
