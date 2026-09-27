{{--
  Sidebar dasbor. Menu difilter lewat direktif @role (AppServiceProvider)
  agar isi menu konsisten dengan aturan RBAC di routes/web.php.
--}}
@php
    $user = auth()->user();
@endphp

<aside class="hidden w-64 shrink-0 flex-col border-r border-line bg-surface lg:flex">
    <div class="flex h-16 items-center gap-2.5 border-b border-line px-6">
        <span class="flex h-8 w-8 items-center justify-center rounded-md bg-tertiary text-sm font-bold text-white">U</span>
        <span class="truncate text-sm font-semibold">{{ config('app.name') }}</span>
    </div>

    <nav class="flex-1 space-y-1 overflow-y-auto p-4 text-sm">
        @role('admin,guru')
            <x-menu-link :href="route('dashboard')" :active="request()->routeIs('dashboard')">
                <x-icon name="dashboard" /> Dasbor
            </x-menu-link>
        @endrole

        @role('admin,guru')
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

        @role('admin,guru')
            <x-menu-link :href="route('reports.index')" :active="request()->routeIs('reports.*')">
                <x-icon name="report" /> Rekap & Pelanggaran
            </x-menu-link>
        @endrole

        @role('siswa')
            <x-menu-link :href="route('student.dashboard')" :active="request()->routeIs('student.*')">
                <x-icon name="dashboard" /> Dasbor
            </x-menu-link>
        @endrole
    </nav>

    <div class="border-t border-line p-4 text-label text-secondary">
        <p>Masuk sebagai</p>
        <p class="mt-0.5 font-semibold text-primary">{{ $user?->name }}</p>
        <p>{{ $user?->role->label() }}@if ($user?->class_name) · {{ $user->class_name }}@endif</p>
    </div>
</aside>
