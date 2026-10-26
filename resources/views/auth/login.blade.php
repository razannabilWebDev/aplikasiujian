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
                {{-- Tombol lihat/sembunyikan kata sandi — komponen bersama dengan
                     form ganti kata sandi (8.6). Murni presentasional: ia hanya
                     menukar `type`, tidak pernah menyentuh `name` yang dikirim
                     ke server. --}}
                <x-slot:trailing>
                    <x-password-toggle target="password" />
                </x-slot:trailing>
            </x-input>

            <div class="mt-2 flex items-center justify-between gap-3">
                <label class="flex cursor-pointer items-center gap-2 text-sm text-secondary">
                    <input type="checkbox" name="remember" value="1"
                           class="h-4 w-4 rounded border-line text-brand focus:ring-brand">
                    Ingat saya
                </label>

                {{--
                  "Lupa kata sandi?" — tautan nyata sejak 8.6. Halamannya
                  hanya menjelaskan jalur resmi (wali kelas / admin
                  mengganti lewat Kelola Pengguna), tanpa form apa pun,
                  jadi tidak ada isian yang bisa dipakai untuk menebak
                  keberadaan akun.
                --}}
                <a href="{{ route('password.request') }}"
                   class="text-caption text-secondary hover:text-brand-ink">
                    Lupa kata sandi?
                </a>
            </div>
        </div>

        <x-button type="submit" class="w-full" data-loading-label="Memeriksa…">Masuk</x-button>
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
