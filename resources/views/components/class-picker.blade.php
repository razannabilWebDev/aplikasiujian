@props([
    'labels' => [],
    'selected' => [],
    'locked' => false,
    'id' => 'new_classes',
])

@php
    /*
    | Pilihan penandaan kelas (PRD § 2D) — dipakai bersama oleh form Bank Soal
    | dan form Ujian supaya keduanya tidak berbeda perilaku.
    |
    | Dua sumber input, sengaja dipisah:
    |   - `class_names[]` checkbox untuk label yang sudah dikenal
    |   - `new_classes`   teks bebas (dipisah koma) untuk label baru
    | Keduanya digabung server-side di ClassTagService::rawLabels(). Kalau
    | hanya checkbox yang diproses, kelas yang baru diketik guru hilang begitu
    | form disubmit.
    |
    | Kolom KELAS di database sengaja bukan FK ke tabel master: label kelas
    | dipakai bebas ("X-A", "XI IPA 1", "10") dan harus sebanding dengan
    | `users.class_name` yang juga bebas ketik.
    |
    | DESIGN_SYSTEM.md § 17/§ 24: label selalu terlihat, gaya mengikuti
    | komponen input yang sudah ada, dan pilihan tidak pernah bergantung
    | warna saja.
    */
    use App\Support\ClassLabel;

    $knownLabels = ClassLabel::normalizeMany($labels);

    // Setelah validasi gagal, tampilkan kembali apa yang benar-benar guru
    // kirim — bukan isi tersimpan di database — supaya kelas yang barusan
    // dicentang tidak hilang begitu halaman dimuat ulang.
    $submitted = old('class_names');
    $checkedLabels = $submitted !== null
        ? ClassLabel::normalizeMany($submitted)
        : ClassLabel::normalizeMany($selected);

    // Label yang dicentang tapi tidak ada di daftar checkbox (mis. guru
    // mengetik kelas baru lalu validasi gagal) tetap ikut ditampilkan
    // sebagai badge agar tidak hilang tanpa jejak.
    $extraChecked = array_values(array_diff($checkedLabels, $knownLabels));

    $typed = old('new_classes', '');
@endphp

<div {{ $attributes->class('w-full') }}>
    <label class="mb-1.5 block text-label font-medium text-secondary">
        Kelas Tujuan
    </label>

    @if ($locked)
        {{-- Mode baca: form tidak mengirim field kelas sama sekali. --}}
        <div class="flex flex-wrap items-center gap-2 rounded-md border border-line bg-muted/40 px-3 py-2.5">
            @forelse ($checkedLabels as $label)
                <x-badge variant="info">{{ $label }}</x-badge>
            @empty
                <span class="text-sm text-secondary">{{ ClassLabel::EMPTY_HINT }}</span>
            @endforelse
        </div>
        <p class="mt-1.5 text-caption text-secondary">
            Kelas tujuan terkunci karena ujian sudah berjalan.
        </p>
    @else
        @if ($knownLabels !== [])
            <div class="flex flex-wrap gap-2">
                @foreach ($knownLabels as $label)
                    <label class="flex cursor-pointer items-center gap-2 rounded-md border border-line bg-neutral px-3 py-2 text-sm transition-colors hover:bg-muted/60 has-checked:border-brand has-checked:bg-brand/5">
                        <input type="checkbox"
                               name="class_names[]"
                               value="{{ $label }}"
                               class="h-4 w-4 shrink-0 accent-brand"
                               @checked(in_array($label, $checkedLabels, true))>
                        <span>{{ $label }}</span>
                    </label>
                @endforeach
            </div>
        @endif

        {{-- Label yang dicentang tapi tidak ada di daftar atas (diketik guru
             pada submit sebelumnya lalu validasi gagal) tetap ditampilkan. --}}
        @foreach ($extraChecked as $label)
            <input type="hidden" name="class_names[]" value="{{ $label }}">
        @endforeach

        <div class="{{ $knownLabels !== [] ? 'mt-3' : '' }}">
            <input type="text"
                   name="new_classes"
                   id="{{ $id }}"
                   maxlength="255"
                   placeholder="{{ $knownLabels !== [] ? 'Tambah kelas lain, pisahkan koma…' : 'mis. X-A, X-B' }}"
                   value="{{ $typed }}"
                   class="h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand @error('class_names') border-danger @else border-line @enderror">
            @error('class_names')
                <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
            @enderror
            @error('new_classes')
                <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
            @enderror
        </div>

        <p class="mt-1.5 text-caption text-secondary">
            @if ($checkedLabels === [])
                Belum ada kelas dipilih — berlaku untuk semua kelas.
            @else
                Dipilih: {{ implode(', ', $checkedLabels) }}.
            @endif
            Kosongkan semua pilihan bila berlaku untuk semua kelas.
        </p>
    @endif
</div>