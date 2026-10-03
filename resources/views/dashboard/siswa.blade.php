@php
    $user = auth()->user();

    /*
     * Angka dan teks penjelas rata-rata dipisah ke dua variabel supaya
     * atribut Blade tidak memuat ekspresi bertingkat yang mustahil dibaca.
     * Placeholder "Ditentukan guru (Fase 3)" yang sudah tidak relevan sejak
     * auto-grading aktif diganti isinya di sini.
     *
     * `$averageHidden` datang dari controller dan SENGAJA tidak digabung
     * di sini: view tidak ikut memutuskan aturan visibilitas, dia hanya
     * menampilkan hasilnya. Aturannya milik
     * `ExamSession::scoreVisibleToStudent()`.
     */
    $rataRata = $averageScore;

    $petunjukRataRata = match (true) {
        $averageHidden => 'Nilai belum dipublikasikan guru',
        $rataRata !== null => 'Rata-rata dari ujian yang nilainya dipublikasikan',
        default => 'Belum ada ujian yang selesai dan sudah dinilai',
    };
@endphp

<x-layouts.app title="Halo, {{ $user->name }}"
               subtitle="Masuk dengan kode token ujian yang diberikan pengawas.">
    @if ($ongoingCount > 0)
        <x-alert variant="warning" title="Ujian sedang berjalan">
            Anda masih memiliki <strong>{{ $ongoingCount }}</strong> sesi ujian
            yang belum selesai. Lanjutkan dari halaman
            <a href="{{ route('student.exams') }}" class="font-semibold text-info hover:underline">
                Ujian Tersedia
            </a>.
        </x-alert>
    @else
        <x-alert variant="info" title="Siap mengikuti ujian">
            Saat pengawas membagikan kode token, buka halaman
            <a href="{{ route('student.exams') }}" class="font-semibold text-info hover:underline">
                Ujian Tersedia
            </a>
            untuk memasukkan token tersebut.
        </x-alert>
    @endif

    <div class="mt-6 grid gap-6 sm:grid-cols-3">
        <x-stat label="Ujian Tersedia" value="{{ $openExamCount }}" />
        <x-stat label="Sedang Berlangsung" value="{{ $ongoingCount }}" tone="warning" />
        <x-stat label="Sudah Selesai" value="{{ $finishedCount }}" tone="success" />
    </div>

    {{--
      Baris kedua sengaja hanya punya 2 kartu, bukan 3. Kartu "Total
      Pelanggaran" DIHAPUS di sini (keputusan: siswa tidak diberi tahu
      tentang pelanggaran, berlaku di seluruh halaman siswa). Kartu ketiga
      tidak diisi apa pun: "Riwayat Terakhir" di sebelahnya sudah mengarahkan
      siswa ke satu-satunya halaman yang memuat nilai, jadi menambah kartu
      ketiga hanya mengulang tujuan yang sama.
    --}}
    <div class="mt-6 grid gap-6 sm:grid-cols-2">
        {{--
          Rata-rata nilai (PRD § 2F "Visibilitas Nilai").

          Tiga kondisi dibedakan nyata karena ketiganya berarti hal berbeda
          bagi siswa:
            - ada angka    -> rata-rata persentase dari ujian yang nilainya
                              dipublikasikan guru
            - disembunyikan-> "Nilai belum dipublikasikan guru" (nilainya
                              ada, guru yang memilih menahannya)
            - kosong       -> belum ada ujian yang selesai dan sudah dinilai

          Angka memakai satuan "%" karena rata-ratanya dihitung dari
          persentase (`max_score` tiap ujian berbeda), bukan jumlah poin
          mentah.

          Tanpa ikon, sama seperti tiga kartu lainnya di halaman ini: ikon di
          sini akan membuat baris ini terlihat tidak seragam dengan kartu di
          atasnya.
        --}}
        <x-stat label="Rata-rata Nilai"
                :value="$rataRata !== null ? number_format($rataRata, 1, ',', '.').'%' : '—'"
                :hint="$petunjukRataRata"
                :tone="$rataRata !== null ? 'info' : 'neutral'" />
        <x-stat label="Riwayat Terakhir" value="Lihat detail" hint="Halaman Ujian Tersedia → Riwayat Ujian Saya" tone="info" />
    </div>
</x-layouts.app>
