{{--
  Reset kata sandi (PRD § 2H) — DESIGN_SYSTEM.md § 8 (form), § 17 (input).

  Admin menetapkan kata sandi baru TANPA mengetahui yang lama. Halaman ini
  terpisah dari form ubah profil supaya reset tidak pernah menjadi efek
  samping tak sengaja dari menyunting nama.

  Bahasa peringatannya diperjelas sejak 8.6: reset sekarang benar-benar
  berarti "akun ini terkunci sampai pemiliknya mengganti sandinya sendiri"
  (`must_change_password`), bukan sekadar anjuran. Menyebutnya di sini
  penting karena admin adalah satu-satunya pihak yang bisa menjelaskan
  langkah berikutnya kepada siswanya.
--}}
<x-layouts.app title="Reset Kata Sandi"
               :subtitle="'Tetapkan kata sandi baru untuk '.$user->name.'.'">
    <div class="max-w-xl">
        <x-alert variant="warning" title="Kata sandi lama tidak diperlukan">
            Anda menetapkan kata sandi baru langsung kepada <strong>{{ $user->name }}</strong>
            ({{ $user->username }}). Sejak disimpan, akunnya akan <strong>terkunci</strong> —
            ia hanya bisa membuka form <strong>Ganti Kata Sandi</strong> setelah masuk,
            sampai menggantinya dengan sandi miliknya sendiri. Beritahukan langkah itu
            kepadanya bersama kata sandi barunya.
        </x-alert>

        <form method="POST"
              action="{{ route('users.password.update', $user) }}"
              class="mt-6">
            @csrf
            @method('PUT')

            <x-card title="Kata Sandi Baru">
                <div class="space-y-5">
                    <x-input name="password" type="password" label="Kata Sandi Baru" required
                             autocomplete="new-password"
                             :error="$errors->first('password')"
                             hint="Minimal {{ \App\Support\UserProfileRules::MIN_PASSWORD_LENGTH }} karakter." />

                    <x-input name="password_confirmation" type="password" label="Konfirmasi Kata Sandi Baru" required
                             autocomplete="new-password" />
                </div>
            </x-card>

            <div class="mt-6 flex flex-wrap gap-3">
                <x-button type="submit" data-loading-label="Menyimpan…">Simpan Kata Sandi Baru</x-button>
                <x-button :href="route('users.index')" variant="secondary">Batal</x-button>
            </div>
        </form>
    </div>
</x-layouts.app>
