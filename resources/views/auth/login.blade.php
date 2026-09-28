{{--
  Formulir masuk — DESIGN_SYSTEM.md § 5.

  Kontrak yang dikunci test (`tests/Feature/Auth/LoginTest.php`):
  label "NIS / NIP" HARUS tetap terlihat sebagai teks. Jangan diubah jadi
  "Username" atau "Email" walaupun lebih pendek.

  Kolom `password` diberi `id` supaya tombol lihat/sembunyikan punya target
  yang eksplisit lewat `aria-controls`. Tombol itu murni presentasional dan
  tidak boleh mencuri atribut `name` yang dikirim ke server — makanya ia
  `type="button"`, bukan submit.
--}}
<x-layouts.guest title="Masuk" subtitle="Gunakan NIS/NIP dan kata sandi Anda">
    <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
        @csrf

        <x-input
            id="username"
            name="username"
            label="NIS / NIP"
            type="text"
            autocomplete="username"
            autocapitalize="none"
            spellcheck="false"
            autofocus
            required
            placeholder="contoh: 24001"
            :error="$errors->first('username')"
        />

        <div>
            <x-input
                id="password"
                name="password"
                label="Kata Sandi"
                type="password"
                autocomplete="current-password"
                required
                placeholder="••••••••"
                input-class="pr-12"
                :error="$errors->first('password')"
            >
                {{-- Tombol lihat/sembunyikan kata sandi — murni presentasional.
                     Ia hanya menukar `type`, tidak pernah menyentuh `name`
                     yang dikirim ke server. Ditampilkan lewat slot `trailing`
                     komponen input supaya posisinya menimpa field itu sendiri
                     (lihat `components/input.blade.php`). Perilaku: 
                     `resources/js/auth/password-toggle.js`. --}}
                <x-slot:trailing>
                    <button type="button"
                            data-password-toggle="password"
                            aria-controls="password"
                            aria-label="Tampilkan kata sandi"
                            class="absolute inset-y-1 right-1 flex w-9 items-center justify-center rounded-md text-secondary transition-colors hover:bg-muted hover:text-primary">
                        <svg data-password-icon="hidden" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"
                             aria-hidden="true" class="h-5 w-5">
                            <path d="M2.5 12S6 5.5 12 5.5 21.5 12 21.5 12 18 18.5 12 18.5 2.5 12 2.5 12Z"/>
                            <circle cx="12" cy="12" r="3"/>
                        </svg>
                        <svg data-password-icon="visible" viewBox="0 0 24 24" fill="none" stroke="currentColor"
                             stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round"
                             aria-hidden="true" class="hidden h-5 w-5">
                            <path d="M4 4l16 16"/>
                            <path d="M9.9 5.8A9.6 9.6 0 0 1 12 5.5c6 0 9.5 6.5 9.5 6.5a17 17 0 0 1-2.7 3.5"/>
                            <path d="M6.3 7.8A16.7 16.7 0 0 0 2.5 12S6 18.5 12 18.5c1.3 0 2.5-.3 3.5-.8"/>
                            <path d="M9.9 9.9a3 3 0 0 0 4.2 4.2"/>
                        </svg>
                    </button>
                </x-slot:trailing>
            </x-input>

            <div class="mt-2 flex items-center justify-between gap-3">
                <label class="flex cursor-pointer items-center gap-2 text-sm text-secondary">
                    <input type="checkbox" name="remember" value="1"
                           class="h-4 w-4 rounded border-line text-brand focus:ring-brand">
                    Ingat saya
                </label>

                {{--
                  "Lupa kata sandi?" sengaja TIDAK menjadi tautan. Rute
                  reset kata sandi belum ada di proyek ini, dan
                  DESIGN_SYSTEM.md § 5 hanya menyebutnya sebagai
                  affordance visual. Mengaktifkannya berarti menambah
                  route + controller + konfigurasi mail — perubahan
                  backend yang di luar cakupan migrasi UI. Teks nonaktif
                  lebih jujur daripada tautan yang berakhir di 404.
                --}}
                <span class="text-caption text-secondary/70 select-none"
                      aria-disabled="true"
                      title="Belum tersedia">Lupa kata sandi?</span>
            </div>
        </div>

        <x-button type="submit" class="w-full">Masuk</x-button>
    </form>

    {{-- Akun demo dibuat oleh DatabaseSeeder (Fase 0 - Fondasi) --}}
    <div class="mt-6 rounded-md border border-line bg-muted p-4 text-caption text-secondary">
        <p class="font-semibold text-primary">Akun demo</p>
        <ul class="mt-2 space-y-1">
            <li>Admin · <code>admin</code></li>
            <li>Guru · <code>guru</code></li>
            <li>Siswa · <code>siswa</code></li>
        </ul>
        <p class="mt-2">Kata sandi: <code>password</code></p>
    </div>
</x-layouts.guest>
