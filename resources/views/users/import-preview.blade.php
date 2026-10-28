{{--
  Pratinjau Impor Massal Pengguna (tasklist 8.3, Tahap 1–2 — CSV & .xlsx)
  DESIGN_SYSTEM.md § 14 (tabel), § 15 (kartu), § 18 (badge).

  Admin saja, seperti seluruh `users.*` (middleware `role:admin` + UserPolicy).

  **Halaman ini hanya menampilkan dan memilih — tidak pernah mengirim isi
  baris.** Yang dipost ke `users.import.store` hanyalah pilihan nomor baris
  (`rows[]` per checkbox halaman aktif + `rows_compact` berisi seluruh pilihan
  lintas halaman dalam bentuk rentang) dan `password`. Baris yang gagal TIDAK
  punya checkbox sama sekali, bukan checkbox yang dinonaktifkan: label yang
  tidak bisa diklik lebih jujur daripada yang kelihatan bisa diklik lalu
  diam-diam ditolak server.

  Tabel hanya menampilkan SATU halaman baris (`$rows`), difilter lewat query
  string (`status`, `search`) — 5.000 baris tidak bisa ditinjau dalam satu
  tabel. Seleksi lintas halaman disimpan di `sessionStorage` browser oleh
  `import.js`, dengan kunci token pratinjau, dan ditulis ke `rows_compact`
  saat submit. Tanpa JavaScript, hanya checkbox halaman aktif yang terkirim —
  masih berfungsi, hanya tidak lintas halaman.

  Kolom tabel mengikuti DESIGN_SYSTEM.md § 14 (responsif: tabel padat
  digulir horizontal, kolom status tidak disembunyikan).
--}}
@php
    use App\Enums\UserRole;

    $fieldLabels = [
        'name' => 'Nama',
        'username' => 'NIS/NIP',
        'role' => 'Peran',
        'class_name' => 'Kelas',
        'email' => 'Email',
    ];

    $roleBadges = [
        UserRole::Admin->value => 'primary',
        UserRole::Guru->value => 'info',
        UserRole::Siswa->value => 'neutral',
    ];

    $columns = array_keys($fieldLabels);
    $totalRows = count($preview['rows']);
    $filteredCount = $paginator->total();
    $hasFilter = $status !== 'all' || $search !== '';
@endphp

