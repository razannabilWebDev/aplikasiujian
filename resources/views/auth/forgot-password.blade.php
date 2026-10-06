{{--
  Halaman "Lupa kata sandi?" — DESIGN_SYSTEM.md § 5 (guest) & § 16 (alert).

  Sengaja TIDAK punya input apa pun. Alasan lengkapnya ada di docblock
  `ForgotPasswordController`; ringkasnya dua hal:

    1. Mayoritas akun hasil impor tidak punya email (kolomnya tidak ada di
       template CSV), dan `MAIL_MAILER=log` membuat tautan reset mustahil
       sampai ke penerima. Menampilkan form email yang tidak pernah
       menghasilkan email hanyalah menipu pengguna.
    2. Form "NIS/NIP + email" yang memberi pesan berbeda untuk akun yang
       ada dan yang tidak ada adalah account enumeration: cukup untuk
       memetakan siapa saja yang punya akun di sekolah.

  Halaman ini murni penjelasan jalur resmi, jadi ia tidak bisa
  membocorkan apa pun — berapa pun kali dikunjungi.
--}}
<x-layouts.guest title="Lupa Kata Sandi?"
                 subtitle="Ikuti langkah berikut untuk mendapatkan kembali akses akun Anda">
    <x-alert variant="info" title="Tidak ada tautan reset yang dikirim ke email">
        Kolom email tidak tersedia untuk sebagian besar akun, dan sistem ini
        tidak mengirim pesan otomatis. Penggantian kata sandi dilakukan
        langsung oleh wali kelas atau administrator.
    </x-alert>

    {{-- Daftar langkah. Angka dihitung manual — hanya tiga butir, dan
         penghitung CSS tidak akan bisa memakai warna aksen yang sama
         persis dengan token `brand` di sini. --}}
    <ol class="mt-6 space-y-4">
        <li class="flex gap-3">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand text-caption font-semibold text-white">1</span>
            <div class="text-sm text-secondary">
                <p class="font-medium text-primary">Hubungi wali kelas Anda</p>
                <p class="mt-1">Sebutkan nama lengkap dan NIS/NIP Anda. Jangan
                    pernah menyebarkan kata sandi lama kepada siapa pun,
                    termasuk kepada pengawas ujian.</p>
            </div>
        </li>

        <li class="flex gap-3">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand text-caption font-semibold text-white">2</span>
            <div class="text-sm text-secondary">
                <p class="font-medium text-primary">Administrator menetapkan kata sandi sementara</p>
                <p class="mt-1">Melalui menu <strong class="font-medium text-primary">Kelola Pengguna</strong> &rarr;
                    <strong class="font-medium text-primary">Ubah Kata Sandi</strong>. Kata sandi sementara akan
                    diberikan kepada Anda secara langsung.</p>
            </div>
        </li>

        <li class="flex gap-3">
            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-brand text-caption font-semibold text-white">3</span>
            <div class="text-sm text-secondary">
                <p class="font-medium text-primary">Masuk, lalu ganti kata sandi Anda</p>
                <p class="mt-1">Setelah berhasil masuk, sistem akan langsung
                    menahan seluruh halaman dan membuka form
                    <strong class="font-medium text-primary">Ganti Kata Sandi</strong>.
                    Anda baru bisa memakai sistem setelah kata sandi
                    diganti dengan milik Anda sendiri.</p>
            </div>
        </li>
    </ol>

    <div class="mt-8 flex flex-wrap gap-3">
        <x-button href="{{ route('login') }}">Kembali ke Halaman Masuk</x-button>
    </div>

    {{--
      Catatan terakhir — menutup dua pertanyaan yang paling sering muncul
      sekaligus: kenapa tidak lewat email, dan ke mana perginya akun yang
      tidak sengaja dinonaktifkan.
    --}}
    <p class="mt-6 text-caption text-secondary">
        Akun Anda tidak dinonaktifkan. Jika kata sandi Anda sudah diganti
        administrator tetapi Anda tetap tidak bisa masuk, minta pemeriksaan
        status akun melalui wali kelas.
    </p>
</x-layouts.guest>
