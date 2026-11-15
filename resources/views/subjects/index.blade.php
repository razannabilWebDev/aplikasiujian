{{--
  Kelola Mata Pelajaran (tasklist 8.5) — DESIGN_SYSTEM.md § 7 (stat),
  § 14 (tabel), § 18 (badge), § 8 (form).

  Halaman ini khusus Admin (route middleware `role:admin` + SubjectPolicy).

  Kolom "Pakai" sengaja menampilkan jumlah soal & ujian per mapel: itulah
  alasan tombol hapus tidak muncul, jadi batasannya terlihat, bukan hanya
  terasa sebagai tombol yang hilang.

  Menghapus mapel TIDAK berarti menonaktifkannya. Mapel terpakai sama sekali
  tidak boleh dihapus (soal & ujian menunjuk `subject_id`), dan mapel belum
  terpakai tidak punya data yang perlu dilindungi — jadi tidak ada status,
  bukan juga migrasi. Detailnya di sub-tahap 8.5 pada `tasklist.md`.
--}}
@php
    $hasFilter = (bool) old('q');
@endphp

<x-layouts.app title="Mata Pelajaran"
               subtitle="Daftar mata pelajaran yang dipakai Bank Soal dan Kelola Ujian.">
    <div class="grid gap-6 sm:grid-cols-2">
        <x-stat label="Total Mata Pelajaran" :value="$summary['total']" icon="subject" />
        <x-stat label="Sudah Dipakai" :value="$summary['used']" tone="info" icon="question" />
    </div>

    <div class="mb-6 mt-8 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-secondary">
            {{ $subjects->total() }} mata pelajaran ditemukan.
        </p>
        <x-button :href="route('subjects.create')">
            <x-icon name="plus" /> Tambah Mata Pelajaran
        </x-button>
    </div>

    {{-- Filter: pencarian nama/kode. Nilai dipertahankan lewat flash() di
         controller + helper old(). --}}
    <form method="GET" action="{{ route('subjects.index') }}" class="mb-6">
        <div class="grid gap-3 rounded-lg border border-line bg-neutral p-4 shadow-sm sm:grid-cols-[1fr_auto]">
            <div>
                <x-label name="q">Cari</x-label>
                <x-input name="q" type="search" placeholder="Nama atau kode mapel"
                         :value="old('q')" />
            </div>

            <div class="flex items-end gap-2">
                <x-button type="submit" variant="secondary">
                    <x-icon name="filter" /> Filter
                </x-button>
                @if ($hasFilter)
                    <x-button :href="route('subjects.index')" variant="ghost">Reset</x-button>
                @endif
            </div>
        </div>
    </form>

    <x-card :padded="false" class="overflow-hidden">
        @if ($subjects->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                <x-icon name="subject" class="h-10 w-10 text-secondary/60" />
                <p class="font-medium">Belum ada mata pelajaran yang cocok.</p>
                <p class="max-w-sm text-sm text-secondary">
                    Ubah pencarian, atau tambahkan mata pelajaran baru lewat tombol
                    <span class="font-medium text-primary">Tambah Mata Pelajaran</span> di atas.
                </p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                            <th class="py-3 pl-6 pr-4 font-semibold">Mata Pelajaran</th>
                            <th class="py-3 pr-4 font-semibold">Kode</th>
                            <th class="py-3 pr-4 font-semibold">Deskripsi</th>
                            <th class="py-3 pr-4 font-semibold">Pakai</th>
                            <th class="py-3 pr-4 font-semibold">Pengampu</th>
                            <th class="py-3 pr-6 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($subjects as $subject)
                            <tr class="align-top transition-colors hover:bg-muted/40">
                                <td class="py-3 pl-6 pr-4 font-medium">{{ $subject->name }}</td>
                                <td class="py-3 pr-4">
                                    <code class="rounded-md bg-muted px-2 py-1 text-label font-semibold tracking-wider text-brand-ink">
                                        {{ $subject->code }}
                                    </code>
                                </td>
                                <td class="py-3 pr-4 text-secondary">
                                    {{ $subject->description ?? '—' }}
                                </td>
                                <td class="py-3 pr-4">
                                    <div class="flex flex-wrap items-center gap-1.5">
                                        <x-badge variant="neutral">
                                            {{ $subject->questions_count }} soal
                                        </x-badge>
                                        <x-badge variant="neutral">
                                            {{ $subject->exams_count }} ujian
                                        </x-badge>
                                    </div>
                                </td>
                                {{-- Guru pengampu (PRD § 4H). Nol = belum ada
                                     penetapan; guru mana pun belum bisa salin
                                     ujian se-mapel milik mapel ini. --}}
                                <td class="py-3 pr-4">
                                    <x-badge :variant="$subject->teachers_count > 0 ? 'info' : 'neutral'">
                                        {{ $subject->teachers_count }} guru
                                    </x-badge>
                                </td>
                                <td class="py-3 pr-6">
                                    <div class="flex items-center justify-end gap-1">
                                        @can('update', $subject)
                                            <a href="{{ route('subjects.edit', $subject) }}"
                                               class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-muted hover:text-primary"
                                               aria-label="Ubah mata pelajaran">
                                                <x-icon name="edit" class="h-4 w-4" />
                                            </a>
                                        @endcan

                                        {{--
                                            `data-subject-delete` adalah hook
                                            test, bukan gaya: URL hapus
                                            `/subjects/1` berawalan sama dengan
                                            tautan ubah `/subjects/1/edit`, jadi
                                            `assertDontSee(url)` tidak bisa
                                            membedakan keduanya.
                                        --}}
                                        @can('delete', $subject)
                                            <form method="POST" action="{{ route('subjects.destroy', $subject) }}"
                                                  class="inline"
                                                  data-subject-delete="{{ $subject->id }}">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit"
                                                        data-confirm="Hapus mata pelajaran {{ $subject->name }}? Mapel ini belum dipakai soal maupun ujian."
                                                        class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-danger/10 hover:text-danger"
                                                        aria-label="Hapus mata pelajaran">
                                                    <x-icon name="trash" class="h-4 w-4" />
                                                </button>
                                            </form>
                                        @endcan
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-line px-6 py-4">
                {{ $subjects->links() }}
            </div>
        @endif
    </x-card>

    <p class="mt-4 text-caption text-secondary">
        Mata pelajaran yang sudah dipakai soal atau ujian tidak dapat dihapus — hapus
        soal/ujiannya dulu, atau biarkan tetap ada agar riwayat nilai tetap utuh.
    </p>
</x-layouts.app>