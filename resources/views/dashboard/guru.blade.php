@php
    $user = auth()->user();
@endphp

<x-layouts.app title="Dasbor Guru"
               subtitle="Kelola bank soal dan ujian milik Anda sendiri.">
    <x-alert variant="info" title="Cakupan akses">
        Sebagai Guru, Anda hanya dapat melihat dan mengubah soal serta ujian
        yang Anda buat sendiri.
    </x-alert>

    <div class="mt-6 grid gap-6 sm:grid-cols-3">
        <x-stat label="Soal Milik Saya" :value="$questionCount" hint="Termasuk yang diimpor dari Word" />
        <x-stat label="Total Ujian" :value="$examCount" tone="info" />
        <x-stat label="Rata-rata Nilai" value="—" hint="Tersedia pada Fase 3 (PRD)" tone="success" />
    </div>

    <div class="mt-8 grid gap-6 lg:grid-cols-2">
        <x-card title="Mulai Menulis">
            <div class="flex flex-wrap gap-3">
                <x-button :href="route('questions.index')">Tambah Soal</x-button>
                <x-button :href="route('exams.index')" variant="secondary">Buat Ujian</x-button>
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
                    <dt class="text-secondary">Mata Pelajaran</dt>
                    <dd class="font-medium">{{ $user->questions()->with('subject')->get()
                        ->pluck('subject.name')->filter()->unique()->join(', ') ?: 'Belum diatur' }}</dd>
                </div>
            </dl>
        </x-card>
    </div>
</x-layouts.app>
