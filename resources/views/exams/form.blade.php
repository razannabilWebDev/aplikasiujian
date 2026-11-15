@php
    $user = auth()->user();
    $editing = isset($exam);
    // Ujian yang sudah punya sesi siswa: jadwal/mapel/soal terkunci.
    $locked = $editing && $exam->sessions()->exists();

    $title = old('title', $editing ? $exam->title : '');
    $subjectId = (int) old('subject_id', $editing ? $exam->subject_id : 0);
    $description = old('description', $editing && $exam->description ? $exam->description : '');
    $duration = old('duration_minutes', $editing ? $exam->duration_minutes : 90);
    $start = old('start_time', $editing && $exam->start_time ? $exam->start_time->format('Y-m-d\TH:i') : '');
    $end = old('end_time', $editing && $exam->end_time ? $exam->end_time->format('Y-m-d\TH:i') : '');
    $maxViolations = old('max_violations', $editing ? $exam->max_violations : 3);
    // KKM boleh kosong: null berarti "belum ditetapkan", bukan 0 (lihat
    // ResultStatus::NoKkm). Karena itu string kosong dipertahankan utuh,
    // bukan diubah jadi 0 lewat (int).
    $passingScore = old('passing_score', $editing ? $exam->passing_score : '');
    $randomQuestions = (bool) old('random_questions', $editing ? $exam->random_questions : false);
    $randomOptions = (bool) old('random_options', $editing ? $exam->random_options : false);
    $showScore = (bool) old('show_score', $editing ? $exam->show_score : true);

    // Paket soal: pilihan lama (validasi gagal) > paket tersimpan > kosong.
    $selectedIds = array_map('intval', (array) old('question_ids', $editing ? $exam->questions->pluck('id')->all() : []));
    $pointsOld = old('points', []);

    /*
     * Label zona waktu untuk jadwal. DITURUNKAN dari config, bukan ditulis
     * statis, supaya tidak bisa melenceng dari `.env`.
     *
     * Penting: `<input type="datetime-local">` mengirim string jam dinding
     * TANPA zona (`2026-10-02T17:00`), lalu `Carbon::parse()` membacanya
     * sebagai `config('app.timezone')`. Karena itu jam yang diketik guru
     * bisa dibandingkan dengan `now()` dalam zona yang berbeda beberapa
     * jam -- tampilan terlihat benar (input = output) tapi status ujian
     * salah. Karena itu zona yang dipakai ditulis terbuka di sini.
     */
    $zoneName = (string) config('app.timezone');
    $zoneAbbr = now()->format('T');
    $zoneOffset = ((int) now()->offsetHours >= 0 ? '+' : '-').abs((int) now()->offsetHours);
    $zoneHint = sprintf('Semua waktu memakai zona %s (%s, UTC%s).', $zoneName, $zoneAbbr, $zoneOffset);
@endphp

