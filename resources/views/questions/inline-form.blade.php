{{--
  Form ubah cepat untuk panel Bank Soal.

  Dikirim lewat `GET questions/{question}/inline-form` dan disuntikkan ke
  dalam kartu soal oleh `resources/js/questions/index.js`. Isinya memakai
  partial yang sama dengan halaman Ubah penuh supaya aturan tampilan dan
  nama field tidak pernah bercabang. `subject_id` tetap dikirim lewat
  hidden input agar `UpdateQuestionRequest` (yang mewajibkan mapel) tetap
  berlaku tanpa aturan validasi khusus.
--}}
<form method="POST"
      action="{{ route('questions.update', $question) }}"
      enctype="multipart/form-data"
      data-question-form
      data-inline-question-form>
    @csrf
    @method('PUT')

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-card title="Isi Soal">
                @include('questions.partials.isi-soal', [
                    'question' => $question,
                    'inline' => true,
                    'classLabels' => $classLabels,
                    'selectedClasses' => $selectedClasses,
                ])
            </x-card>

            <x-card title="Opsi Jawaban" data-options-card>
                @include('questions.partials.opsi-jawaban', [
                    'question' => $question,
                ])
            </x-card>
        </div>

        <div class="space-y-6">
            <x-card title="Pengaturan">
                @include('questions.partials.pengaturan', [
                    'question' => $question,
                ])
            </x-card>

            <div class="flex flex-wrap items-center gap-3">
                <x-button type="submit" data-inline-submit>Simpan Perubahan</x-button>
                <x-button type="button" variant="secondary" data-inline-cancel>Batal</x-button>
            </div>

            <p class="text-caption text-secondary">
                Soal lain yang sedang terbuka tidak ikut tertutup. Gunakan
                <span class="font-medium text-primary">Simpan Semua</span> di bawah daftar
                untuk menyimpan beberapa soal sekaligus.
            </p>
        </div>
    </div>
</form>
