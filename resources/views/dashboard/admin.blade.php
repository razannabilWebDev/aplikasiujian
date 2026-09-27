@php
    $user = auth()->user();
@endphp

<x-layouts.app title="Dasbor Admin"
               subtitle="Ringkasan pengguna, mata pelajaran, dan ujian sistem.">
    <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Total Pengguna" value="0" hint="Diisi pada Fase 4 (PRD)" />
        <x-stat label="Mata Pelajaran" value="0" hint="Aktif terdaftar" tone="tertiary" />
        <x-stat label="Ujian Berjalan" value="0" tone="success" />
        <x-stat label="Pelanggaran Tercatat" value="0" tone="danger" />
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <x-card title="Akses Cepat">
            <div class="flex flex-wrap gap-3">
                <x-button :href="route('users.index')">Kelola Pengguna</x-button>
                <x-button :href="route('subjects.index')" variant="secondary">Mata Pelajaran</x-button>
                <x-button :href="route('exams.index')" variant="secondary">Kelola Ujian</x-button>
            </div>
        </x-card>

        <x-card title="Akun Anda">
            <dl class="space-y-3 text-sm">
                <div class="flex justify-between">
                    <dt class="text-secondary">Nama</dt>
                    <dd class="font-medium">{{ $user->name }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-secondary">Username</dt>
                    <dd class="font-medium">{{ $user->username }}</dd>
                </div>
                <div class="flex justify-between">
                    <dt class="text-secondary">Peran</dt>
                    <dd><x-badge variant="tertiary">{{ $user->role->label() }}</x-badge></dd>
                </div>
            </dl>
        </x-card>
    </div>
</x-layouts.app>