<x-layouts.app :title="$editing ? 'Ubah Ujian' : 'Buat Ujian'"
               :subtitle="'Kelola jadwal, token PIN, dan paket soal.'">
    <form method="POST"
          action="{{ $editing ? route('exams.update', $exam) : route('exams.store') }}"
          data-exam-form>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <div class="grid gap-6 lg:grid-cols-3">
            <div class="space-y-6 lg:col-span-2">
                {{-- ================== INFORMASI UJIAN ==================== --}}
                <x-card title="Informasi Ujian">
                    <div class="space-y-5">
                        <div>
                            <x-label name="title" required>Judul Ujian</x-label>
                            <input type="text" name="title" id="title" required maxlength="150"
                                   placeholder="mis. Ulangan Harian Matematika"
                                   value="{{ $title }}"
                                   class="h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand @error('title') border-danger @else border-line @enderror">
                            @error('title')
                                <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        <div>
                            <x-label name="subject_id" required>Mata Pelajaran</x-label>
                            @if ($locked)
                                <p class="rounded-md border border-line bg-muted/40 px-3 py-2.5 text-sm">
                                    {{ $exam->subject?->name }}
                                </p>
                                <p class="mt-1.5 text-caption text-secondary">
                                    Mata pelajaran terkunci karena ujian sudah berjalan.
                                </p>
                            @else
                                <select name="subject_id" id="subject_id" data-exam-subject required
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
                            @endif
                        </div>

                        <div>
                            <x-label name="description">Deskripsi (opsional)</x-label>
                            <textarea name="description" id="description" rows="3" maxlength="2000"
                                      placeholder="Petunjuk singkat untuk siswa…"
                                      class="w-full rounded-md border border-line bg-neutral px-3 py-2 text-sm transition-colors focus:border-brand">{{ $description }}</textarea>
                            @error('description')
                                <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                            @enderror
                        </div>

                        {{-- Kelas tujuan (PRD § 2D). Terpisah dari kelas pada
                             tiap soal: satu paket ujian boleh dipakai beberapa
                             kelas, jadi tidak bisa diturunkan dari soal. --}}
                        <div>
                            <x-class-picker :labels="$classLabels"
                                            :selected="$selectedClasses"
                                            :locked="$locked" />
                        </div>
                    </div>
                </x-card>

                {{-- ================== JADWAL & DURASI ==================== --}}
                <x-card title="Jadwal & Durasi">
                    @if ($locked)
                        <div class="grid gap-4 text-sm sm:grid-cols-3">
                            <div>
                                <p class="text-caption font-medium uppercase tracking-wider text-secondary">Waktu Mulai</p>
                                <p class="mt-1 font-medium">{{ $exam->start_time->format('d M Y H:i') }}</p>
                            </div>
                            <div>
                                <p class="text-caption font-medium uppercase tracking-wider text-secondary">Batas Akhir</p>
                                <p class="mt-1 font-medium">{{ $exam->end_time->format('d M Y H:i') }}</p>
                            </div>
                            <div>
                                <p class="text-caption font-medium uppercase tracking-wider text-secondary">Durasi</p>
                                <p class="mt-1 font-medium">{{ $exam->duration_minutes }} menit</p>
                            </div>
                        </div>
                        <p class="mt-2 text-caption text-secondary">{{ $zoneHint }}</p>
                        <p class="mt-4 rounded-md bg-warning/10 px-3 py-2 text-caption text-warning">
                            Jadwal dan durasi hanya bisa diubah sebelum ujian mulai.
                        </p>
                    @else
                        <div class="grid gap-4 sm:grid-cols-2">
                            <div>
                                <x-label name="start_time" required>Waktu Mulai</x-label>
                                <input type="datetime-local" name="start_time" id="start_time" required
                                       value="{{ $start }}"
                                       class="h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand @error('start_time') border-danger @else border-line @enderror">
                                @error('start_time')
                                    <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                            <div>
                                <x-label name="end_time" required>Batas Akhir</x-label>
                                <input type="datetime-local" name="end_time" id="end_time" required
                                       value="{{ $end }}"
                                       class="h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand @error('end_time') border-danger @else border-line @enderror">
                                @error('end_time')
                                    <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                        <p class="mt-2 text-caption text-secondary">
                            {{ $zoneHint }}
                            Waktu yang diketik guru dibandingkan langsung dengan jam
                            server pada zona ini.
                        </p>
                        <div class="mt-4 max-w-xs">
                            <x-label name="duration_minutes" required>Durasi (Menit)</x-label>
                            <input type="number" name="duration_minutes" id="duration_minutes"
                                   min="5" max="600" required value="{{ $duration }}"
                                   class="h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand @error('duration_minutes') border-danger @else border-line @enderror">
                            @error('duration_minutes')
                                <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                            @enderror
                            <p class="mt-1.5 text-caption text-secondary">
                                Waktu mengerjakan per siswa dihitung sejak sesi dimulai.
                            </p>
                        </div>
                    @endif
                </x-card>

                {{-- ================ PILIH SOAL (BANK SOAL) ================ --}}
                @if ($locked)
                    <x-card title="Paket Soal (Terkunci)">
                        <ol class="space-y-2">
                            @foreach ($exam->questions as $question)
                                <li class="flex items-start gap-3 rounded-md border border-line bg-muted/40 p-3">
                                    <span class="mt-0.5 flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-brand/10 text-caption font-bold text-brand-ink"
                                          aria-hidden="true">{{ $loop->iteration }}</span>
                                    <span class="min-w-0 flex-1">
                                        <span class="line-clamp-2 block text-sm leading-relaxed">
                                            {!! \App\Support\HtmlSanitizer::display($question->text) !!}
                                        </span>
                                        <span class="mt-1 block text-caption text-secondary">
                                            {{ $question->subject?->name }} · {{ $question->pivot->points }} poin
                                        </span>
                                    </span>
                                </li>
                            @endforeach
                        </ol>
                        <p class="mt-4 rounded-md bg-warning/10 px-3 py-2 text-caption text-warning">
                            Paket soal terkunci karena ujian sudah berjalan.
                        </p>
                    </x-card>
                @else
                    <x-card title="Pilih Soal (Bank Soal)">
                        <p class="mb-4 text-sm text-secondary">
                            Centang soal yang masuk ke ujian; poin per soal bisa diubah. Soal yang tampil:
                            @if ($user->isGuru()) milik Anda dan guru pengampu mapel yang sama @endif dari bank soal.
                        </p>

                        {{-- Filter kelas: hanya menyaring tampilan, tidak mengubah
                             pilihan yang sudah dicentang. Soal tanpa penandaan
                             kelas tetap tampil karena berlaku untuk semua
                             kelas.

                             Sengaja TANPA `name` — ini kendali tampilan, bukan
                             input yang boleh sampai ke server. Kalau ikut
                             bernama, field ini ikut terkirim pada setiap POST
                             walaupun tidak ada artinya. --}}
                        @if ($classLabels !== [])
                            <div class="mb-4 max-w-xs">
                                <x-label name="question-class-filter">Tampilkan Kelas</x-label>
                                <select id="question-class-filter"
                                        data-question-class-filter
                                        class="h-11 w-full rounded-md border border-line bg-neutral px-3 text-sm focus:border-brand">
                                    <option value="">Semua kelas</option>
                                    @foreach ($classLabels as $classLabel)
                                        <option value="{{ $classLabel }}">{{ $classLabel }}</option>
                                    @endforeach
                                </select>
                            </div>
                        @endif

                        <p class="mb-4 text-sm font-medium">
                            <span data-selected-count>0</span> soal terpilih · total
                            <span data-selected-total>0</span> poin
                        </p>

                        <div class="space-y-2">
                            @forelse ($questions as $question)
                                @php
                            // Label kelas per soal, untuk badge di baris dan
                            // untuk filter klien (data-classes). Sudah dinormalisasi
                            // supaya persis sama dengan isi select filter di bawah.
                            $rowClasses = \App\Support\ClassLabel::normalizeMany(
                                $question->classTags->pluck('class_name')->all(),
                            );
                        @endphp
                        <div data-question-row
                             data-subject="{{ $question->subject_id }}"
                             data-classes="{{ implode(',', $rowClasses) }}"
                             class="rounded-md border border-line bg-neutral p-3">
                            <div class="flex items-start gap-3">
                                <input type="checkbox"
                                       name="question_ids[]" value="{{ $question->id }}"
                                       data-question-check
                                       class="mt-1 h-4 w-4 shrink-0 accent-brand"
                                       @checked(in_array($question->id, $selectedIds, true))>
                                <span class="min-w-0 flex-1">
                                    <span class="line-clamp-2 block text-sm leading-relaxed">
                                        {!! \App\Support\HtmlSanitizer::display($question->text) !!}
                                    </span>
                                    <span class="mt-1 flex flex-wrap items-center gap-x-2 gap-y-1 text-caption text-secondary">
                                        <span>{{ $question->subject?->name }}</span>
                                        {{-- Soal milik guru pengampu lain (PRD § 4H):
                                             asalnya ditampilkan supaya guru tahu
                                             soal ini bukan miliknya — ia hanya
                                             bisa MEMAKAINYA di ujian, bukan
                                             mengeditnya di Bank Soal. --}}
                                        @if ($user->isGuru() && $question->created_by !== $user->id)
                                            <span>· dari: {{ $question->creator?->name ?? '—' }}</span>
                                        @endif
                                        @if ($question->category)
                                            <span>· {{ $question->category }}</span>
                                        @endif
                                        @if ($rowClasses !== [])
                                            @foreach ($rowClasses as $rowClass)
                                                <x-badge variant="info">{{ $rowClass }}</x-badge>
                                            @endforeach
                                        @else
                                            <span>· Semua kelas</span>
                                        @endif
                                        @if ($question->isMultipleChoice())
                                            <x-badge variant="primary">PG</x-badge>
                                        @else
                                            <x-badge variant="neutral">Uraian</x-badge>
                                        @endif
                                    </span>
                                </span>
                                        <label class="flex shrink-0 items-center gap-2">
                                            <span class="text-caption text-secondary">Poin</span>
                                            <input type="number" data-question-points
                                                   name="points[{{ $question->id }}]"
                                                   value="{{ $pointsOld[$question->id] ?? $question->default_points }}"
                                                   min="1" max="100"
                                                   class="h-9 w-20 rounded-md border border-line bg-neutral px-2 text-center text-sm transition-colors focus:border-brand">
                                        </label>
                                    </div>
                                </div>
                            @empty
                                <p class="rounded-md bg-warning/10 px-3 py-3 text-sm text-warning">
                                    Belum ada soal di bank soal
                                    @if ($user->isGuru()) untuk Anda @endif. Tambahkan dulu lewat halaman Bank Soal.
                                </p>
                            @endforelse
                        </div>

                        @error('question_ids')
                            <p class="mt-3 text-caption text-danger">{{ $message }}</p>
                        @enderror

                        <p class="mt-4 text-caption text-secondary">
                            Soal yang dipilih harus satu mata pelajaran dengan ujian; urutan tampil mengikuti
                            urutan centang. Pilih mapel ujian di atas untuk menampilkan bank soalnya.
                        </p>
                    </x-card>
                @endif
            </div>

            <div class="space-y-6">
                {{-- ==================== KONFIGURASI ======================= --}}
                <x-card title="Konfigurasi Ujian">
                    <div class="space-y-4">
                        <div>
                            <input type="hidden" name="random_questions" value="0">
                            <label class="flex cursor-pointer items-start gap-2.5">
                                <input type="checkbox" name="random_questions" value="1"
                                       class="mt-0.5 h-4 w-4 accent-brand" @checked($randomQuestions)>
                                <span>
                                    <span class="block text-sm font-medium">Acak urutan soal</span>
                                    <span class="block text-caption text-secondary">
                                        Urutan soal diacak dan berbeda untuk tiap sesi siswa.
                                    </span>
                                </span>
                            </label>
                        </div>

                        <div>
                            <input type="hidden" name="random_options" value="0">
                            <label class="flex cursor-pointer items-start gap-2.5">
                                <input type="checkbox" name="random_options" value="1"
                                       class="mt-0.5 h-4 w-4 accent-brand" @checked($randomOptions)>
                                <span>
                                    <span class="block text-sm font-medium">Acak posisi opsi jawaban</span>
                                    <span class="block text-caption text-secondary">
                                        Posisi A/B/C/D diacak per siswa; kunci jawaban tetap tersimpan benar.
                                    </span>
                                </span>
                            </label>
                        </div>

                        <div>
                            <input type="hidden" name="show_score" value="0">
                            <label class="flex cursor-pointer items-start gap-2.5">
                                <input type="checkbox" name="show_score" value="1"
                                       class="mt-0.5 h-4 w-4 accent-brand" @checked($showScore)>
                                <span>
                                    <span class="block text-sm font-medium">Tampilkan nilai ke siswa</span>
                                    <span class="block text-caption text-secondary">
                                        Matikan untuk menyembunyikan nilai sampai rekap (Fase 3).
                                    </span>
                                </span>
                            </label>
                        </div>
                    </div>

                    <div class="mt-5">
                        <x-label name="max_violations">Batas Pelanggaran (Ambang Tanda)</x-label>
                        <input type="number" name="max_violations" id="max_violations"
                               min="1" max="20" value="{{ $maxViolations }}"
                               class="h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand @error('max_violations') border-danger @else border-line @enderror">
                        @error('max_violations')
                            <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                        @enderror
                        <p class="mt-1.5 text-caption text-secondary">
                            Dipakai sebagai ambang tandai di laporan pengawas — tidak pernah ditampilkan ke siswa.
                        </p>
                    </div>

                    {{--
                      KKM (Kriteria Ketercapaian Minimum) — dipakai rekap nilai
                      untuk memberi status Lulus / Remidial (DESIGN_SYSTEM.md § 13).

                      TERKUNCI begitu ujian punya sesi siswa, sama seperti
                      jadwal & paket soal: menaikkan KKM setelah ujian selesai
                      akan mengubah status Lulus menjadi Remidial untuk siswa
                      yang sudah mengikuti ujian — penilaian retroactive tidak
                      boleh mungkin terjadi.
                    --}}
                    <div class="mt-5">
                        <x-label name="passing_score">KKM (Persen)</x-label>
                        @if ($locked)
                            <p class="flex h-11 items-center rounded-md border border-line bg-muted/40 px-3 text-sm">
                                {{ $passingScore === null || $passingScore === '' ? 'Belum ditetapkan' : $passingScore.'%' }}
                            </p>
                            <p class="mt-1.5 text-caption text-secondary">
                                KKM terkunci karena ujian sudah punya sesi siswa.
                            </p>
                        @else
                            <input type="number" name="passing_score" id="passing_score"
                                   min="0" max="100" step="0.5"
                                   placeholder="mis. 75"
                                   value="{{ $passingScore }}"
                                   class="h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand @error('passing_score') border-danger @else border-line @enderror">
                            @error('passing_score')
                                <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                            @enderror
                            <p class="mt-1.5 text-caption text-secondary">
                                Batas nilai untuk berstatus Lulus di rekap nilai. Kosongkan
                                bila belum ditetapkan — kolom Status akan menampilkan
                                <em>Tanpa KKM</em>, bukan menganggap siswa tidak lulus.
                            </p>
                        @endif
                    </div>

                    <div class="mt-5">
                        <x-label>Token PIN</x-label>
                        @if ($editing)
                            <code class="rounded-md bg-muted px-2.5 py-1.5 text-label font-semibold tracking-widest text-brand-ink">
                                {{ $exam->token }}
                            </code>
                            <p class="mt-1.5 text-caption text-secondary">Kode 6 karakter yang dibagikan ke siswa.</p>
                        @else
                            <p class="rounded-md border border-dashed border-line bg-muted/40 px-3 py-2.5 text-sm text-secondary">
                                Dibuat otomatis (6 karakter) saat ujian disimpan.
                            </p>
                        @endif
                    </div>
                </x-card>

                <div class="flex flex-wrap gap-3">
                    <x-button type="submit" data-loading-label="Menyimpan…">{{ $editing ? 'Simpan Perubahan' : 'Buat Ujian' }}</x-button>
                    <x-button :href="route('exams.index')" variant="secondary">Batal</x-button>
                </div>
            </div>
        </div>
    </form>

    @unless ($locked)
        @vite('resources/js/exams/form.js')
    @endunless
</x-layouts.app>