{{--
  Ringkasan satu butir soal di dalam panel Bank Soal.

  Dipakai dua kali: dirender server-side saat panel dibuka pertama kali,
  dan dikirim sebagai `summary_html` setelah simpan AJAX. Karena itu
  partial ini TIDAK memuat nomor urut (nomor hidup di luar area yang
  diganti) dan selalu dibungkus `[data-question-summary]`.

  Teks soal memakai `HtmlSanitizer::display()` di dalam `<div>` — bukan
  `<p>` — supaya `line-clamp-2` tidak rusak saat teks berisi `<p>`
  (dikunci `QuestionTextRenderContractTest`).
--}}
<div class="flex flex-wrap items-start justify-between gap-3"
     data-question-summary
     data-question-type="{{ $question->type->value }}">
    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-center gap-2">
            @if ($question->isMultipleChoice())
                <x-badge variant="primary">PG</x-badge>
            @else
                <x-badge variant="neutral">Uraian</x-badge>
            @endif
            <span class="text-caption text-secondary">{{ $question->category ?: 'Tanpa kategori' }}</span>
            <span class="text-caption text-secondary" aria-hidden="true">·</span>
            <span class="text-caption text-secondary">{{ $question->default_points }} poin</span>
        </div>

        <div class="mt-2 line-clamp-2 max-w-3xl text-sm leading-relaxed">
            {!! \App\Support\HtmlSanitizer::display($question->text) !!}
        </div>

        <div class="mt-2">
            <x-class-tags :labels="$question->classTags->pluck('class_name')->all()" />
        </div>
    </div>

    <div class="flex shrink-0 items-center gap-1">
        <a href="{{ route('questions.edit', $question) }}"
           data-inline-edit="{{ route('questions.inline-form', $question) }}"
           aria-expanded="false"
           aria-controls="question-inline-slot-{{ $question->id }}"
           class="inline-flex h-9 items-center gap-1.5 rounded-md px-2.5 text-label font-medium text-secondary transition-colors hover:bg-muted hover:text-primary">
            <x-icon name="edit" class="h-4 w-4" />
            Ubah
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
</div>
