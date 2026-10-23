@php
    use App\Enums\QuestionType;

    $editing = ($question ?? null) !== null;
    $inline = $inline ?? false;

    // ID unik per soal: form inline bisa terbuka bersamaan untuk banyak
    // soal dalam satu halaman, jadi `id="type"` yang sama tidak boleh
    // dipakai dua kali. Prefix hanya memengaruhi atribut `id`/`for`;
    // nama field tetap sama supaya validasi & service tidak berubah.
    $uid = static fn (string $name): string => 'q'.($question?->id ?? 'new').'-'.$name;

    $typeValue = old('type', $editing ? $question->type->value : QuestionType::MultipleChoice->value);
    $subjectId = (int) old('subject_id', $editing ? $question->subject_id : null);
@endphp

<div class="space-y-5">
    @if ($inline)
        {{-- Mapel terkunci di form cepat: soal dikelompokkan per mapel,
             jadi memindahkannya dari sini akan memindahkan kartu ke panel
             lain di tengah proses edit. --}}
        <div>
            <x-label>Mata Pelajaran</x-label>
            <p class="flex h-11 items-center rounded-md border border-line bg-muted/40 px-3 text-sm text-secondary">
                {{ $question->subject?->name }}
            </p>
            <input type="hidden" name="subject_id" value="{{ $question->subject_id }}">
            <p class="mt-1 text-caption text-secondary">
                Mapel terkunci di form cepat. Pindah mapel lewat
                <a href="{{ route('questions.edit', $question) }}"
                   class="font-medium text-brand-ink underline underline-offset-2">halaman ubah penuh</a>.
            </p>
        </div>
    @else
        <div>
            <x-label :name="$uid('subject_id')" required>Mata Pelajaran</x-label>
            <select name="subject_id" id="{{ $uid('subject_id') }}" required
                    class="h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand @error('subject_id') border-danger @else border-line @enderror">
                <option value="">— Pilih mata pelajaran —</option>
                @foreach ($subjects as $subject)
                    <option value="{{ $subject->id }}" @selected($subjectId === $subject->id)>
                        {{ $subject->name }}
                    </option>
                @endforeach
            </select>
            @error('subject_id')
                <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
            @enderror
        </div>
    @endif

    <div class="grid gap-4 sm:grid-cols-2">
        <div>
            <x-label :name="$uid('type')" required>Jenis Soal</x-label>
            <select name="type" id="{{ $uid('type') }}" data-type-select required
                    class="h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand @error('type') border-danger @else border-line @enderror">
                @foreach (QuestionType::cases() as $type)
                    <option value="{{ $type->value }}" @selected($typeValue === $type->value)>
                        {{ $type->label() }}
                    </option>
                @endforeach
            </select>
            @error('type')
                <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
            @enderror
        </div>

        <div>
            <x-label :name="$uid('category')">Kategori (Bab / Materi)</x-label>
            <input type="text" name="category" id="{{ $uid('category') }}"
                   maxlength="80"
                   placeholder="mis. Bilangan Bulat"
                   value="{{ old('category', $editing ? $question->category : '') }}"
                   class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm transition-colors focus:border-brand">
            @error('category')
                <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
            @enderror
        </div>
    </div>

    {{-- Penandaan kelas (PRD § 2D). Nol kelas = berlaku untuk semua kelas,
         jadi field ini tidak wajib. --}}
    <div>
        <x-class-picker :labels="$classLabels"
                        :selected="$selectedClasses"
                        :id="$uid('new_classes')" />
    </div>

    {{-- Editor rich-text (toolbar di-render oleh JS). Tanpa JS, textarea di
         bawah tetap bisa diisi manual. --}}
    <div>
        <x-label required>Teks Soal</x-label>
        <div data-rte class="overflow-hidden rounded-md border border-line bg-neutral">
            <div data-rte-editor contenteditable="true"
                 class="min-h-32 px-3 py-2 text-sm leading-relaxed outline-none"
                 hidden></div>
        </div>
        <textarea name="text" id="{{ $uid('question-text-input') }}"
                  maxlength="5000"
                  class="mt-2 h-40 w-full rounded-md border border-line bg-neutral px-3 py-2 text-sm transition-colors focus:border-brand @error('text') border-danger @enderror">{{ old('text', $editing ? $question->text : '') }}</textarea>
        @error('text')
            <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
        @enderror
        <p class="mt-1 text-caption text-secondary">
            Format tebal/miring tersedia melalui toolbar. Konten dibersihkan otomatis sebelum disimpan.
        </p>
    </div>
</div>
