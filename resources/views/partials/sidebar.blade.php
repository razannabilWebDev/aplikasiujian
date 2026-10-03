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
--}}
@php
    $user = auth()->user();
@endphp

<aside id="app-sidebar"
       class="fixed inset-y-0 left-0 z-50 w-64 -translate-x-full flex-col bg-brand text-white shadow-xl transition-transform duration-200 lg:static lg:z-auto lg:shrink-0 lg:translate-x-0 lg:shadow-none"
       data-sidebar aria-label="Navigasi utama">
    <div class="flex h-16 items-center gap-2.5 border-b border-white/10 px-6">
        <span class="flex h-9 w-9 items-center justify-center rounded-md bg-white/15 text-sm font-bold">
            E
        </span>
        <span class="truncate text-sm font-semibold text-white">EduLock</span>
    </div>

    <nav class="flex-1 space-y-1 overflow-y-auto p-4 text-sm">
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
              halaman nilai sendiri akan mengulang isi yang sama. Item
              Laporan Pelanggaran untuk pengawas masih `coming-soon` (3C).
            --}}
            <x-menu-link :href="route('student.dashboard')" :active="request()->routeIs('student.dashboard')">
                <x-icon name="dashboard" /> Dasbor
            </x-menu-link>

            <x-menu-link :href="route('student.exams')" :active="request()->routeIs('student.exams*')">
                <x-icon name="exam" /> Ujian
            </x-menu-link>
        @endrole

        {{-- MANAJEMEN --}}
        @role('admin,guru')
            <p class="mb-2 mt-6 px-3 text-caption font-semibold uppercase tracking-wider text-white/40">Manajemen</p>

            <x-menu-link :href="route('subjects.index')" :active="request()->routeIs('subjects.*')">
                <x-icon name="subject" /> Mata Pelajaran
            </x-menu-link>

            <x-menu-link :href="route('questions.index')" :active="request()->routeIs('questions.*')">
                <x-icon name="question" /> Bank Soal
            </x-menu-link>

            <x-menu-link :href="route('exams.index')" :active="request()->routeIs('exams.*')">
                <x-icon name="exam" /> Kelola Ujian
            </x-menu-link>
        @endrole

        @role('admin')
            <x-menu-link :href="route('users.index')" :active="request()->routeIs('users.*')">
                <x-icon name="users" /> Kelola Pengguna
            </x-menu-link>
        @endrole

        {{-- PENGAWASAN --}}
        @role('admin,guru')
            <p class="mb-2 mt-6 px-3 text-caption font-semibold uppercase tracking-wider text-white/40">Pengawasan</p>

            <x-menu-link :href="route('reports.index')" :active="request()->routeIs('reports.*')">
                <x-icon name="report" /> Rekap &amp; Pelanggaran
            </x-menu-link>
        @endrole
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