@php
    $editing = ($question ?? null) !== null;
    $points = old('default_points', $editing ? $question->default_points : 10);
    $uid = static fn (string $name): string => 'q'.($question?->id ?? 'new').'-'.$name;
@endphp

<div class="space-y-5">
    <div>
        <x-label :name="$uid('default_points')" required>Poin per Soal</x-label>
        <input type="number" name="default_points" id="{{ $uid('default_points') }}"
               min="1" max="100" value="{{ $points }}"
               class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm transition-colors focus:border-brand @error('default_points') border-danger @enderror">
        @error('default_points')
            <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
        @enderror
        <p class="mt-1 text-caption text-secondary">Total nilai ujian = jumlah poin seluruh soal.</p>
    </div>

    <div>
        <x-label :name="$uid('image')">Gambar Soal (opsional)</x-label>
        <input type="file" name="image" id="{{ $uid('image') }}" data-image-input
               accept="image/jpeg,image/png,image/webp"
               class="block w-full rounded-md border border-line bg-neutral px-3 py-2 text-sm text-secondary file:mr-3 file:rounded-md file:border-0 file:bg-brand/10 file:px-3 file:py-1.5 file:text-label file:font-medium file:text-brand-ink transition-colors focus:border-brand">
        @error('image')
            <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
        @enderror
        <p class="mt-1 text-caption text-secondary">JPG/PNG/WebP, maksimal 2 MB.</p>

        @if ($editing && $question->imageUrl())
            <img data-image-current src="{{ $question->imageUrl() }}" alt="Gambar soal saat ini"
                 class="mt-3 max-h-40 rounded-md border border-line object-contain">
        @endif
        <img data-image-preview alt="Pratinjau gambar baru" hidden
             class="mt-3 max-h-40 rounded-md border border-line object-contain">
    </div>
</div>
