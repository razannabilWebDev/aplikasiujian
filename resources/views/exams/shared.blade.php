{{--
  "Salin Ujian" (PRD § 4H) — daftar ujian milik guru pengampu mapel yang
  sama, pintu satu-satunya untuk menyalin ujian rekan.

  Halaman ini sengaja BUKAN tiruan tabel Kelola Ujian:
  - kolom Token tidak ada — token rekan bukan urusan penyalin, salinan
    selalu dibuat dengan token baru;
  - satu-satunya aksi adalah Salin — edit/hapus ujian rekan tidak pernah
    tersedia dari mana pun (`ExamPolicy` tetap kepemilikan).
--}}@php
    use App\Enums\ExamStatus;

    $user = auth()->user();

    $statusOptions = [
        ExamStatus::Scheduled->value => 'Terjadwal',
        ExamStatus::Ongoing->value => 'Berlangsung',
        ExamStatus::Finished->value => 'Selesai',
    ];
@endphp

<x-layouts.app title="Salin Ujian"
               subtitle="Ujian milik guru pengampu mata pelajaran yang sama — salin untuk dipakai tanpa mengimpor soal lagi.">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-secondary">
            {{ $exams->total() }} ujian dari guru pengampu mapel yang sama.
        </p>
        <x-button :href="route('exams.index')" variant="secondary">
            <x-icon name="exam" /> Ujian Saya
        </x-button>
    </div>

    {{-- Filter: status efektif + kelas tujuan. Nilai dipertahankan lewat
         flash() di controller + helper old(). --}}
    <form method="GET" action="{{ route('exams.shared') }}" class="mb-6">
        <div class="grid gap-3 rounded-lg border border-line bg-neutral p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-[180px_180px_auto]">
            <div>
                <x-label name="status">Status</x-label>
                <select name="status" id="status"
                        class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm focus:border-brand">
                    <option value="">Semua status</option>
                    @foreach ($statusOptions as $value => $label)
                        <option value="{{ $value }}" @selected(old('status') === $value)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label name="class">Kelas</x-label>
                <select name="class" id="class"
                        class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm focus:border-brand">
                    <option value="">Semua kelas</option>
                    @foreach ($classLabels as $label)
                        <option value="{{ $label }}" @selected(old('class') === $label)>
                            {{ $label }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div class="flex items-end gap-2">
                <x-button type="submit" variant="secondary">
                    <x-icon name="filter" /> Filter
                </x-button>
                @if (old('status') || old('class'))
                    <x-button :href="route('exams.shared')" variant="ghost">Reset</x-button>
                @endif
            </div>
        </div>
    </form>

    <x-card :padded="false" class="overflow-hidden">
        @if ($exams->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                <x-icon name="copy" class="h-10 w-10 text-secondary/60" />
                <p class="font-medium">Belum ada ujian yang bisa disalin.</p>
                <p class="max-w-md text-sm text-secondary">
                    Daftar ini terisi otomatis setelah Admin menetapkan Anda sebagai guru
                    pengampu mata pelajaran yang juga diampu guru lain, dan guru tersebut
                    sudah membuat ujian.
                </p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                            <th class="py-3 pl-6 pr-4 font-semibold">Ujian</th>
                            <th class="py-3 pr-4 font-semibold">Jadwal</th>
                            <th class="py-3 pr-4 font-semibold">Durasi</th>
                            <th class="py-3 pr-4 font-semibold">Soal</th>
                            <th class="py-3 pr-4 font-semibold">Kelas</th>
                            <th class="py-3 pr-4 font-semibold">Status</th>
                            <th class="py-3 pr-6 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($exams as $exam)
                            @php
                                // Status dihitung dari jadwal (sumber kebenaran),
                                // bukan kolom `status` yang bisa basi.
                                $status = $exam->effectiveStatus();
                                $badge = match ($status) {
                                    ExamStatus::Ongoing => ['success', 'Berlangsung'],
                                    ExamStatus::Scheduled => ['info', 'Terjadwal'],
                                    ExamStatus::Finished => ['neutral', 'Selesai'],
                                };
                            @endphp
                            <tr class="align-top transition-colors hover:bg-muted/40">
                                <td class="py-3 pl-6 pr-4">
                                    <p class="font-medium">{{ $exam->title }}</p>
                                    <p class="mt-0.5 text-caption text-secondary">{{ $exam->subject?->name }}</p>
                                    {{-- Pemilik ditampilkan supaya jelas ujian ini
                                         bukan milik penonton — dan aksinya hanya
                                         Salin, bukan Ubah/Hapus. --}}
                                    <p class="mt-0.5 text-caption text-secondary">
                                        dari: {{ $exam->creator?->name ?? '—' }}
                                    </p>
                                    @if ($exam->description)
                                        <p class="mt-1 line-clamp-1 max-w-md text-caption text-secondary">
                                            {{ $exam->description }}
                                        </p>
                                    @endif
                                </td>
                                <td class="py-3 whitespace-nowrap pr-4 text-secondary">
                                    <span class="block">{{ $exam->start_time->format('d M Y H:i') }}</span>
                                    <span class="text-caption">→ {{ $exam->end_time->format('d M Y H:i') }}</span>
                                </td>
                                <td class="py-3 whitespace-nowrap pr-4">{{ $exam->duration_minutes }} mnt</td>
                                <td class="py-3 pr-4 text-secondary">{{ $exam->questions_count }}</td>
                                <td class="py-3 pr-4">
                                    <x-class-tags :labels="$exam->classTags->pluck('class_name')->all()" />
                                </td>
                                <td class="py-3 pr-4">
                                    <x-badge :variant="$badge[0]">
                                        <x-icon name="clock" class="h-3.5 w-3.5" /> {{ $badge[1] }}
                                    </x-badge>
                                </td>
                                <td class="py-3 pr-6">
                                    <div class="flex items-center justify-end gap-1">
                                        {{-- `duplicate` tetap diverifikasi policy
                                             (guru se-mapel / admin). Ujian tanpa
                                             soal ditolak server dengan pesan. --}}
                                        @can('duplicate', $exam)
                                            <form method="POST" action="{{ route('exams.duplicate', $exam) }}" class="inline">
                                                @csrf
                                                <button type="submit"
                                                        data-confirm="Salin ujian ini ke daftar Anda? Salinan berisi paket soal yang sama dengan jadwal dan token baru."
                                                        class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-muted hover:text-primary"
                                                        aria-label="Salin ujian">
                                                    <x-icon name="copy" class="h-4 w-4" />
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
                {{ $exams->links() }}
            </div>
        @endif
    </x-card>

    <p class="mt-4 text-caption text-secondary">
        Menekan Salin membuat ujian baru milik Anda dengan paket soal yang sama — jadwal dan
        token PIN diatur ulang di halaman edit. Hak mengubah ujian asal tetap milik pembuatnya.
    </p>
</x-layouts.app>
