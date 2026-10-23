@php
    $editing = ($question ?? null) !== null;
    $options = old('options', $editing && is_array($question->options_json) ? $question->options_json : []);
    $correct = old('correct_answer', $editing ? $question->correct_answer : 'A');
    $labels = ['A', 'B', 'C', 'D', 'E'];
    // Baris opsi yang muncul: isi lama saat validasi gagal, isi tersimpan
    // saat edit, atau A–D untuk soal baru.
    $showLetters = old('options')
        ? array_keys(array_filter(old('options'), fn ($value) => filled((string) $value)))
        : (array) array_keys($options ?: ['A' => null, 'B' => null, 'C' => null, 'D' => null]);
@endphp

<div class="space-y-3">
    @foreach ($labels as $letter)
        <div data-option-row="{{ $letter }}"
             class="flex items-start gap-3 rounded-md border border-line bg-neutral p-3"
             @unless (in_array($letter, $showLetters, true)) hidden @endunless>
            <span class="mt-2.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-brand/10 text-label font-bold text-brand-ink"
                  aria-hidden="true">{{ $letter }}</span>
            <div class="flex-1">
                <input type="text"
                       name="options[{{ $letter }}]"
                       placeholder="Teks opsi {{ $letter }}…"
                       maxlength="500"
                       value="{{ old("options.{$letter}", $options[$letter] ?? '') }}"
                       class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm transition-colors focus:border-brand @error("options.{$letter}") border-danger @enderror">
                @error("options.{$letter}")
                    <p class="mt-1 text-caption text-danger">{{ $message }}</p>
                @enderror
            </div>
            <label class="mt-2.5 flex shrink-0 cursor-pointer items-center gap-1.5 text-sm text-secondary"
                   title="Jadikan kunci jawaban">
                <input type="radio" name="correct_answer" value="{{ $letter }}"
                       class="h-4 w-4 accent-brand"
                       @checked($correct === $letter)>
                Kunci
            </label>
            <button type="button"
                    data-option-remove="{{ $letter }}"
                    class="mt-2.5 flex h-7 w-7 shrink-0 items-center justify-center rounded-md text-secondary transition-colors hover:bg-danger/10 hover:text-danger"
                    aria-label="Hapus opsi {{ $letter }}">
                <x-icon name="close" class="h-4 w-4" />
            </button>
        </div>
    @endforeach

    @error('options')
        <p class="text-caption text-danger">{{ $message }}</p>
    @enderror
    @error('correct_answer')
        <p class="text-caption text-danger">{{ $message }}</p>
    @enderror

    <div class="pt-1">
        <x-button type="button" variant="secondary" data-option-add>
            <x-icon name="plus" class="h-4 w-4" /> Tambah Opsi
        </x-button>
    </div>
</div>
