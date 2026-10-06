@php
    use App\Enums\QuestionType;

    $editing = isset($question);
    $typeValue = old('type', $editing ? $question->type->value : QuestionType::MultipleChoice->value);
    $subjectId = (int) old('subject_id', $editing ? $question->subject_id : null);
    $options = old('options', $editing && is_array($question->options_json) ? $question->options_json : []);
    $correct = old('correct_answer', $editing ? $question->correct_answer : 'A');
    $points = old('default_points', $editing ? $question->default_points : 10);
    $labels = ['A', 'B', 'C', 'D', 'E'];
    // Baris opsi yang muncul: isi lama saat validasi gagal, isi tersimpan saat
    // edit, atau A–D untuk soal baru.
    $showLetters = old('options')
        ? array_keys(array_filter(old('options'), fn ($value) => filled((string) $value)))
        : (array) array_keys($options ?: ['A' => null, 'B' => null, 'C' => null, 'D' => null]);
@endphp

<x-layouts.app :title="$editing ? 'Ubah Soal' : 'Tambah Soal'"
               :subtitle="'Simpan butir soal ke Bank Soal.'">
    <form method="POST"
          action="{{ $editing ? route('questions.update', $question) : route('questions.store') }}"
          enctype="multipart/form-data"
          data-question-form>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                {{-- ======================= ISI SOAL ======================== --}}
                <x-card title="Isi Soal">
                    <div class="space-y-5">
                        <div>
                            <x-label name="subject_id" required>Mata Pelajaran</x-label>
                            <select name="subject_id" id="subject_id" required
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

                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <x-label name="type" required>Jenis Soal</x-label>
                                <select name="type" id="type" data-type-select required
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
                                <x-label name="category">Kategori (Bab / Materi)</x-label>
                                <input type="text" name="category" id="category"
                                       maxlength="80"
                                       placeholder="mis. Bilangan Bulat"
                                       value="{{ old('category', $editing ? $question->category : '') }}"
                                       class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm transition-colors focus:border-brand">
                                @error('category')
                                    <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        {{-- Penandaan kelas (PRD § 2D). Nol kelas = berlaku
                             untuk semua kelas, jadi field ini tidak wajib. --}}
                        <div>
                            <x-class-picker :labels="$classLabels"
                                            :selected="$selectedClasses" />
                        </div>

                        {{-- Editor rich-text (toolbar di-render oleh JS). Tanpa JS,
                             textarea di bawah tetap bisa diisi manual. --}}
                        <div>
                            <x-label required>Teks Soal</x-label>
                            <div data-rte class="overflow-hidden rounded-md border border-line bg-neutral">
                                <div data-rte-editor contenteditable="true"
                                     class="min-h-32 px-3 py-2 text-sm leading-relaxed outline-none"
                                     hidden></div>
                            </div>
                            <textarea name="text" id="question-text-input"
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
                </x-card>

                {{-- ====================== OPSI JAWABAN ====================== --}}
                <x-card title="Opsi Jawaban" data-options-card>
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
                </x-card>
            </div>

            <div class="space-y-6">
                {{-- ====================== PENGATURAN ======================== --}}
                <x-card title="Pengaturan">
                    <div class="space-y-5">
                        <div>
                            <x-label name="default_points" required>Poin per Soal</x-label>
                            <input type="number" name="default_points" id="default_points"
                                   min="1" max="100" value="{{ $points }}"
                                   class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm transition-colors focus:border-brand @error('default_points') border-danger @enderror">
                            @error('default_points')
                                <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                            @enderror
                            <p class="mt-1 text-caption text-secondary">Total nilai ujian = jumlah poin seluruh soal.</p>
                        </div>

                        <div>
                            <x-label name="image">Gambar Soal (opsional)</x-label>
                            <input type="file" name="image" id="image" data-image-input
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
                </x-card>

                <div class="flex flex-wrap gap-3">
                    <x-button type="submit">{{ $editing ? 'Simpan Perubahan' : 'Simpan Soal' }}</x-button>
                    <x-button :href="route('questions.index')" variant="secondary">Batal</x-button>
                </div>
            </div>
        </div>
    </form>

    @vite('resources/js/questions/form.js')
</x-layouts.app>