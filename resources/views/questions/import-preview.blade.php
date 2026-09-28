@php
    use App\Enums\QuestionType;

    $labels = ['A', 'B', 'C', 'D', 'E'];
    $total = count($rows);
    $rawKeys = array_values(array_filter(
        array_map(static fn (array $row): ?string => $row['key'] ?? null, $rows),
        static fn (?string $key): bool => $key !== null,
    ));
    $keyPreview = $rawKeys !== [] ? implode(', ', $rawKeys) : 'tidak terdeteksi — atur di tiap kartu soal';
@endphp

<x-layouts.app title="Pratinjau Import Soal"
               subtitle="Hasil ekstraksi dari «{{ $file_name }}» — periksa, sunting, lalu simpan ke Bank Soal.">
    <form method="POST" action="{{ route('questions.import.store') }}" data-import-preview-form>
        @csrf
        <input type="hidden" name="subject_id" value="{{ $subjectId }}">
        <input type="hidden" name="category" value="{{ $category }}">

        {{-- Ringkasan hasil ekstraksi (hasil-proses: sukses + jumlah + kunci). --}}
        <div class="mb-6 grid gap-3 sm:grid-cols-3">
            <x-card>
                <p class="text-caption uppercase tracking-wider text-secondary">Soal Terdeteksi</p>
                <p class="mt-1 text-h2 font-bold">{{ $total }} soal</p>
            </x-card>
            <x-card>
                <p class="text-caption uppercase tracking-wider text-secondary">Mata Pelajaran</p>
                <p class="mt-1 font-semibold">{{ $subject->name }}</p>
                <p class="text-caption text-secondary">{{ $category ?: 'tanpa kategori' }}</p>
            </x-card>
            <x-card>
                <p class="text-caption uppercase tracking-wider text-secondary">Kunci Terdeteksi</p>
                <p class="mt-1 text-sm leading-relaxed">{!! $rawKeys !== []
                    ? '<span class="font-semibold">'.$keyPreview.'</span>'
                    : '<span class="text-secondary">'.$keyPreview.'</span>' !!}</p>
            </x-card>
        </div>

        {{-- Kartu per butir soal (Edit Soal). --}}
        <div class="space-y-5">
            @foreach ($rows as $index => $row)
                @php
                    $isPg = $row['type'] === QuestionType::MultipleChoice->value;
                    $qPath = "questions.{$index}";
                    $qOld = static fn (string $field, mixed $fallback) => old("{$qPath}.{$field}", $fallback);
                @endphp

                <x-card data-row={{ $index }}>
                    <div class="flex flex-wrap items-center justify-between gap-2">
                        <div class="flex items-center gap-2">
                            <span class="flex h-8 w-8 items-center justify-center rounded-md bg-brand/10 text-label font-bold text-brand-ink">
                                {{ $row['number'] }}
                            </span>
                            @if ($isPg)
                                <x-badge variant="primary">Pilihan Ganda</x-badge>
                            @else
                                <x-badge variant="neutral">Uraian</x-badge>
                            @endif
                            @if ($row['image_path'])
                                <x-badge variant="info">memuat gambar</x-badge>
                            @endif
                        </div>
                        <label class="flex cursor-pointer items-center gap-2 text-sm text-secondary">
                            <input type="checkbox" name="{{ $qPath }}[keep]" value="1"
                                   class="h-4 w-4 accent-brand"
                                   @checked($qOld('keep', true) !== false && $qOld('keep', true) !== null)>
                            Jadikan soal ini
                        </label>
                    </div>

                    <input type="hidden" name="{{ $qPath }}[type]" value="{{ $row['type'] }}">

                    <div class="mt-4">
                        @if ($row['image_path'])
                            <img src="{{ asset('storage/'.$row['image_path']) }}" alt="Gambar soal {{ $row['number'] }}"
                                 class="mb-3 max-h-48 rounded-md border border-line object-contain">
                        @endif

                        <x-label name="{{ $qPath }}.text" required>Teks Soal</x-label>
                        <textarea name="{{ $qPath }}[text]" maxlength="5000" rows="3"
                                  class="mt-1.5 w-full rounded-md border border-line bg-neutral px-3 py-2 text-sm leading-relaxed transition-colors focus:border-brand @error("{$qPath}.text") border-danger @enderror">{{ $qOld('text', $row['text']) }}</textarea>
                        @error("{$qPath}.text")
                            <p class="mt-1 text-caption text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    @if ($isPg)
                        <div class="mt-4 space-y-2.5">
                            <x-label name="{{ $qPath }}.options">Opsi Jawaban</x-label>

                            @foreach ($labels as $letter)
                                @php
                                    $optionValue = old("{$qPath}.options.{$letter}", $row['options'][$letter] ?? '');
                                    $hasOption = filled((string) $optionValue);
                                @endphp
                                <div class="flex items-start gap-3 rounded-md border border-line bg-neutral p-2.5"
                                     @unless ($hasOption) hidden @endunless>
                                    <span class="mt-2 flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-brand/10 text-label font-bold text-brand-ink"
                                          aria-hidden="true">{{ $letter }}</span>
                                    <input type="text"
                                           name="{{ $qPath }}[options][{{ $letter }}]"
                                           placeholder="Teks opsi {{ $letter }}…"
                                           maxlength="500"
                                           value="{{ $optionValue }}"
                                           class="h-9 w-full rounded-md border border-line bg-neutral px-3 text-sm transition-colors focus:border-brand @error("{$qPath}.options.{$letter}") border-danger @enderror">
                                    <label class="mt-2 flex shrink-0 cursor-pointer items-center gap-1.5 text-sm text-secondary"
                                           title="Jadikan kunci jawaban">
                                        <input type="radio" name="{{ $qPath }}[correct_answer]" value="{{ $letter }}"
                                               class="h-4 w-4 accent-brand"
                                               @checked(old("{$qPath}.correct_answer", $row['key']) === $letter)>
                                        Kunci
                                    </label>
                                </div>
                            @endforeach

                            @error("{$qPath}.options")
                                <p class="text-caption text-danger">{{ $message }}</p>
                            @enderror
                            @error("{$qPath}.correct_answer")
                                <p class="text-caption text-danger">{{ $message }}</p>
                            @enderror
                            @error("{$qPath}.type")
                                <p class="text-caption text-danger">{{ $message }}</p>
                            @enderror
                        </div>
                    @endif

                    <div class="mt-4 flex items-center gap-2">
                        <x-label name="{{ $qPath }}.points" required>Poin</x-label>
                        <input type="number" name="{{ $qPath }}[points]" min="1" max="100"
                               value="{{ $qOld('points', 10) }}"
                               class="h-9 w-24 rounded-md border border-line bg-neutral px-3 text-sm transition-colors focus:border-brand @error("{$qPath}.points") border-danger @enderror">
                        @error("{$qPath}.points")
                            <p class="text-caption text-danger">{{ $message }}</p>
                        @enderror
                    </div>
                </x-card>
            @endforeach
        </div>

        @error('questions')
            <div class="mt-5 flex items-start gap-2 rounded-md bg-danger/10 px-3 py-2.5 text-caption text-danger">
                <x-icon name="warning" class="mt-0.5 h-4 w-4 shrink-0" />
                {{ $message }}
            </div>
        @enderror

        <div class="mt-6 flex flex-wrap items-center gap-3">
            <x-button type="submit" data-import-save>
                <x-icon name="upload" /> Simpan {{ $total }} Soal ke Bank Soal
            </x-button>
            <x-button :href="route('questions.import')" variant="ghost">Kembali ke unggah</x-button>
        </div>
    </form>

    @vite('resources/js/questions/import.js')
</x-layouts.app>