{{--
  Ganti kata sandi sendiri (tasklist 8.6) — DESIGN_SYSTEM.md § 8 (form),
  § 17 (input), § 16 (alert).

  Satu halaman untuk Admin, Guru, dan Siswa. Bentuk formnya meniru
  `users/password.blade.php` (reset oleh admin) supaya dua halaman yang
  menyentuh kata sandi terlihat sebagai satu fitur, bukan dua.

  Dua keadaan ditampilkan di tempat yang sama:

  - `forced` (ditentukan controller, bukan view) = akun ini masih memakai
    sandi orang lain dan sistemnya menahan seluruh halaman lain. Banner
    warning di atas, dan tombol yang ditampilkan hanya Simpan + Keluar.
  - tanpa `forced` = pengguna datang sendiri dari sidebar/topbar, jadi ada
    tombol Batal yang membawanya ke beranda peran.

  Formnya sengaja sama di dua keadaan: langkahnya tidak berbeda, hanya
  urgensi yang berbeda.
--}}
<x-layouts.app title="Ganti Kata Sandi"
               :subtitle="$forced
                   ? 'Akun Anda masih memakai kata sandi awal. Gantilah sebelum memakai sistem.'
                   : 'Perbarui kata sandi akun Anda.'">
    <div class="max-w-xl">
        @if ($forced)
            <x-alert variant="warning" title="Ganti kata sandi untuk melanjutkan">
                Akun ini masih memakai kata sandi yang ditetapkan administrator,
                biasanya kata sandi awal bersama. Seluruh halaman lain akan tetap
                terkunci sampai Anda menggantinya dengan sandi milik Anda sendiri.
                Sandi ini dipakai bersama banyak orang, jadi jangan langsung
                menuliskan kembali yang lama.
            </x-alert>
        @endif

        <form method="POST" action="{{ route('account.password.update') }}" class="mt-6">
            @csrf
            @method('PUT')

            <x-card title="Kata Sandi Anda">
                <div class="space-y-5">
                    <x-input id="current_password"
                             name="current_password"
                             type="password"
                             label="Kata Sandi Saat Ini"
                             required
                             autocomplete="current-password"
                             placeholder="••••••••"
                             input-class="pr-12"
                             :error="$errors->first('current_password')"
                             hint="Sandi yang sedang Anda pakai sekarang — sandi awal untuk akun hasil impor.">
                        <x-slot:trailing>
                            <x-password-toggle target="current_password" />
                        </x-slot:trailing>
                    </x-input>

                    <x-input id="password"
                             name="password"
                             type="password"
                             label="Kata Sandi Baru"
                             required
                             autocomplete="new-password"
                             placeholder="••••••••"
                             input-class="pr-12"
                             :error="$errors->first('password')"
                             hint="Minimal {{ \App\Support\UserProfileRules::MIN_PASSWORD_LENGTH }} karakter, dan harus berbeda dari sandi saat ini.">
                        <x-slot:trailing>
                            <x-password-toggle target="password" />
                        </x-slot:trailing>
                    </x-input>

                    <x-input id="password_confirmation"
                             name="password_confirmation"
                             type="password"
                             label="Konfirmasi Kata Sandi Baru"
                             required
                             autocomplete="new-password"
                             placeholder="••••••••"
                             input-class="pr-12"
                             :error="$errors->first('password_confirmation')">
                        <x-slot:trailing>
                            <x-password-toggle target="password_confirmation" />
                        </x-slot:trailing>
                    </x-input>
                </div>

                {{--
                  Bentuk tombol mengikuti keadaan. Tanpa paksaan ada tombol
                  Batal yang membawa pengguna ke beranda perannya.
                --}}
                <div class="mt-6 flex flex-wrap gap-3">
                    <x-button type="submit" data-loading-label="Menyimpan…">Simpan Kata Sandi Baru</x-button>

                    @unless ($forced)
                        <x-button variant="secondary" href="{{ $cancelUrl }}">Batal</x-button>
                    @endunless
                </div>
            </x-card>
        </form>

        {{--
          Tombol Keluar sengaja berada DI LUAR `<form>` di atas: dua `<form>`
          tidak boleh bersarang, dan peramban akan membuang bentuk dalam
          bentuk begitu saja. Rute logout sendiri berada di allowlist
          `password.changed`, jadi akun yang sandinya tidak diingat tetap
          punya jalan keluar tanpa harus menyelesaikan langkah ini.
        --}}
        @if ($forced)
            <form method="POST" action="{{ route('logout') }}" class="mt-4">
                @csrf
                <x-button variant="secondary" type="submit">Keluar dari Akun</x-button>
            </form>
        @endif

        {{--
          Dua larangan ditulis di halaman, bukan hanya di validasi server:
          mengetahuinya setelah form dikirim jauh lebih menyusahkan daripada
          mengetahuinya sebelum menekan Simpan.
        --}}
        <p class="mt-4 text-caption text-secondary">
            Kata sandi baru tidak boleh sama dengan kata sandi saat ini, dan
            setelah disimpan seluruh sesi di perangkat lain ikut memakai sandi
            baru.
        </p>
    </div>
</x-layouts.app>