<x-layouts.app title="Pratinjau Impor Pengguna"
               subtitle="{{ $preview['file_name'] }} — periksa setiap baris sebelum menyimpan.">
    {{-- Ringkasan hasil baca. Angka di sini selalu dihitung dari seluruh
         pratinjau, bukan dari halaman/ filter yang sedang tampil. --}}
    <div class="grid gap-6 sm:grid-cols-3">
        <x-stat label="Baris Dibaca" :value="$totalRows" icon="users" />
        <x-stat label="Siap Diimpor" :value="count($validRows)" tone="success" icon="success" />
        <x-stat label="Perlu Diperbaiki" :value="count($errorRows)"
                :tone="count($errorRows) > 0 ? 'danger' : 'neutral'" icon="warning" />
    </div>

    @if ($preview['unknown_columns'] !== [])
        <x-alert variant="warning" title="Kolom tidak dikenal diabaikan" class="mt-6">
            {{ implode(', ', $preview['unknown_columns']) }} tidak dikenal dan tidak diimpor.
            Kalau sebenarnya itu kolom yang salah nama (misalnya <code>nis</code>
            seharusnya <code>username</code>), perbaiki di berkasnya — kolom yang
            salah nama akan diam-diam kosong, dan barisnya bisa lolos padahal
            isinya belum lengkap.
        </x-alert>
    @endif

    @if ($preview['skipped_lines'] !== [])
        <x-alert variant="info" class="mt-4">
            {{ count($preview['skipped_lines']) }} baris kosong dilewati
            (baris {{ implode(', ', array_slice($preview['skipped_lines'], 0, 12)) }}{{ count($preview['skipped_lines']) > 12 ? ', …' : '' }}).
        </x-alert>
    @endif

    @if ($errorRows === [])
        <x-alert variant="success" title="Semua baris valid" class="mt-6">
            Tidak ada baris yang perlu diperbaiki. Pilih baris yang mau diimpor
            (atau centang semua), tentukan kata sandi awal, lalu simpan.
        </x-alert>
    @endif

    {{-- Filter tabel: dijalankan di server atas seluruh baris pratinjau. --}}
    <form method="GET" action="{{ route('users.import.preview') }}" class="mt-6">
        <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_minmax(0,13rem)_auto] sm:items-end">
            <div>
                <x-label name="search">Cari Nama atau NIS/NIP</x-label>
                <input type="search" name="search" id="search" value="{{ $search }}"
                       placeholder="mis. 24001 atau Ahmad"
                       class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm transition-colors focus:border-brand">
            </div>

            <div>
                <x-label name="status">Status Baris</x-label>
                <select name="status" id="status"
                        class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm transition-colors focus:border-brand">
                    <option value="all" @selected($status === 'all')>Semua baris</option>
                    <option value="valid" @selected($status === 'valid')>Siap diimpor</option>
                    <option value="error" @selected($status === 'error')>Perlu diperbaiki</option>
                </select>
            </div>

            <div class="flex items-end gap-2">
                <x-button type="submit" variant="secondary">
                    <x-icon name="filter" /> Filter
                </x-button>
                @if ($hasFilter)
                    <x-button :href="route('users.import.preview')" variant="ghost">Reset</x-button>
                @endif
            </div>
        </div>
    </form>

    <form method="POST" action="{{ route('users.import.store') }}" class="mt-6" data-import-store
          data-import-token="{{ $token }}"
          data-import-valid-lines='{{ json_encode($validLines) }}'
          data-loading-label="Menyimpan baris terpilih…">
        @csrf

        {{-- Pilihan lintas halaman dalam SATU variabel POST (rentang). Diisi
             oleh import.js saat submit; tanpa JS field ini kosong dan hanya
             checkbox halaman aktif yang terkirim. --}}
        <input type="hidden" name="rows_compact" data-import-compact value="">

        <x-card :title="'Daftar Baris ('.number_format($filteredCount, 0, ',', '.').')'">
            @if ($hasFilter)
                <p class="mb-4 text-caption text-secondary">
                    Menampilkan {{ number_format($filteredCount, 0, ',', '.') }} dari
                    {{ number_format($totalRows, 0, ',', '.') }} baris.
                </p>
            @endif

            <div class="overflow-x-auto">
                <table class="w-full min-w-[56rem] text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                            <th scope="col" class="w-10 py-2 pr-2">
                                <label class="sr-only" for="select-all">Pilih semua baris valid</label>
                                <input type="checkbox" id="select-all" data-select-all
                                       class="h-4 w-4 rounded border-line text-brand focus:ring-brand">
                            </th>
                            <th scope="col" class="py-2 pr-4 font-semibold">Baris</th>
                            <th scope="col" class="py-2 pr-4 font-semibold">Status</th>
                            @foreach ($fieldLabels as $label)
                                <th scope="col" class="py-2 pr-4 font-semibold">{{ $label }}</th>
                            @endforeach
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @forelse ($rows as $row)
                            @php
                                $isValid = $row['errors'] === [];
                                $role = $row['data']['role'] ?? null;
                            @endphp
                            <tr @class([
                                'bg-danger/5' => ! $isValid,
                                'hover:bg-muted/50' => $isValid,
                            ])
                                data-import-row="{{ $row['line'] }}"
                                data-import-row-valid="{{ $isValid ? 'true' : 'false' }}">
                                <td class="py-2 pr-2 align-top">
                                    @if ($isValid)
                                        <label class="sr-only" for="row-{{ $row['line'] }}">
                                            Pilih baris {{ $row['line'] }}
                                        </label>
                                        <input type="checkbox" name="rows[]" value="{{ $row['line'] }}"
                                               id="row-{{ $row['line'] }}" data-import-select
                                               class="h-4 w-4 rounded border-line text-brand focus:ring-brand"
                                               @checked(in_array((string) $row['line'], array_map(static fn (mixed $v): string => (string) $v, (array) old('rows')), true))>
                                    @else
                                        {{-- Bukan checkbox yang dinonaktifkan; lihat catatan
                                             di header file. --}}
                                        <span class="text-caption text-secondary" aria-hidden="true">—</span>
                                    @endif
                                </td>
                                <td class="py-2 pr-4 align-top tabular-nums text-secondary">
                                    {{ $row['line'] }}
                                </td>
                                <td class="py-2 pr-4 align-top">
                                    @if ($isValid)
                                        <x-badge variant="success">Siap</x-badge>
                                    @else
                                        <x-badge variant="danger">Perlu diperbaiki</x-badge>
                                        <ul class="mt-1.5 space-y-0.5 text-caption text-danger">
                                            @foreach ($row['errors'] as $messages)
                                                @foreach ($messages as $message)
                                                    <li>{{ $message }}</li>
                                                @endforeach
                                            @endforeach
                                        </ul>
                                    @endif
                                </td>
                                @foreach ($columns as $column)
                                    <td class="py-2 pr-4 align-top">
                                        @if ($column === 'role' && $isValid)
                                            <x-badge :variant="$roleBadges[$role] ?? 'neutral'">
                                                {{ $role }}
                                            </x-badge>
                                        @else
                                            @php
                                                $value = $row['data'][$column] ?? null;
                                            @endphp
                                            {{ $value === null || $value === '' ? '—' : $value }}
                                        @endif
                                    </td>
                                @endforeach
                            </tr>
                        @empty
                            <tr>
                                <td colspan="{{ count($columns) + 3 }}"
                                    class="px-4 py-10 text-center text-sm text-secondary">
                                    Tidak ada baris yang cocok dengan filter ini.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            @error('rows_compact')
                <p class="mt-3 text-caption text-danger" role="alert">{{ $message }}</p>
            @enderror

            @error('rows')
                <p class="mt-3 text-caption text-danger" role="alert">{{ $message }}</p>
            @enderror

            @if ($paginator->hasPages())
                <div class="mt-4">
                    {{ $paginator->links() }}
                </div>
            @endif
        </x-card>

        {{-- Satu kata sandi untuk seluruh impor. Disengaja: kolom sandi tidak
             ada di berkas unggahan, jadi isian di sini adalah satu-satunya
             cara admin memberi akses awal ke akun yang diimpor. --}}
        <x-card title="Simpan Baris Terpilih" class="mt-6">
            <div class="grid gap-4 sm:grid-cols-[minmax(0,1fr)_auto] sm:items-end">
                <div>
                    <x-label name="password" required>Kata Sandi Awal (Untuk Semua Akun)</x-label>
                    <input type="password" name="password" id="password" required minlength="6"
                           autocomplete="new-password"
                           class="h-11 w-full rounded-md border px-3 text-sm transition-colors focus:border-brand @error('password') border-danger @else border-line @enderror"
                           @error('password') aria-invalid="true" @enderror>
                    @error('password')
                        <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                    @enderror
                    <p class="mt-1.5 text-caption text-secondary">
                        Minimal {{ \App\Support\UserProfileRules::MIN_PASSWORD_LENGTH }} karakter. Semua akun hasil
                        impor memakai sandi ini, dan akan terkunci sampai masing-masing
                        penggunanya mengganti sendiri setelah masuk pertama kali.
                    </p>
                    @error('password')
                        <p class="mt-1.5 text-caption text-danger" role="alert">{{ $message }}</p>
                    @enderror
                </div>

                <div class="flex flex-wrap items-center gap-3">
                    <x-button type="submit" :disabled="$validRows === []" data-import-submit
                              data-loading-label="Menyimpan baris terpilih…">
                        <x-icon name="success" /> Simpan Baris Terpilih
                    </x-button>
                    <x-button :href="route('users.import')" variant="ghost">Unggah Ulang</x-button>
                </div>
            </div>

            <p class="mt-4 text-caption text-secondary" data-import-count>
                <span data-import-selected>0</span> dari
                <span data-import-total>{{ count($validLines) }}</span> baris valid akan disimpan.
            </p>

            <p class="mt-2 text-caption text-secondary">
                Setiap baris menyiapkan akun dan kata sandi awal. Jangan tutup
                halaman ini sampai daftar pengguna muncul.
            </p>
        </x-card>
    </form>

    @vite('resources/js/users/import.js')
</x-layouts.app>