@props([
    'labels' => [],
])

@php
    /*
    | Sel "Kelas" untuk tabel daftar Bank Soal dan daftar Ujian.
    |
    | Kolom kosong ditampilkan sebagai "Semua kelas" (text-secondary), bukan
    | tetap kosong: guru harus bisa membedakan "berlaku untuk semua kelas"
    | dari "belum diisi". `ClassLabel::normalizeMany` dipakai di sini supaya
    | label yang tampil persis sama bentuknya dengan yang tersimpan —
    | termasuk urutan, yang rapi karena pivot selalu ditulis terurut.
    */
    use App\Support\ClassLabel;

    $list = ClassLabel::normalizeMany($labels);
@endphp

@if ($list === [])
    <span class="text-secondary">{{ ClassLabel::EMPTY_HINT }}</span>
@else
    <div class="flex flex-wrap gap-1">
        @foreach ($list as $label)
            <x-badge variant="info">{{ $label }}</x-badge>
        @endforeach
    </div>
@endif