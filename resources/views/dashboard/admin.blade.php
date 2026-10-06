@php
    $user = auth()->user();
@endphp

<x-layouts.app title="Dasbor Admin"
               subtitle="Ringkasan pengguna, mata pelajaran, dan ujian sistem.">
    <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Total Pengguna" :value="$userCount" icon="users" />
        <x-stat label="Mata Pelajaran" :value="$subjectCount" tone="info" icon="subject" />
        <x-stat label="Ujian Berjalan" :value="$ongoingExamCount" tone="success" icon="exam" />
        <x-stat label="Pelanggaran Tercatat" :value="$violationCount" tone="danger" icon="monitoring" />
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
                    <dd><x-badge variant="info">{{ $user->role->label() }}</x-badge></dd>
                </div>
            </dl>
        </x-card>
    </div>
</x-layouts.app>
