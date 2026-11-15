@php
    $subjectId = (int) old('subject_id', $preselectSubject);
    $category = old('category', session('questions.import.preview.category', ''));
@endphp

<x-layouts.app title="Import Soal dari Word"
               subtitle="Unggah file .docx — format penulisan fleksibel; soal, opsi, dan kunci jawaban diekstrak otomatis.">
    <form method="POST" action="{{ route('questions.import.parse') }}"
          enctype="multipart/form-data" data-import-form>
        @csrf

        {{-- Step 1 — identitas soal (mapel & kategori). --}}
        <x-card title="1 · Informasi Soal">
            <div class="grid gap-4 sm:grid-cols-2">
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

                <div>
                    <x-label name="category">Kategori (Bab / Materi)</x-label>
                    <input type="text" name="category" id="category" maxlength="80"
                           placeholder="mis. Bilangan Bulat"
                           value="{{ $category }}"
                           class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm transition-colors focus:border-brand">
                    @error('category')
                        <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                    @enderror
                </div>
            </div>

            <p class="mt-4 rounded-md bg-muted px-3 py-2.5 text-caption leading-relaxed text-secondary">
                Kategori dan mata pelajaran ini diterapkan ke seluruh soal hasil
                import, tetapi bisa diubah per soal di halaman pratinjau.
            </p>
        </x-card>

        {{-- Step 2 — unggah berkas .docx.
             `@error('file')` → zona unggah diberi outline merah + penanda
             ikon/label supaya bagian yang bermasalah langsung terlihat,
             bukan cuma pesan teks di bawahnya. --}}
        <x-card title="2 · Unggah File Word (.docx)">
            <label data-import-drop
                   for="file"
                   @if ($errors->has('file')) aria-invalid="true" aria-describedby="import-file-error" @endif
                   @class([
                       'group flex cursor-pointer flex-col items-center justify-center gap-2 rounded-lg border-2 border-dashed px-6 py-12 text-center transition-colors',
                       // Error: border merah solid (bukan dashed) + outline
                       // supaya area yang ditolak guru langsung menonjol.
                       'border-danger bg-danger/5 outline-2 outline-danger/40 outline-offset-2'
                           => $errors->has('file'),
                       'border-line bg-neutral hover:border-brand hover:bg-muted/60 data-[dragover=true]:border-brand data-[dragover=true]:bg-brand/5'
                           => ! $errors->has('file'),
                   ])>
                <x-icon name="file-word"
                        @class([
                            'h-10 w-10 transition-colors',
                            'text-danger' => $errors->has('file'),
                            'text-secondary group-hover:text-brand' => ! $errors->has('file'),
                        ]) />
                <span class="font-medium" data-import-label>
                    Seret berkas ke sini, atau <span class="{{ $errors->has('file') ? 'text-danger' : 'text-brand' }}">pilih berkas</span>
                </span>
                <span class="text-caption text-secondary">
                    Format .docx · maksimal 5 MB · template baku tersedia sebagai contoh
                </span>
                {{-- Input aslinya disembunyikan; penandaan error ada pada
                     label/drop-zone di atas, bukan pada input ini. --}}
                <input type="file" name="file" id="file" accept=".docx"
                       data-import-file
                       class="hidden" @if ($errors->has('file')) aria-invalid="true" @endif>
            </label>

            @error('file')
                <div id="import-file-error"
                     role="alert"
                     class="mt-3 flex items-start gap-2 rounded-md border border-danger/40 bg-danger/10 px-3 py-2.5 text-caption text-danger">
                    <x-icon name="warning" class="mt-0.5 h-4 w-4 shrink-0" />
                    {{ $message }}
                </div>
            @enderror
        </x-card>

        {{-- Panduan format: template hanya contoh, variasi umum tetap diterima. --}}
        <x-card title="Format yang Dikenali (Fleksibel)">
            <ul class="grid gap-2 text-sm text-secondary sm:grid-cols-2">
                <li class="flex gap-2">
                    <span class="font-medium text-brand-ink">1.</span>
                    <span>
                        Nomor soal fleksibel: <code class="rounded bg-muted px-1.5 py-0.5 text-primary">1. Teks</code>,
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">1) Teks</code>,
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">1.Teks</code>,
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">Soal 1.</code>,
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">No. 1</code>, atau
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">1 - Teks</code>.
                        Nomor tidak harus berurutan.
                    </span>
                </li>
                <li class="flex gap-2">
                    <span class="font-medium text-brand-ink">2.</span>
                    <span>
                        Opsi: <code class="rounded bg-muted px-1.5 py-0.5 text-primary">A. opsi</code>,
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">A) opsi</code>,
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">(A) opsi</code>,
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">a. opsi</code>, atau
                        tabel 2 kolom (huruf | teks). Huruf A–E.
                    </span>
                </li>
                <li class="flex gap-2">
                    <span class="font-medium text-brand-ink">3.</span>
                    <span>
                        Daftar otomatis Word (Format &gt; Numbering): angka
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">1.</code> untuk soal dan huruf
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">a.</code> untuk opsi ikut dikenali
                        tanpa perlu diketik ulang.
                    </span>
                </li>
                <li class="flex gap-2">
                    <span class="font-medium text-brand-ink">4.</span>
                    Soal tanpa opsi otomatis menjadi <x-badge variant="neutral">Uraian</x-badge>
                </li>
                <li class="flex gap-2">
                    <span class="font-medium text-brand-ink">5.</span>
                    <span>
                        Kunci: <code class="rounded bg-muted px-1.5 py-0.5 text-primary">Kunci Jawaban: B</code> di blok soal,
                        tanda <code class="rounded bg-muted px-1.5 py-0.5 text-primary">(kunci)</code> / <code class="rounded bg-muted px-1.5 py-0.5 text-primary">*</code> / <code class="rounded bg-muted px-1.5 py-0.5 text-primary">✓</code> di baris opsi,
                        atau daftar <code class="rounded bg-muted px-1.5 py-0.5 text-primary">Kunci Jawaban: 1. B, 2. C</code>
                        / <code class="rounded bg-muted px-1.5 py-0.5 text-primary">Kunci Jawaban: B, C</code>.
                    </span>
                </li>
                <li class="flex gap-2">
                    <span class="font-medium text-brand-ink">6.</span>
                    <span>
                        Skor per soal (opsional):
                        <code class="rounded bg-muted px-1.5 py-0.5 text-primary">Skor: 25</code> di blok soal,
                        atau daftar <code class="rounded bg-muted px-1.5 py-0.5 text-primary">Skor: 1. 10, 2. 5</code>
                        / <code class="rounded bg-muted px-1.5 py-0.5 text-primary">Skor: 10, 5</code>
                        di akhir dokumen. Nilai 1–100; tanpa skor memakai nilai bawaan 10.
                    </span>
                </li>
                <li class="flex gap-2">
                    <span class="font-medium text-brand-ink">7.</span>
                    <span>
                        Tabel data dan gambar di dalam blok soal ikut tersimpan —
                        <b>gambar pertama</b> tiap soal yang dipakai.
                    </span>
                </li>
                <li class="flex gap-2">
                    <span class="font-medium text-brand-ink">8.</span>
                    Batas unggah: maksimal <b>100 soal</b> per berkas · berkas maksimal 5 MB
                </li>
            </ul>
            <p class="mt-3 text-caption text-secondary">
                Template baku hanya contoh — Anda tidak wajib menyalinnya persis.
                Teks dibersihkan otomatis dari style tersembunyi bawaan Word dan
                kode berbahaya sebelum disimpan.
            </p>
        </x-card>

        <div class="flex flex-wrap items-center gap-3">
            <x-button type="submit" data-import-submit data-loading-label="Membaca dokumen…">
                <x-icon name="upload" /> Baca &amp; Pratinjau Soal
            </x-button>
            <x-button :href="route('questions.import.template')" variant="secondary">
                <x-icon name="file-word" /> Unduh Template Baku
            </x-button>
            <x-button :href="route('questions.index')" variant="ghost">Batal</x-button>
        </div>

        {{-- Ekspektasi waktu: parsing .docx terjadi di server setelah
             unggahan selesai, jadi guru perlu tahu bahwa menunggu adalah
             normal dan menutup halaman akan membatalkan proses. --}}
        <p class="mt-2 text-caption text-secondary">
            Proses membaca dokumen berjalan di server. Jangan tutup halaman ini
            sampai pratinjau soal tampil.
        </p>
    </form>

    @vite('resources/js/questions/import.js')
</x-layouts.app>