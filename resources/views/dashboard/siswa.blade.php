@php
    $user = auth()->user();
@endphp

<x-layouts.app title="Halo, {{ $user->name }}"
               subtitle="Masuk dengan kode token ujian yang diberikan pengawas.">
    @if ($ongoingCount > 0)
        <x-alert variant="warning" title="Ujian sedang berjalan">
            Anda masih memiliki <strong>{{ $ongoingCount }}</strong> sesi ujian
            yang belum selesai. Lanjutkan dari halaman
            <a href="{{ route('student.exams') }}" class="font-semibold text-tertiary hover:underline">
                Ujian Tersedia
            </a>.
        </x-alert>
    @else
        <x-alert variant="info" title="Siap mengikuti ujian">
            Saat pengawas membagikan kode token, buka halaman
            <a href="{{ route('student.exams') }}" class="font-semibold text-tertiary hover:underline">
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
      tentang pelanggaran, berlaku di seluruh halaman siswa). Kartu
      ketiga tidak diisi placeholder lain karena tidak ada metrik lain
      yang layak tampil sebelum auto-grading ada.
    --}}
    <div class="mt-6 grid gap-6 sm:grid-cols-2">
        <x-stat label="Rata-rata Nilai" :value="$averageScore !== null ? $averageScore : '—'" hint="Ditentukan guru (Fase 3)" :tone="$averageScore !== null ? 'tertiary' : 'neutral'" />
        <x-stat label="Riwayat Terakhir" value="Lihat detail" hint="Halaman Ujian Tersedia → Riwayat Ujian Saya" tone="tertiary" />
    </div>
</x-layouts.app>
