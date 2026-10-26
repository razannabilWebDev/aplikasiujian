{{--
  Impor Massal Pengguna (tasklist 8.3, Tahap 1–2 — CSV & .xlsx) — DESIGN_SYSTEM.md § 15
  (kartu), § 17 (input), § 18 (badge).

  Admin saja, seperti seluruh `users.*` (middleware `role:admin` + UserPolicy).

  Zona unggah disalin dari `questions/import.blade.php` (import Word 2C):
  drop-zone + `@error('file')` yang menandai area yang ditolak, bukan hanya
  pesan teks. Menyalin markup di sini lebih baik daripada membuat komponen
  baru yang dipakai satu halaman — lihat DESIGN_SYSTEM.md "Reuse components":
  memakai ulang berarti nol duplikasi gaya, tapi komponen yang hanya dipakai
  sekali belum layak jadi abstraksi.

  Kolom kata sandi SENGAJA TIDAK ada di panduan. Berkas impor lebih sering
  dibagikan, dan satu kolom `password` berarti kredensial ikut tersebar ke
  pihak lain. Kata sandi ditetapkan admin sekali di halaman pratinjau.

  Daftar ekstensi di bawah TIDAK ditulis manual: `$extensions` datang dari
  parser yang terikat di container (`UserImportController::create()`), jadi
  `accept` pada input file dan teks drop-zone tidak mungkin berbeda dari yang
  sebenarnya diterima Form Request.
--}}
@php($extList = array_map(fn ($e): string => '.'.$e, $extensions ?? ['csv','txt','xlsx','xlsm']))
<x-layouts.app title="Impor Massal Pengguna"
               subtitle="Unggah CSV atau Excel (.xlsx/.xlsm) berisi data siswa/guru — setiap baris diperiksa sebelum disimpan.">
    <form method="POST" action="{{ route('users.import.parse') }}"
          enctype="multipart/form-data" data-import-form>
        @csrf

        <x-card title="1 · Unggah Berkas (CSV atau Excel)">
            <label data-import-drop
                   for="file"
                   @if ($errors->has('file')) aria-invalid="true" aria-describedby="user-import-file-error" @endif
                   @class([
                       'group flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed px-6 py-12 text-center transition-colors',
                       'border-danger bg-danger/5 outline-2 outline-danger/40 outline-offset-2'
                           => $errors->has('file'),
                       'border-line bg-neutral hover:border-brand hover:bg-muted/60 data-[dragover=true]:border-brand data-[dragover=true]:bg-brand/5'
                           => ! $errors->has('file'),
                   ])>
                <x-icon name="excel"
                        @class([
                            'h-10 w-10 transition-colors',
                            'text-danger' => $errors->has('file'),
                            'text-secondary group-hover:text-brand' => ! $errors->has('file'),
                        ]) />
                <span class="font-medium" data-import-label>
                    Seret berkas ke sini, atau <span class="{{ $errors->has('file') ? 'text-danger' : 'text-brand' }}">pilih berkas</span>
                </span>
                <span class="text-caption text-secondary">
                    Format {{ strtoupper(implode(' / ', $extList)) }}
                    · maksimal {{ number_format($maxKilobytes / 1024, 1) }} MB
                    · maksimal {{ number_format($maxRows, 0, ',', '.') }} baris data
                </span>
                {{-- Input aslinya disembunyikan; penandaan error ada pada
                     drop-zone di atas, bukan pada input ini. --}}
                <input type="file" name="file" id="file" accept="{{ implode(',', $extList) }}"
                       data-import-file
                       class="hidden" @if ($errors->has('file')) aria-invalid="true" @endif>
            </label>

            @error('file')
                <div id="user-import-file-error"
                     role="alert"
                     class="mt-3 flex items-start gap-2 rounded-md border border-danger/40 bg-danger/10 px-3 py-2.5 text-caption text-danger">
                    <x-icon name="warning" class="mt-0.5 h-4 w-4 shrink-0" />
                    {{ $message }}
                </div>
            @enderror
        </x-card>

        {{-- Format kolom. Wajib ditandai jelas; kolom opsional boleh kosong.
             Nama kolom ditampilkan apa adanya (lowercase) supaya cocok dengan
             apa yang dibaca parser, bukan dengan label UI. --}}
        <x-card title="2 · Format Kolom" class="mt-6">
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                            <th class="py-2 pr-4 font-semibold">Kolom</th>
                            <th class="py-2 pr-4 font-semibold">Wajib</th>
                            <th class="py-2 font-semibold">Keterangan</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ([
                            'name' => 'Nama lengkap pengguna.',
                            'username' => 'NIS untuk siswa, NIP untuk guru. Unik, maksimal 50 karakter.',
                            'role' => 'admin, guru, atau siswa. Huruf besar-kecil tidak berpengaruh.',
                            'class_name' => 'Wajib untuk siswa, kosongkan untuk guru/admin. Contoh: X-A.',
                            'email' => 'Opsional. Kalau diisi harus unik.',
                        ] as $column => $description)
                            <tr>
                                <td class="py-2 pr-4">
                                    <code class="rounded bg-muted px-2 py-1 text-label font-semibold text-brand-ink">
                                        {{ $column }}
                                    </code>
                                </td>
                                <td class="py-2 pr-4">
                                    @if (in_array($column, $requiredColumns, true))
                                        <x-badge variant="danger">Wajib</x-badge>
                                    @else
                                        <x-badge variant="neutral">Opsional</x-badge>
                                    @endif
                                </td>
                                <td class="py-2 text-secondary">{{ $description }}</td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="mt-5">
                <p class="mb-2 text-caption font-semibold uppercase tracking-wider text-secondary">
                    Contoh isi berkas
                </p>
                <div class="overflow-x-auto rounded-md border border-line bg-neutral">
                    <table class="w-full text-left text-caption">
                        <tbody class="divide-y divide-line">
                            @foreach ($templateRows as $index => $templateRow)
                                <tr class="@if ($index === 0) bg-muted/60 font-semibold @endif">
                                    @foreach ($templateRow as $cell)
                                        <td class="whitespace-nowrap px-3 py-1.5 tabular-nums">
                                            {{ $cell === '' ? '—' : $cell }}
                                        </td>
                                    @endforeach
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                <p class="mt-2 text-caption text-secondary">
                    Baris kosong di atas/bawah diabaikan.
                    Untuk CSV, pemisah kolom otomatis dikenali (koma, titik koma, tab, atau garis tegak).
                    Untuk .xlsx/.xlsm, sheet aktif dibaca, dan baris judul di atas header
                    (misalnya &ldquo;DATA SISWA&rdquo;) ikut dilewati. Nomor baris di pratinjau
                    sama dengan nomor baris di layar Excel.
                </p>
            </div>
        </x-card>

        {{-- Peringatan yang paling sering terjadi di lapangan. --}}
        <x-card title="Yang Perlu Diketahui" class="mt-6">
            <ul class="grid gap-3 text-sm text-secondary">
                <li class="flex gap-2">
                    <x-icon name="warning" class="mt-0.5 h-4 w-4 shrink-0 text-warning" />
                    <span>
                        <b class="text-primary">Tidak ada kolom kata sandi.</b>
                        Kata sandi awal ditetapkan sekali untuk seluruh impor, lalu
                        sebaiknya diganti masing-masing siswa setelah login pertama.
                        Ini disengaja: berkas impor paling sering dibagikan ke pihak
                        lain, dan kolom sandi akan ikut tersebar.
                    </span>
                </li>
                <li class="flex gap-2">
                    <x-icon name="warning" class="mt-0.5 h-4 w-4 shrink-0 text-warning" />
                    <span>
                        <b class="text-primary">NIS yang sudah ada tidak akan diperbarui.</b>
                        Baris seperti itu ditandai gagal di pratinjau. Hapus baris itu
                        dari berkas bila memang sudah terdaftar.
                    </span>
                </li>
                <li class="flex gap-2">
                    <x-icon name="warning" class="mt-0.5 h-4 w-4 shrink-0 text-warning" />
                    <span>
                        <b class="text-primary">Kolom NIS dari Excel bisa jadi <code class="rounded bg-muted px-1.5 py-0.5">24001.0</code>.</b>
                        Bentuk seperti itu dibersihkan otomatis. Kalau NIS memakai pemisah
                        ribuan (<code class="rounded bg-muted px-1.5 py-0.5">2.4001</code>), ubah format
                        kolomnya menjadi Teks di Excel terlebih dahulu.
                    </span>
                </li>
                <li class="flex gap-2">
                    <x-icon name="warning" class="mt-0.5 h-4 w-4 shrink-0 text-warning" />
                    <span>
                        <b class="text-primary">Format .xls lawas tidak didukung.</b>
                        Berkas spreadsheet versi lama ditolak dengan sengaja. Buka di
                        Excel lalu <i>Simpan ulang</i> sebagai .xlsx, atau ekspor ulang
                        datanya sebagai CSV.
                    </span>
                </li>
                <li class="flex gap-2">
                    <x-icon name="warning" class="mt-0.5 h-4 w-4 shrink-0 text-warning" />
                    <span>
                        <b class="text-primary">Impor tidak langsung menyimpan.</b>
                        Setiap baris diperiksa dulu, dan kamu memilih sendiri baris mana
                        yang mau disimpan.
                    </span>
                </li>
            </ul>
        </x-card>

        <div class="mt-6 flex flex-wrap items-center gap-3">
            <x-button type="submit" data-import-submit data-loading-label="Mengunggah dan membaca berkas…">
                <x-icon name="upload" /> Baca &amp; Periksa Baris
            </x-button>
            <x-button :href="route('users.import.template')" variant="secondary">
                <x-icon name="excel" /> Unduh Template CSV
            </x-button>
            <x-button :href="route('users.import.template.xlsx')" variant="secondary">
                <x-icon name="excel" /> Unduh Template Excel (.xlsx)
            </x-button>
            <x-button :href="route('users.index')" variant="ghost">Batal</x-button>
        </div>

        {{-- Sama seperti impor Word: membaca CSV/Excel terjadi di server
             setelah unggahan selesai. Menutup halaman membatalkan proses. --}}
        <p class="mt-2 text-caption text-secondary">
            Proses membaca berkas berjalan di server. Jangan tutup halaman ini
            sampai pratinjau baris tampil.
        </p>
    </form>

    @vite('resources/js/questions/import.js')
</x-layouts.app>
