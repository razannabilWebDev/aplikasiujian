{{--
  Sidebar dasbor — DESIGN_SYSTEM.md § 4.

  Latar NAVY brand, logo di atas, navigasi vertikal, identitas pengguna,
  dan keluar di BAWAH. Gugus menu dikelompokkan agar hierarki (Utama ·
  Manajemen · Pengawasan · Akun) mudah dipindai, dan setiap entri tetap
  difilter lewat direktif @role agar isi menu konsisten dengan aturan
  RBAC di routes/web.php.

  Logout sengaja dipindah ke sini (dari topbar) karena DESIGN_SYSTEM.md
  § 4 menempatkan Log Out di bagian bawah sidebar.

  Perilaku mobile (drawer) diatur oleh `resources/js/sidebar.js`:
  tombol hamburgernya ada di `partials/topbar.blade.php`, sidebar ini
  sendiri hanya ikut di-toggle kelas transform-nya.

  Desktop (`lg`+) sengaja `sticky top-0 h-screen`, bukan `static`: panel
  navy tidak ikut tergulir bersama konten, sama seperti header ruang ujian.
  Karena tingginya dikunci setinggi viewport, `<nav>` di bawah ini WAJIB
  punya `overflow-y-auto` + `flex-1` (dan `<aside>` wajib `flex flex-col`)
  supaya menu yang panjang atau layar yang pendek tetap bisa digulir
  sendiri tanpa mendorong blok identitas/Log Out keluar layar.
--}}
@php
    $user = auth()->user();

    /*
      Akun masih menunggu ganti kata sandi (tasklist 8.6). Saat `true`,
      seluruh menu lain disembunyikan dan hanya grup AKUN yang tersisa —
      bukan sekadar penampilan: middleware `password.changed` di
      routes/web.php sudah menolak halaman-halaman itu, jadi menampilkan
      tautannya hanya akan menyiapkan pengguna untuk dibalik ke form ganti
      sandi satu per satu.

      Sidebar sengaja tetap menampilkan tombol Log Out: mengunci jalan
      keluar tidak mengamankan apa pun, hanya membuat akun yang sandinya
      tidak diingat tidak bisa keluar dengan rapi.
    */
    $locked = (bool) $user?->mustChangePassword();
@endphp

