{{--
  Kelola Pengguna (PRD § 2H) — DESIGN_SYSTEM.md § 7 (stat), § 14 (tabel),
  § 18 (badge).

  Halaman ini khusus Admin (route middleware `role:admin` + UserPolicy).
  Guru & Siswa tidak pernah melihatnya, termasuk di sidebar.

  "Hapus" di sini berarti MENONAKTIFKAN. Tombolnya sengaja tidak memakai
  ikon tempat sampah: aksi itu tidak memusnahkan data, dan ikon hapus akan
  menjanjikan sesuatu yang tidak terjadi. Akun nonaktif tetap tampil di
  tabel dengan badge merah supaya admin bisa mengaktifkannya kembali.
--}}
@php
    use App\Enums\UserRole;

    $roleLabels = [
        UserRole::Admin->value => 'Administrator',
        UserRole::Guru->value => 'Guru',
        UserRole::Siswa->value => 'Siswa',
    ];

    $roleBadges = [
        UserRole::Admin->value => 'primary',
        UserRole::Guru->value => 'info',
        UserRole::Siswa->value => 'neutral',
    ];

    $hasFilter = old('q') || old('role') || old('status');
@endphp

<x-layouts.app title="Kelola Pengguna"
               subtitle="Tambah, ubah, reset kata sandi, atau nonaktifkan akun.">
    <div class="grid gap-6 sm:grid-cols-2 xl:grid-cols-4">
        <x-stat label="Total Pengguna" :value="$summary['total']" icon="users" />
        <x-stat label="Administrator" :value="$summary['admin']" tone="info" icon="user" />
        <x-stat label="Guru" :value="$summary['guru']" tone="success" icon="user" />
        <x-stat label="Siswa" :value="$summary['siswa']" tone="brand" icon="user" />
    </div>

    <div class="mb-6 mt-8 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-secondary">
            {{ $users->total() }} pengguna ditemukan.
        </p>
        <x-button :href="route('users.create')">
            <x-icon name="plus" /> Tambah Pengguna
        </x-button>
    </div>

    {{-- Filter: pencarian (nama/NIS), peran, dan status. Nilai dipertahankan
         lewat flash() di controller + helper old(). --}}
    <form method="GET" action="{{ route('users.index') }}" class="mb-6">
        <div class="grid gap-3 rounded-lg border border-line bg-neutral p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-[1fr_180px_160px_auto]">
            <div>
                <x-label name="q">Cari</x-label>
                <x-input name="q" type="search" placeholder="Nama atau NIS/NIP"
                         :value="old('q')" />
            </div>

            <div>
                <x-label name="role">Peran</x-label>
                <select name="role" id="role"
                        class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm focus:border-brand">
                    <option value="">Semua peran</option>
                    @foreach ($roleLabels as $value => $label)
                        <option value="{{ $value }}" @selected(old('role') === $value)>{{ $label }}</option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label name="status">Status</x-label>
                <select name="status" id="status"
                        class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm focus:border-brand">
                    <option value="">Semua status</option>
                    <option value="aktif" @selected(old('status') === 'aktif')>Aktif</option>
                    <option value="nonaktif" @selected(old('status') === 'nonaktif')>Nonaktif</option>
                </select>
            </div>

            <div class="flex items-end gap-2">
                <x-button type="submit" variant="secondary">
                    <x-icon name="filter" /> Filter
                </x-button>
                @if ($hasFilter)
                    <x-button :href="route('users.index')" variant="ghost">Reset</x-button>
                @endif
            </div>
        </div>
    </form>

    <x-card :padded="false" class="overflow-hidden">
        @if ($users->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                <x-icon name="users" class="h-10 w-10 text-secondary/60" />
                <p class="font-medium">Belum ada pengguna yang cocok.</p>
                <p class="max-w-sm text-sm text-secondary">
                    Ubah filter, atau tambahkan pengguna baru lewat tombol
                    <span class="font-medium text-primary">Tambah Pengguna</span> di atas.
                </p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                            <th class="py-3 pl-6 pr-4 font-semibold">Nama</th>
                            <th class="py-3 pr-4 font-semibold">Peran</th>
                            <th class="py-3 pr-4 font-semibold">Kelas</th>
                            <th class="py-3 pr-4 font-semibold">Email</th>
                            <th class="py-3 pr-4 font-semibold">Status</th>
                            <th class="py-3 pr-6 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($users as $user)
                            <tr class="align-top transition-colors hover:bg-muted/40">
                                <td class="py-3 pl-6 pr-4">
                                    <p class="font-medium">{{ $user->name }}</p>
                                    <p class="mt-0.5 text-caption text-secondary">
                                        NIS/NIP: <span class="tabular-nums">{{ $user->username }}</span>
                                    </p>
                                </td>
                                <td class="py-3 pr-4">
                                    <x-badge :variant="$roleBadges[$user->role->value] ?? 'neutral'">
                                        {{ $user->role->label() }}
                                    </x-badge>
                                </td>
                                <td class="py-3 pr-4 text-secondary">{{ $user->class_name ?? '—' }}</td>
                                <td class="py-3 pr-4 text-secondary">{{ $user->email ?? '—' }}</td>
                                <td class="py-3 pr-4">
                                    <div class="flex flex-col items-start gap-1">
                                        @if ($user->isActive())
                                            <x-badge variant="success">Aktif</x-badge>
                                        @else
                                            <x-badge variant="danger">Nonaktif</x-badge>
                                        @endif

                                        {{--
                                          Penanda "kata sandi belum diganti
                                          sendiri" (tasklist 8.6). Amber =
                                          perhatian, bukan merah: akunnya
                                          tidak bermasalah, hanya menunggu
                                          satu langkah. Teksnya ikut
                                          ditulis supaya maknanya tidak
                                          hanya lewat warna (§ 24).
                                        --}}
                                        @if ($user->mustChangePassword())
                                            <x-badge variant="warning">Belum ganti sandi</x-badge>
                                        @endif
                                    </div>
                                </td>
                                <td class="py-3 pr-6">
                                    <div class="flex items-center justify-end gap-1">
                                        @can('update', $user)
                                            <a href="{{ route('users.edit', $user) }}"
                                               class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-muted hover:text-primary"
                                               aria-label="Ubah pengguna">
                                                <x-icon name="edit" class="h-4 w-4" />
                                            </a>
                                        @endcan

                                        @can('resetPassword', $user)
                                            <a href="{{ route('users.password.edit', $user) }}"
                                               class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-muted hover:text-primary"
                                               aria-label="Reset kata sandi">
                                                <x-icon name="lock" class="h-4 w-4" />
                                            </a>
                                        @endcan

                                        @if ($user->isActive())
                                            @can('deactivate', $user)
                                                <form method="POST" action="{{ route('users.deactivate', $user) }}" class="inline">
                                                    @csrf
                                                    @method('PUT')
                                                    <button type="submit"
                                                            data-confirm="Nonaktifkan akun {{ $user->name }}? Riwayat nilai & pelanggarannya tetap tersimpan, hanya login yang diblokir."
                                                            class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-danger/10 hover:text-danger"
                                                            aria-label="Nonaktifkan pengguna">
                                                        <x-icon name="close" class="h-4 w-4" />
                                                    </button>
                                                </form>
                                            @endcan
                                        @else
                                            @can('activate', $user)
                                                <form method="POST" action="{{ route('users.activate', $user) }}" class="inline">
                                                    @csrf
                                                    @method('PUT')
                                                    <button type="submit"
                                                            class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-success/10 hover:text-success"
                                                            aria-label="Aktifkan pengguna">
                                                        <x-icon name="success" class="h-4 w-4" />
                                                    </button>
                                                </form>
                                            @endcan
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-line px-6 py-4">
                {{ $users->links() }}
            </div>
        @endif
    </x-card>
</x-layouts.app>
