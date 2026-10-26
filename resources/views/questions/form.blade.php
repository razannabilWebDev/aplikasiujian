@php
    $editing = ($question ?? null) !== null;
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
                    @include('questions.partials.isi-soal', [
                        'question' => $question ?? null,
                        'inline' => false,
                        'subjects' => $subjects,
                        'classLabels' => $classLabels,
                        'selectedClasses' => $selectedClasses,
                    ])
                </x-card>

                {{-- ====================== OPSI JAWABAN ====================== --}}
                <x-card title="Opsi Jawaban" data-options-card>
                    @include('questions.partials.opsi-jawaban', [
                        'question' => $question ?? null,
                    ])
                </x-card>
            </div>

            <div class="space-y-6">
                {{-- ====================== PENGATURAN ======================== --}}
                <x-card title="Pengaturan">
                    @include('questions.partials.pengaturan', [
                        'question' => $question ?? null,
                    ])
                </x-card>

                <div class="flex flex-wrap gap-3">
                    <x-button type="submit" data-loading-label="Menyimpan…">{{ $editing ? 'Simpan Perubahan' : 'Simpan Soal' }}</x-button>
                    <x-button :href="route('questions.index')" variant="secondary">Batal</x-button>
                </div>
            </div>
        </div>
    </form>

    @vite('resources/js/questions/form.js')
</x-layouts.app>
