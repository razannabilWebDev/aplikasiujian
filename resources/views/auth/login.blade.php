<x-layouts.guest title="Masuk" subtitle="Gunakan NIS/NIP dan kata sandi Anda">
    <form method="POST" action="{{ route('login.store') }}" class="space-y-5">
        @csrf

        <x-input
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

        <x-input
            name="password"
            label="Kata Sandi"
            type="password"
            autocomplete="current-password"
            required
            placeholder="••••••••"
            :error="$errors->first('password')"
        />

        <label class="flex items-center gap-2 text-sm text-secondary">
            <input type="checkbox" name="remember" value="1"
                   class="h-4 w-4 rounded border-line text-tertiary focus:ring-tertiary">
            Ingat saya
        </label>

        <x-button type="submit" class="w-full">Masuk</x-button>
    </form>

    {{-- Akun demo dibuat oleh DatabaseSeeder (Fase 0 - Fondasi) --}}
    <div class="mt-6 rounded-md border border-line bg-surface p-4 text-label text-secondary">
        <p class="font-semibold text-primary">Akun demo</p>
        <ul class="mt-2 space-y-1">
            <li>Admin · <code>admin</code></li>
            <li>Guru · <code>guru</code></li>
            <li>Siswa · <code>siswa</code></li>
        </ul>
        <p class="mt-2">Kata sandi: <code>password</code></p>
    </div>
</x-layouts.guest>
