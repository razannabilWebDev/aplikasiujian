@php
    use App\Enums\QuestionType;

    $labels = ['A', 'B', 'C', 'D', 'E'];
    $total = count($rows);
    $rawKeys = array_values(array_filter(
        array_map(static fn (array $row): ?string => $row['key'] ?? null, $rows),
        static fn (?string $key): bool => $key !== null,
    ));
    $keyPreview = $rawKeys !== [] ? implode(', ', $rawKeys) : 'tidak terdeteksi — atur di tiap kartu soal';

    /*
     * Nomor butir yang punya error — untuk ringkasan di kepala halaman.
     * Kunci error berbentuk `questions.3.options` (titik di dalam string),
     * jadi `get()`/dot-notation tidak bisa dipakai; filter per awalan kunci.
     */
    $errorKeys = array_keys($errors->getBag('default')->getMessages());
    $affected = [];
    foreach (array_keys($rows) as $rowIndex) {
        $prefix = "questions.{$rowIndex}.";
        if (collect($errorKeys)->contains(fn (string $key): bool => str_starts_with($key, $prefix))) {
            $affected[$rowIndex] = $rows[$rowIndex]['number'];
        }
    }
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

        {{-- Ringkasan butir yang bermasalah (outline merah di bawahnya
             menunjuk ke sini lewat anchor). --}}
        @if ($affected !== [])
            <x-alert variant="danger" class="mb-5" data-error-summary>
                <p class="font-semibold text-danger">
                    {{ count($affected) }} butir soal belum lengkap dan ditandai merah di bawah.
                </p>
                <p class="mt-1 flex flex-wrap items-center gap-1.5">
                    <span>Perbaiki nomor:</span>
                    @foreach ($affected as $rowIndex => $number)
                        <a href="#soal-{{ $rowIndex }}"
                           class="rounded-pill bg-danger/10 px-2.5 py-0.5 text-label font-semibold text-danger hover:bg-danger/20">
                            {{ $number }}
                        </a>
                    @endforeach
                </p>
            </x-alert>
        @endif

        {{-- Kartu per butir soal (Edit Soal).

             Penandaan merah § 16/§ 17: setiap butir yang bermasalah
             diberi outline merah penuh + badge "perbaiki dulu", dan field
             penyebabnya (teks/opsi/kunci/poin) diberi outline merah
             sendiri supaya guru langsung tahu apa yang harus dibenahi. --}}
        <div class="space-y-5">
            @foreach ($rows as $index => $row)
                @php
                    $isPg = $row['type'] === QuestionType::MultipleChoice->value;

                    /*
                     * PENTING — dua bentuk path, jangan disamakan:
                     *   $nPath kurung siku → untuk atribut `name`. Parser PHP
                     *     mengubah TITIK pada nama field POST menjadi underscore
                     *     (`questions.0[text]` diterima sebagai
                     *     `$_POST['questions_0']['text']`), sehingga
                     *     `$request->input('questions')` selalu null dan rule
                     *     `required` selalu gagal.WAJIB `questions[0][text]`.
                     *   $dPath titik → untuk `old()` dan kunci error, yang memang
                     *     berbasis notasi titik (`questions.0.options`).
                     */
                    $nPath = "questions[{$index}]";
                    $dPath = "questions.{$index}";
                    $qOld = static fn (string $field, mixed $fallback) => old("{$dPath}.{$field}", $fallback);

                    // Kumpulan error milik butir ini (dipakai untuk outline kartu).
                    // Kunci error bentuknya `questions.3.options` (TITIK di dalam
                    // string), jadi `get()`/dot-notation tidak bisa dipakai —
                    // filter langsung berdasarkan awalan kunci.
                    $allErrorKeys = array_keys($errors->getBag('default')->getMessages());
                    $hasError = collect($allErrorKeys)
                        ->contains(fn (string $key): bool => str_starts_with($key, "{$dPath}."));

                    /*
                     * PENTING: `ViewErrorBag::first()` mengembalikan string KOSONG
                     * (bukan null) untuk kunci yang tidak ada, jadi `!== null`
                     * akan selalu benar. Karena itu keberadaan error dicek pakai
                     * `has()` dulu (`has()` sudah memperlakukan `''` sebagai
                     * "tidak ada").
                     */
                    $errorAt = fn (string $field): ?string => $errors->has($field)
                        ? $errors->first($field)
                        : null;

                    $textError    = $errorAt("{$dPath}.text");
                    $pointsError  = $errorAt("{$dPath}.points");
                    $typeError    = $errorAt("{$dPath}.type");
                    $keyError     = $errorAt("{$dPath}.correct_answer");
                    $optionsError = $errorAt("{$dPath}.options")
                        ?? collect($labels)
                            ->map(fn (string $l): ?string => $errorAt("{$dPath}.options.{$l}"))
                            ->filter()
                            ->first();
                    // Error opsi/kunci berasal dari grup yang sama — satu outline.
                    $answersInvalid = $keyError !== null || $optionsError !== null;
                @endphp

                {{-- CATATAN: class di sini lewat prop `:class`, BUKAN directive `@class()`.
                     Directive `@class()` hanya valid pada elemen HTML biasa;
                     pada tag komponen `<x-card>` ia merusak penulisan atribut
                     lain (data-row ikut rusak) — `$attributes->class()` di
                     komponen sudah otomatis menggabungkan class dasar. --}}
                <x-card id="soal-{{ $index }}"
                        data-row="{{ $index }}"
                        :class="$hasError
                            ? 'relative scroll-mt-6 outline-2 outline-danger/60 outline-offset-2'
                            : 'relative scroll-mt-6'">
                    @if ($hasError)
                        <x-badge variant="danger" data-error-badge class="mb-4">
                            <x-icon name="warning" class="h-3 w-3" /> Perbaiki dulu
                        </x-badge>
                    @endif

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
                            <input type="checkbox" name="{{ $nPath }}[keep]" value="1"
                                   class="h-4 w-4 accent-brand"
                                   @checked($qOld('keep', true) !== false && $qOld('keep', true) !== null)>
                            Jadikan soal ini
                        </label>
                    </div>

                    <input type="hidden" name="{{ $nPath }}[type]" value="{{ $row['type'] }}">

                    <div class="mt-4">
                        @if ($row['image_path'])
                            <img src="{{ asset('storage/'.$row['image_path']) }}" alt="Gambar soal {{ $row['number'] }}"
                                 class="mb-3 max-h-48 rounded-md border border-line object-contain">
                        @endif

                        <x-label name="{{ $dPath }}.text" required>Teks Soal</x-label>
                        <textarea name="{{ $nPath }}[text]" maxlength="5000" rows="3"
                                  @if ($textError) aria-invalid="true" aria-describedby="{{ $dPath }}-text-error" @endif
                                  @class([
                                      'mt-1.5 w-full rounded-md border bg-neutral px-3 py-2 text-sm leading-relaxed transition-colors focus:border-brand',
                                      'border-danger outline-2 outline-danger/30 outline-offset-1' => $textError,
                                      'border-line' => ! $textError,
                                  ])>{{ $qOld('text', $row['text']) }}</textarea>
                        @if ($textError)
                            <p id="{{ $dPath }}-text-error" role="alert" class="mt-1 flex items-start gap-1.5 text-caption text-danger">
                                <x-icon name="warning" class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                {{ $textError }}
                            </p>
                        @endif
                    </div>

                    @if ($isPg)
                        {{-- Grup opsi+kunci: satu outline merah karena error
                             opsi dan error kunci saling terkait (kunci wajib
                             menunjuk opsi yang terisi). Semua class ditulis
                             lewat `@class()` — jangan tambah atribut `class`
                             literal, karena itu menghasilkan atribut class
                             kedua yang diabaikan peramban. --}}
                        <div @class([
                            'mt-4 space-y-2.5',
                            'rounded-lg outline-2 outline-danger/40 outline-offset-4 p-3 -m-3' => $answersInvalid,
                        ])>
                            <x-label name="{{ $dPath }}.options">Opsi Jawaban</x-label>

                            @foreach ($labels as $letter)
                                @php
                                    $optionValue = old("{$dPath}.options.{$letter}", $row['options'][$letter] ?? '');
                                    $hasOption = filled((string) $optionValue);
                                    $optionError = $errorAt("{$dPath}.options.{$letter}");
                                @endphp
                                <div @class([
                                        'flex items-start gap-3 rounded-md border bg-neutral p-2.5',
                                        'border-danger bg-danger/5' => $optionError,
                                        'border-line' => ! $optionError,
                                    ])
                                     @unless ($hasOption) hidden @endunless>
                                    <span class="mt-2 flex h-7 w-7 shrink-0 items-center justify-center rounded-md bg-brand/10 text-label font-bold text-brand-ink"
                                          aria-hidden="true">{{ $letter }}</span>
                                    <input type="text"
                                           name="{{ $nPath }}[options][{{ $letter }}]"
                                           placeholder="Teks opsi {{ $letter }}…"
                                           maxlength="500"
                                           value="{{ $optionValue }}"
                                           @if ($optionError) aria-invalid="true" @endif
                                           class="h-9 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand {{ $optionError ? 'border-danger outline-2 outline-danger/30 outline-offset-1' : 'border-line' }}">
                                    <label class="mt-2 flex shrink-0 cursor-pointer items-center gap-1.5 text-sm text-secondary"
                                           title="Jadikan kunci jawaban">
                                        <input type="radio" name="{{ $nPath }}[correct_answer]" value="{{ $letter }}"
                                               class="h-4 w-4 accent-brand"
                                               @checked(old("{$dPath}.correct_answer", $row['key']) === $letter)>
                                        Kunci
                                    </label>
                                </div>
                            @endforeach

                            @if ($optionsError)
                                <p role="alert" class="flex items-start gap-1.5 text-caption text-danger">
                                    <x-icon name="warning" class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                    {{ $optionsError }}
                                </p>
                            @endif
                            @if ($keyError)
                                <p role="alert" class="flex items-start gap-1.5 text-caption text-danger">
                                    <x-icon name="warning" class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                    {{ $keyError }}
                                </p>
                            @endif
                            @if ($typeError)
                                <p role="alert" class="flex items-start gap-1.5 text-caption text-danger">
                                    <x-icon name="warning" class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                    {{ $typeError }}
                                </p>
                            @endif
                        </div>
                    @elseif ($typeError)
                        <div class="mt-4 rounded-lg outline-2 outline-danger/40 outline-offset-2">
                            <p role="alert" class="flex items-start gap-1.5 text-caption text-danger">
                                <x-icon name="warning" class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                {{ $typeError }}
                            </p>
                        </div>
                    @endif

                    <div class="mt-4 flex items-center gap-2">
                        <x-label name="{{ $dPath }}.points" required>Poin</x-label>
                        <input type="number" name="{{ $nPath }}[points]" min="1" max="100"
                               value="{{ $qOld('points', $row['points'] ?? 10) }}"
                               @if ($pointsError) aria-invalid="true" aria-describedby="{{ $dPath }}-points-error" @endif
                               @class([
                                   'h-9 w-24 rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand',
                                   'border-danger outline-2 outline-danger/30 outline-offset-1' => $pointsError,
                                   'border-line' => ! $pointsError,
                               ])>
                        @if ($pointsError)
                            <p id="{{ $dPath }}-points-error" role="alert" class="flex items-start gap-1.5 text-caption text-danger">
                                <x-icon name="warning" class="mt-0.5 h-3.5 w-3.5 shrink-0" />
                                {{ $pointsError }}
                            </p>
                        @endif
                    </div>
                </x-card>
            @endforeach
        </div>

        @error('questions')
            <div role="alert" class="mt-5 flex items-start gap-2 rounded-md border border-danger/40 bg-danger/10 px-3 py-2.5 text-caption text-danger">
                <x-icon name="warning" class="mt-0.5 h-4 w-4 shrink-0" />
                {{ $message }}
            </div>
        @enderror

        <div class="mt-6 flex flex-wrap items-center gap-3">
            <x-button type="submit" data-import-save data-loading-label="Menyimpan soal…">
                <x-icon name="upload" />
                <span data-import-save-label>Simpan {{ $total }} Soal ke Bank Soal</span>
            </x-button>
            <x-button :href="route('questions.import')" variant="ghost">Kembali ke unggah</x-button>
        </div>

        <p class="mt-2 text-caption text-secondary">
            Soal disimpan satu per satu. Jangan tutup halaman ini sampai
            daftar Bank Soal muncul.
        </p>
    </form>

    @vite('resources/js/questions/import.js')
</x-layouts.app>