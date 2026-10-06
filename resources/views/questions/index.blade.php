@php
    $user = auth()->user();
@endphp

<x-layouts.app title="Bank Soal"
               subtitle="Kelola butir soal milik Anda sendiri — pilihan ganda maupun uraian.">
    <div class="mb-6 flex flex-wrap items-center justify-between gap-3">
        <p class="text-sm text-secondary">
            {{ $questions->total() }} soal @if ($user->isGuru()) yang Anda buat @endif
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
        @if ($questions->isEmpty())
            <div class="flex flex-col items-center gap-2 px-6 py-14 text-center">
                <x-icon name="question" class="h-10 w-10 text-secondary/60" />
                <p class="font-medium">Belum ada soal yang cocok.</p>
                <p class="max-w-sm text-sm text-secondary">
                    Ubah filter, atau mulai dengan menekan tombol
                    <span class="font-medium text-primary">Tambah Soal</span> di atas.
                </p>
            </div>
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm">
                    <thead>
                        <tr class="border-b border-line text-caption uppercase tracking-wider text-secondary">
                            <th class="py-3 pl-6 pr-4 font-semibold">Soal</th>
                            <th class="py-3 pr-4 font-semibold">Mapel</th>
                            <th class="py-3 pr-4 font-semibold">Kategori</th>
                            <th class="py-3 pr-4 font-semibold">Kelas</th>
                            <th class="py-3 pr-4 font-semibold">Jenis</th>
                            <th class="py-3 pr-4 font-semibold">Poin</th>
                            <th class="py-3 pr-6 text-right font-semibold">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-line">
                        @foreach ($questions as $question)
                            <tr class="align-top transition-colors hover:bg-muted/40">
                                <td class="py-3 pl-6 pr-4">
                                    {{-- Data sudah disanitasi saat simpan; display() =
                                         pagar kedua untuk data lama. Pembungkus
                                     harus `<div>`, bukan `<p>`: sanitizer mengizinkan
                                     tag `<p>` dan peramban menutup `<p>` luar saat
                                     bertemu `<p>` dalam, sehingga `line-clamp-2` di
                                     sini ikut mati. Dikunci
                                     `QuestionTextRenderContractTest`. --}}
                                    <div class="line-clamp-2 max-w-md leading-relaxed">
                                        {!! \App\Support\HtmlSanitizer::display($question->text) !!}
                                    </div>
                                </td>
                                <td class="py-3 pr-4 text-secondary">{{ $question->subject?->name }}</td>
                                <td class="py-3 pr-4 text-secondary">
                                    {{ $question->category ?: '—' }}
                                </td>
                                <td class="py-3 pr-4">
                                    <x-class-tags :labels="$question->classTags->pluck('class_name')->all()" />
                                </td>
                                <td class="py-3 pr-4">
                                    @if ($question->isMultipleChoice())
                                        <x-badge variant="primary">PG</x-badge>
                                    @else
                                        <x-badge variant="neutral">Uraian</x-badge>
                                    @endif
                                </td>
                                <td class="py-3 pr-4">{{ $question->default_points }}</td>
                                <td class="py-3 pr-6">
                                    <div class="flex items-center justify-end gap-1">
                                        <a href="{{ route('questions.edit', $question) }}"
                                           class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-muted hover:text-primary"
                                           aria-label="Ubah soal">
                                            <x-icon name="edit" class="h-4 w-4" />
                                        </a>
                                        <form method="POST" action="{{ route('questions.destroy', $question) }}" class="inline">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    data-confirm="Hapus soal ini? Soal yang sudah terpasang di ujian ikut disembunyikan."
                                                    class="flex h-9 w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-danger/10 hover:text-danger"
                                                    aria-label="Hapus soal">
                                                <x-icon name="trash" class="h-4 w-4" />
                                            </button>
                                        </form>
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <div class="border-t border-line px-6 py-4">
                {{ $questions->links() }}
            </div>
        @endif
    </x-card>
</x-layouts.app>