<aside id="app-sidebar"
       class="fixed inset-y-0 left-0 z-50 flex w-64 -translate-x-full flex-col bg-brand text-white shadow-xl transition-transform duration-200 lg:sticky lg:top-0 lg:z-auto lg:h-screen lg:shrink-0 lg:translate-x-0 lg:shadow-none"
       data-sidebar aria-label="Navigasi utama">
    <div class="flex h-16 items-center gap-2.5 border-b border-white/10 px-6">
        <div class="flex h-9 w-9 items-center justify-center rounded-lg bg-white p-1.5">
            <img src="{{ asset('images/EduLock-without-text.svg') }}" alt="EduLock Logo" class="h-full w-full object-contain">
        </div>
        <span class="truncate text-sm font-semibold text-white">EduLock</span>
    </div>

    <nav class="flex-1 space-y-1 overflow-y-auto p-4 text-sm">
        @unless ($locked)
            {{-- UTAMA --}}
            @role('admin,guru')
                <p class="mb-2 px-3 text-caption font-semibold uppercase tracking-wider text-white/40">Utama</p>

                <x-menu-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                    <x-icon name="dashboard" /> Dasbor
                </x-menu-link>
            @endrole

            @role('siswa')
                <p class="mb-2 px-3 text-caption font-semibold uppercase tracking-wider text-white/40">Utama</p>

                {{--
                  Pola active state harus PAS per entri, bukan wildcard luas.
                  `student.*` match ke semua route berawalan `student.` -- termasuk
                  `student.exams` -- sehingga Dasbor menyala permanen di SETIAP
                  halaman siswa.

                  Entri Ujian memakai `student.exams*` (wildcard `Str::is`) supaya
                  route turunannya ikut tertanding bila kelak ada halaman baru di
                  bawahnya. Yang diuji baru `student.exams`; POST
                  `student.exams.start` selalu me-redirect, jadi tidak pernah
                  merender sidebar.

                  Daftar menu siswa sengaja hanya 2 item: halaman siswa yang
                  benar-benar ada baru `student.dashboard` dan `student.exams`.
                  Item Nilai untuk siswa tidak dibuat sebagai halaman terpisah:
                  nilai (dan status Lulus/Remidial) muncul di baris "Riwayat
                  Ujian Saya" sesuai `exams.show_score` (sub-tahap 3E), jadi
                  halaman nilai sendiri akan mengulang isi yang sama. Laporan
                  Pelanggaran juga tidak pernah muncul di sini: angka pelanggaran
                  tidak boleh sampai ke siswa dalam bentuk apa pun
                  (DESIGN_SYSTEM.md Catatan Teknis № 25).
                --}}
                <x-menu-link :href="route('student.dashboard')" :active="request()->routeIs('student.dashboard')">
                    <x-icon name="dashboard" /> Dasbor
                </x-menu-link>

                <x-menu-link :href="route('student.exams')" :active="request()->routeIs('student.exams*')">
                    <x-icon name="exam" /> Ujian
                </x-menu-link>
            @endrole

            {{-- MANAJEMEN
                 "Mata Pelajaran" TIDAK ada di blok ini: halamannya Admin saja
                 (keputusan 8.5), jadi guru tidak boleh melihat entri yang akan
                 membawanya ke 403. Guru tetap punya Bank Soal & Kelola Ujian,
                 dan mapel tersedia di sana sebagai dropdown. --}}
            @role('admin,guru')
                <p class="mb-2 mt-6 px-3 text-caption font-semibold uppercase tracking-wider text-white/40">Manajemen</p>

                <x-menu-link :href="route('questions.index')" :active="request()->routeIs('questions.*')">
                    <x-icon name="question" /> Bank Soal
                </x-menu-link>

                <x-menu-link :href="route('exams.index')" :active="request()->routeIs('exams.*') && ! request()->routeIs('exams.shared')">
                    <x-icon name="exam" /> Kelola Ujian
                </x-menu-link>

                {{--
                  "Salin Ujian" (PRD § 4H) — khusus guru: daftar ujian guru
                  pengampu mapel yang sama, pintu satu-satunya aksi salin.
                  Admin tidak melihat entri ini karena dia sudah melihat
                  seluruh ujian di Kelola Ujian.

                  Active state dihitung berpasangan dengan entri di atas:
                  `exams.*` milik Kelola Ujian SENGAJA mengecualikan
                  `exams.shared`, sehingga tidak pernah ada dua entri
                  menyala bersamaan — lesson yang sama dengan blok PENGAWASAN.
                --}}
                @role('guru')
                    <x-menu-link :href="route('exams.shared')" :active="request()->routeIs('exams.shared')">
                        <x-icon name="copy" /> Salin Ujian
                    </x-menu-link>
                @endrole
            @endrole

            {{-- Admin saja. Urutan mengikuti hierarki modul: referensi data
                 (mata pelajaran) dulu, baru akun. --}}
            @role('admin')
                <x-menu-link :href="route('subjects.index')" :active="request()->routeIs('subjects.*')">
                    <x-icon name="subject" /> Mata Pelajaran
                </x-menu-link>

                <x-menu-link :href="route('users.index')" :active="request()->routeIs('users.index') || request()->routeIs('users.create') || request()->routeIs('users.edit') || request()->routeIs('users.password.*')">
                    <x-icon name="users" /> Kelola Pengguna
                </x-menu-link>

                {{-- Impor massal (tasklist 8.3). Active state PAS, bukan wildcard
                     `users.*`: kalau ikut wildcard, entri ini ikut menyala di
                     halaman pratinjau impor — dan dua entri menyala bersamaan
                     persis seperti yang dikoreksi di blok PENGAWASAN. --}}
                <x-menu-link :href="route('users.import')" :active="request()->routeIs('users.import*')">
                    <x-icon name="upload" /> Impor Massal
                </x-menu-link>
            @endrole

            {{-- PENGAWASAN
                 Dua entri, bukan satu. Label lama "Rekap & Pelanggaran"
                 menggabungkan dua halaman yang isinya tidak sama, dan wildcard
                 `reports.*` membuat KEDUA entri menyala di semua halaman laporan.

                 Pola active state di sini sengaja PAS per entri (balok nama
                 route, bukan wildcard), lesson yang sama dengan menu siswa.
                 `reports.index` mencakup drilldown rekap, ekspor, dan penilaian
                 manual karena semuanya satu halaman: halaman nilai. --}}
            @role('admin,guru')
                <p class="mb-2 mt-6 px-3 text-caption font-semibold uppercase tracking-wider text-white/40">Pengawasan</p>

                <x-menu-link :href="route('reports.index')"
                             :active="request()->routeIs('reports.index', 'reports.show', 'reports.export', 'reports.session', 'reports.answer.grade')">
                    <x-icon name="report" /> Rekap Nilai
                </x-menu-link>

                <x-menu-link :href="route('reports.violations')"
                             :active="request()->routeIs('reports.violations')">
                    <x-icon name="monitoring" /> Monitoring Pelanggaran
                </x-menu-link>
            @endrole
        @endunless

        {{--
          AKUN — grup yang selalu tampil, untuk SEMUA peran (tasklist 8.6).

          Menempatkannya di sini, bukan di bagian bawah bersama identitas
          pengguna, karena desain § 4 mengelompokkan menu berdasarkan hierarki
          dan "Ganti Kata Sandi" adalah halaman, bukan aksi. Dengan begitu
          akun yang sedang terkunci pun tetap menemukan grup ini — persis
          grup yang tersisa ketika seluruh entri lain disembunyikan.

          Identitas pengguna di `partials/topbar.blade.php` juga menunjuk ke
          halaman yang sama, supaya ada dua pintu masuk yang tidak saling
          bergantung (topbar hilang di bawah `sm`, sidebar hilang saat drawer
          tertutup).
        --}}
        <p class="mb-2 mt-6 px-3 text-caption font-semibold uppercase tracking-wider text-white/40">Akun</p>

        <x-menu-link :href="route('account.password.edit')"
                     :active="request()->routeIs('account.password.*')">
            <x-icon name="lock" /> Ganti Kata Sandi
        </x-menu-link>
    </nav>

    {{-- Identitas pengguna + keluar (DESIGN_SYSTEM.md § 4) --}}
    <div class="border-t border-white/10 p-4">
        <p class="text-caption text-white/50">Masuk sebagai</p>
        <p class="mt-0.5 truncate font-semibold text-white">{{ $user?->name }}</p>
        <p class="text-caption text-white/60">{{ $user?->role->label() }}@if ($user?->class_name) · {{ $user->class_name }}@endif</p>

        <form method="POST" action="{{ route('logout') }}" class="mt-4">
            @csrf
            <button type="submit"
                    class="flex w-full items-center gap-3 rounded-md border-l-2 border-transparent px-3 py-2.5 text-sm font-medium text-white/60 transition-colors hover:bg-white/5 hover:text-white">
                <x-icon name="logout" /> Log Out
            </button>
        </form>
    </div>
</aside>
