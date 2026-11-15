@php
    $user = auth()->user();
@endphp

<x-layouts.app title="Bank Soal"
               subtitle="Kelola butir soal milik Anda sendiri — pilihan ganda maupun uraian.">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-secondary">
            {{ $totalQuestions }} soal dalam {{ $subjectGroups->total() }} mapel
            @if ($user->isGuru())
                milik Anda
            @endif
        </p>
        <div class="flex flex-wrap items-center gap-2">
            <x-button :href="route('questions.import', request()->query())" variant="secondary">
                <x-icon name="file-word" /> Import Word
            </x-button>
            <x-button :href="route('questions.create')">
                <x-icon name="plus" /> Tambah Soal
            </x-button>
        </div>
    </div>

    {{-- Filter: kata kunci + mata pelajaran + kategori + kelas (nilai
         dipertahankan lewat flash() di controller + helper old()). --}}
    <form method="GET" action="{{ route('questions.index') }}" class="mb-6">
        <div class="grid gap-3 rounded-lg border border-line bg-neutral p-4 shadow-sm sm:grid-cols-2 lg:grid-cols-[1fr_170px_170px_170px_auto]">
            <x-input name="q" label="Cari soal" placeholder="Kata kunci teks soal…"
                     input-class="pl-9">
                <x-slot name="trailing">
                    <span class="pointer-events-none absolute inset-y-0 left-3 flex items-center">
                        <x-icon name="search" class="h-4 w-4 text-secondary" />
                    </span>
                </x-slot>
            </x-input>

            <div>
                <x-label name="subject">Mata Pelajaran</x-label>
                <select name="subject" id="subject"
                        class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm focus:border-brand">
                    <option value="">Semua mapel</option>
                    @foreach ($subjects as $subject)
                        <option value="{{ $subject->id }}" @selected((int) old('subject') === $subject->id)>
                            {{ $subject->name }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <x-label name="category">Kategori</x-label>
                <select name="category" id="category"
                        class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm focus:border-brand">
                    <option value="">Semua kategori</option>
                    @foreach ($categories as $category)
                        <option value="{{ $category }}" @selected(old('category') === $category)>
                            {{ $category }}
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
                @if (old('q') || old('subject') || old('category') || old('class'))
                    <x-button :href="route('questions.index')" variant="ghost">Reset</x-button>
                @endif
            </div>
        </div>
    </form>

    <x-card :padded="false" class="overflow-hidden">
        @if ($subjectGroups->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                <x-icon name="question" class="h-10 w-10 text-secondary/60" />
                <p class="font-medium">Belum ada soal yang cocok.</p>
                <p class="max-w-sm text-sm text-secondary">
                    Ubah filter, atau mulai dengan menekan tombol
                    <span class="font-medium text-primary">Tambah Soal</span> di atas.
                </p>
            </div>
        @else
            {{-- Tanpa JavaScript panel tetap bisa dibaca: baris mapel memang
                 tidak bisa dibuka-tutup, jadi seluruh panel ditampilkan.
                 Tombol "Ubah" di dalamnya adalah tautan biasa ke halaman
                 edit penuh. --}}
            <noscript>
                <style>[data-subject-panel][hidden] { display: table-row !important; }</style>
            </noscript>

            <div class="overflow-x-auto" data-question-groups>
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                            <th class="py-3 pl-6 pr-4 font-semibold">Mapel</th>
                            <th class="py-3 pr-4 font-semibold">Jumlah Soal</th>
                            <th class="py-3 pr-4 font-semibold">Komposisi</th>
                            <th class="py-3 pr-6 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>

                    @foreach ($subjectGroups as $group)
                        @php
                            $groupQuestions = $questionsBySubject->get($group->id, collect());
                            $panelId = 'subject-panel-'.$group->id;
                        @endphp

                        <tbody class="border-b border-line last:border-0" data-subject-group>
                            <tr class="align-top transition-colors hover:bg-muted/40">
                                <td class="py-3 pl-6 pr-4">
                                    <button type="button"
                                            data-subject-toggle
                                            aria-expanded="false"
                                            aria-controls="{{ $panelId }}"
                                            class="flex w-full items-center gap-2 rounded-md text-left">
                                        <x-icon name="chevron-right"
                                                class="h-4 w-4 shrink-0 text-secondary transition-transform"
                                                data-subject-chevron />
                                        <span class="min-w-0">
                                            <span class="block truncate font-medium">{{ $group->name }}</span>
                                            @if ($group->code)
                                                <span class="block text-caption text-secondary">{{ $group->code }}</span>
                                            @endif
                                        </span>
                                    </button>
                                </td>
                                <td class="py-3 pr-4 text-secondary">
                                    <span data-subject-count="total">{{ $group->questions_count }} soal</span>
                                </td>
                                <td class="py-3 pr-4 text-secondary">
                                    <span data-subject-count="pg">PG {{ $group->multiple_choice_count }}</span>
                                    <span aria-hidden="true">·</span>
                                    <span data-subject-count="essay">Uraian {{ $group->essay_count }}</span>
                                </td>
                                <td class="py-3 pr-6 text-right">
                                    <button type="button"
                                            data-subject-toggle
                                            aria-expanded="false"
                                            aria-controls="{{ $panelId }}"
                                            class="inline-flex items-center gap-1.5 rounded-md px-2.5 py-1.5 text-label font-semibold text-secondary transition-colors hover:bg-muted hover:text-primary">
                                        <span data-subject-action-label>Buka</span>
                                        <x-icon name="chevron-down" class="h-4 w-4" />
                                    </button>
                                </td>
                            </tr>

                            <tr id="{{ $panelId }}" data-subject-panel hidden>
                                <td colspan="4" class="bg-muted/20 px-6 py-4">
                                    @if ($groupQuestions->isEmpty())
                                        <p class="text-sm text-secondary">
                                            Tidak ada soal yang cocok dengan filter di mapel ini.
                                        </p>
                                    @else
                                        @php
                                            /*
                                             * "Folder import" di dalam folder mapel (PRD § 2C/2D):
                                             * soal dikelompokkan per sesi impor, satu grup per
                                             * baris `question_batches`. Hanya grup yang punya soal
                                             * TERFILTER yang dirender — grup yang semua soalnya
                                             * tersaring habis tidak perlu muncul kosong-kosong.
                                             * Soal tanpa batch (dibuat satu-satu / data lama)
                                             * berkumpul di grup "Soal dibuat manual" di paling
                                             * bawah, mengikuti urutan bacanya: impor terbaru dulu.
                                             */
                                            $panelGroups = [];

                                            foreach ($batchesBySubject->get($group->id, collect()) as $subjectBatch) {
                                                $batchQuestions = $groupQuestions->filter(
                                                    fn ($question) => (int) $question->batch_id === (int) $subjectBatch->id,
                                                );

                                                if ($batchQuestions->isNotEmpty()) {
                                                    $panelGroups[] = ['batch' => $subjectBatch, 'questions' => $batchQuestions];
                                                }
                                            }

                                            $manualQuestions = $groupQuestions->filter(
                                                fn ($question) => $question->batch_id === null,
                                            );

                                            if ($manualQuestions->isNotEmpty()) {
                                                $panelGroups[] = ['batch' => null, 'questions' => $manualQuestions];
                                            }
                                        @endphp

                                        {{-- Nomor soal berlanjut MENYATAKAN grup (impor lama
                                             ke bawah, manual ke paling bawah) supaya urutan
                                             bacanya sama dengan sebelum ada grup. --}}
                                        @php $questionNumber = 0; @endphp

                                        <div class="space-y-3">
                                            @foreach ($panelGroups as $panelGroup)
                                                @php
                                                    $panelBatch = $panelGroup['batch'];
                                                    $batchQuestions = $panelGroup['questions'];
                                                @endphp

                                                {{--
                                                    Grup impor: <details>/<summary> NATIVE, bukan
                                                    accordion JS — lipat/buka tetap bekerja tanpa
                                                    JavaScript. Grup paling atas (impor terbaru,
                                                    atau grup manual bila satu-satunya) terbuka;
                                                    sisanya terlipat.
                                                --}}
                                                <details class="group rounded-md border border-line bg-neutral"
                                                         @if ($loop->first) open @endif>
                                                    <summary class="flex cursor-pointer list-none flex-wrap items-center gap-2 rounded-md px-4 py-3 transition-colors hover:bg-muted/60 [&::-webkit-details-marker]:hidden">
                                                        <x-icon name="chevron-right"
                                                                class="h-4 w-4 shrink-0 text-secondary transition-transform group-open:rotate-90" />
                                                        <x-icon name="{{ $panelBatch !== null ? 'file-word' : 'edit' }}"
                                                                class="h-4 w-4 shrink-0 text-secondary" />
                                                        <span class="min-w-0 flex-1 truncate text-label font-semibold">
                                                            @if ($panelBatch !== null)
                                                                {{ $panelBatch->label() }}
                                                            @else
                                                                Soal dibuat manual
                                                            @endif
                                                        </span>
                                                        {{-- Jumlah soal TERFILTER di grup — bukan jumlah
                                                             total grup, supaya selalu cocok dengan kartu
                                                             yang benar-benar terlihat saat panel dibuka. --}}
                                                        <span class="text-caption text-secondary">
                                                            {{ $batchQuestions->count() }} soal
                                                        </span>
                                                        @if ($panelBatch !== null)
                                                            <span class="text-caption text-secondary">
                                                                · {{ $panelBatch->created_at->format('d M Y H:i') }}
                                                            </span>

                                                            {{-- Hapus grup utuh: hanya dirender bila policy
                                                                 mengizinkan (pemilik/admin DAN tak ada satu
                                                                 pun soalnya yang terpasang di ujian —
                                                                 `QuestionBatchPolicy::delete`). --}}
                                                            @can('delete', $panelBatch)
                                                                <form method="POST"
                                                                      action="{{ route('questions.batches.destroy', $panelBatch) }}"
                                                                      class="ml-1">
                                                                    @csrf
                                                                    @method('DELETE')
                                                                    <button type="button"
                                                                            data-batch-delete
                                                                            data-confirm="Hapus grup ini beserta seluruh {{ $batchQuestions->count() }} soalnya dari Bank Soal? Aksi ini tidak bisa dibatalkan."
                                                                            class="flex h-8 w-8 items-center justify-center rounded-md text-secondary transition-colors hover:bg-muted hover:text-danger"
                                                                            aria-label="Hapus grup impor beserta seluruh soalnya">
                                                                        <x-icon name="trash" class="h-4 w-4" />
                                                                    </button>
                                                                </form>
                                                            @endcan
                                                        @endif
                                                    </summary>

                                                    <ul class="divide-y divide-line border-t border-line px-4 py-3">
                                                        @foreach ($batchQuestions as $question)
                                                            @php $questionNumber++; @endphp

                                                            <li class="py-3"
                                                                data-question-item
                                                                data-question-id="{{ $question->id }}">
                                                                <div class="flex items-start gap-3">
                                                                    <span class="mt-0.5 w-6 shrink-0 text-caption font-semibold text-secondary">
                                                                        {{ $questionNumber }}.
                                                                    </span>
                                                                    <div class="min-w-0 flex-1">
                                                                        @include('questions.partials.question-summary', [
                                                                            'question' => $question,
                                                                        ])
                                                                    </div>
                                                                </div>

                                                                {{-- Tempat form cepat; diisi lazy oleh
                                                                     resources/js/questions/index.js. --}}
                                                                <div id="question-inline-slot-{{ $question->id }}"
                                                                     data-inline-form-slot
                                                                     hidden
                                                                     class="mt-3 border-t border-line pt-4"></div>
                                                            </li>
                                                        @endforeach
                                                    </ul>
                                                </details>
                                            @endforeach
                                        </div>

                                        <div class="mt-4 flex flex-wrap items-center justify-between gap-3 border-t border-line pt-4">
                                            <p class="max-w-xl text-caption text-secondary">
                                                Perubahan di form yang terbuka belum tersimpan sampai Anda menekan
                                                <span class="font-medium text-primary">Simpan</span> atau
                                                <span class="font-medium text-primary">Simpan Semua</span>.
                                            </p>
                                            <x-button type="button" variant="secondary" data-inline-save-all hidden>
                                                Simpan Semua
                                            </x-button>
                                        </div>
                                    @endif
                                </td>
                            </tr>
                        </tbody>
                    @endforeach
                </table>
            </div>

            <div class="border-t border-line px-6 py-4">
                {{ $subjectGroups->links() }}
            </div>
        @endif
    </x-card>

    @vite('resources/js/questions/index.js')
</x-layouts.app>
