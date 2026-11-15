{{--
  Form tambah/ubah mata pelajaran (tasklist 8.5) — DESIGN_SYSTEM.md § 15
  (kartu), § 17 (input).

  Dua mode berbagi satu view: `$subject` null = tambah, terisi = ubah.

  Kolom kode diberi `autocapitalize="characters"` + `style="text-transform:uppercase"`.
  Ituidian tampilan saja — normalisasi KE HURUF BESAR yang sesungguhnya terjadi di
  `SubjectCode::normalize()` (dipanggil Form Request + `SubjectService`), jadi
  kiriman yang-direkayasa lewat Inspect Element tetap dinormalisasi server dan
  `unique('subjects','code')` tidak bisa ditipu dengan huruf kecil.

  Kartu "Guru Pengampu" (PRD § 4H): hanya mode UBAH yang menampilkannya —
  mapel baru belum punya id untuk pivot, dan admin bisa menetapkan pengampu
  tepat setelah mapel tersimpan.
--}}
@php
    $editing = isset($subject) && $subject !== null;
    $name = old('name', $editing ? $subject->name : '');
    $code = old('code', $editing ? $subject->code : '');
    $description = old('description', $editing ? $subject->description : '');
@endphp

<x-layouts.app :title="$editing ? 'Ubah Mata Pelajaran' : 'Tambah Mata Pelajaran'"
               :subtitle="$editing
                   ? 'Perbarui nama, kode, atau deskripsi mata pelajaran ini.'
                   : 'Buat mata pelajaran baru untuk dipakai di Bank Soal dan Kelola Ujian.'">
    <form method="POST"
          action="{{ $editing ? route('subjects.update', $subject) : route('subjects.store') }}"
          class="max-w-3xl">
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <x-card title="Detail Mata Pelajaran">
            <div class="space-y-5">
                <div class="grid gap-4 sm:grid-cols-[1fr_160px]">
                    <x-input name="name" label="Nama Mata Pelajaran" :value="$name" required
                             :error="$errors->first('name')"
                             hint="Muncul di dropdown Bank Soal, Kelola Ujian, dan daftar nilai." />

                    <x-input name="code" label="Kode" :value="$code" required
                             input-class="uppercase tabular-nums"
                             maxlength="20"
                             autocomplete="off"
                             autocapitalize="characters"
                             :error="$errors->first('code')"
                             hint="Huruf besar, mis. MTK." />
                </div>

                <div>
                    <x-label name="description">Deskripsi (opsional)</x-label>
                    <textarea name="description" id="description" rows="3" maxlength="1000"
                              placeholder="Catatan singkat tentang mata pelajaran ini…"
                              class="w-full rounded-md border bg-neutral px-3 py-2 text-sm transition-colors focus:border-brand @error('description') border-danger @else border-line @enderror">{{ $description }}</textarea>
                    @error('description')
                        <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                    @else
                        <p class="mt-1.5 text-caption text-secondary">
                            Boleh dikosongkan — tidak dipakai di perhitungan nilai.
                        </p>
                    @enderror
                </div>
            </div>
        </x-card>

        @if ($editing)
            <x-card title="Pemakaian" class="mt-6">
                <dl class="grid gap-3 text-sm sm:grid-cols-2">
                    <div>
                        <dt class="text-caption font-medium uppercase tracking-wider text-secondary">Soal</dt>
                        <dd class="mt-1 font-medium">{{ $subject->questions()->count() }}</dd>
                    </div>
                    <div>
                        <dt class="text-caption font-medium uppercase tracking-wider text-secondary">Ujian</dt>
                        <dd class="mt-1 font-medium">{{ $subject->exams()->count() }}</dd>
                    </div>
                </dl>
                <p class="mt-4 text-caption text-secondary">
                    Mengubah nama atau kode tidak memengaruhi soal/ujian yang sudah memakai
                    mata pelajaran ini — keduanya tetap terhubung lewat id.
                </p>
            </x-card>
        @endif

        @if ($editing)
            {{-- Guru pengampu (PRD § 4H). Checkbox bergaya persis
                 class-picker (§ 17): label menonjol saat dicentang
                 (has-checked), pilihan tidak bergantung warna saja. --}}
            <x-card title="Guru Pengampu" class="mt-6">
                @if ($teachers->isEmpty())
                    <p class="rounded-md bg-warning/10 px-3 py-2 text-sm text-warning">
                        Belum ada akun guru aktif. Tambahkan guru terlebih dulu di
                        Manajemen Pengguna.
                    </p>
                @else
                    <div class="flex flex-wrap gap-2">
                        @foreach ($teachers as $teacher)
                            <label class="flex cursor-pointer items-center gap-2 rounded-md border border-line bg-neutral px-3 py-2 text-sm transition-colors hover:bg-muted/60 has-checked:border-brand has-checked:bg-brand/5">
                                <input type="checkbox"
                                       name="teacher_ids[]"
                                       value="{{ $teacher->id }}"
                                       class="h-4 w-4 shrink-0 accent-brand"
                                       @checked(in_array($teacher->id, $assignedTeacherIds, true))>
                                <span>{{ $teacher->name }}</span>
                            </label>
                        @endforeach
                    </div>
                @endif
                <p class="mt-4 text-caption text-secondary">
                    Guru pengampu dapat memakai soal mapel ini di ujiannya dan menyalin ujian
                    guru se-mapel lain. Hak mengubah soal/ujian rekan tetap milik pembuatnya.
                </p>
                @error('teacher_ids')
                    <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                @enderror
            </x-card>
        @endif

        <div class="mt-6 flex flex-wrap gap-3">
            <x-button type="submit" data-loading-label="Menyimpan…">{{ $editing ? 'Simpan Perubahan' : 'Simpan Mata Pelajaran' }}</x-button>
            <x-button :href="route('subjects.index')" variant="secondary">Batal</x-button>
        </div>
    </form>
</x-layouts.app>