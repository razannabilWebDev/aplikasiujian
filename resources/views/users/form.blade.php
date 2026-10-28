{{--
  Form tambah/ubah pengguna (PRD § 2H) — DESIGN_SYSTEM.md § 8 (form),
  § 17 (input).

  Dua mode berbagi satu view: `$user` null = tambah, terisi = ubah.

  Kata sandi hanya muncul di mode TAMBAH. Untuk mengubah sandi pengguna
  yang sudah ada, admin memakai halaman Reset Kata Sandi terpisah — supaya
  edit profil tidak pernah diam-diam menimpa sandi.

  Kelas hanya relevan untuk siswa; `resources/js/users/form.js` menyembunyikan
  fieldnya saat peran bukan siswa. Tanpa JS fieldnya tetap tampil, dan server
  tetap menolak kombinasi yang salah (Guru/Admin tidak menyimpan kelas).
--}}
@php
    use App\Enums\UserRole;

    $editing = isset($user) && $user !== null;
    $name = old('name', $editing ? $user->name : '');
    $username = old('username', $editing ? $user->username : '');
    $email = old('email', $editing ? $user->email : '');
    $roleValue = old('role', $editing ? $user->role->value : UserRole::Siswa->value);
    $className = old('class_name', $editing ? $user->class_name : '');
@endphp

<x-layouts.app :title="$editing ? 'Ubah Pengguna' : 'Tambah Pengguna'"
               :subtitle="$editing
                   ? 'Perbarui identitas dan peran pengguna. Kata sandi direset dari halaman daftar.'
                   : 'Buat akun baru dengan kata sandi awal yang akan diberikan ke pengguna.'">
    <form method="POST"
          action="{{ $editing ? route('users.update', $user) : route('users.store') }}"
          class="max-w-3xl"
          data-user-form>
        @csrf
        @if ($editing)
            @method('PUT')
        @endif

        <x-card title="Identitas Pengguna">
            <div class="space-y-5">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="name" label="Nama Lengkap" :value="$name" required
                             :error="$errors->first('name')" />

                    <x-input name="username" label="NIS / NIP" :value="$username" required
                             input-class="tabular-nums"
                             :error="$errors->first('username')"
                             hint="Dipakai untuk login. Harus unik." />
                </div>

                <x-input name="email" type="email" label="Email (opsional)" :value="$email"
                         :error="$errors->first('email')"
                         hint="Siswa umumnya tidak punya email; boleh dikosongkan." />

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <x-label name="role" required>Peran</x-label>
                        <select name="role" id="role" required data-user-role
                                class="h-11 w-full rounded-md border bg-neutral px-3 text-sm transition-colors focus:border-brand @error('role') border-danger @else border-line @enderror">
                            @foreach ($roles as $role)
                                <option value="{{ $role->value }}" @selected($roleValue === $role->value)>
                                    {{ $role->label() }}
                                </option>
                            @endforeach
                        </select>
                        @error('role')
                            <p class="mt-1.5 text-caption text-danger">{{ $message }}</p>
                        @enderror
                    </div>

                    <div data-user-class>
                        <x-label name="class_name">Kelas</x-label>
                        <x-input name="class_name" :value="$className"
                                 placeholder="contoh: X-A"
                                 :error="$errors->first('class_name')"
                                 hint="Wajib untuk siswa; dipakai mencocokkan ujian." />
                    </div>
                </div>
            </div>
        </x-card>

        @unless ($editing)
            <x-card title="Kata Sandi Awal" class="mt-6">
                <div class="grid gap-4 sm:grid-cols-2">
                    <x-input name="password" type="password" label="Kata Sandi" required
                             autocomplete="new-password"
                             :error="$errors->first('password')"
                             hint="Minimal {{ \App\Support\UserProfileRules::MIN_PASSWORD_LENGTH }} karakter." />

                    <x-input name="password_confirmation" type="password" label="Konfirmasi Kata Sandi" required
                             autocomplete="new-password" />
                </div>
            </x-card>
        @endunless

        <div class="mt-6 flex flex-wrap gap-3">
            <x-button type="submit" data-loading-label="Menyimpan…">{{ $editing ? 'Simpan Perubahan' : 'Simpan Pengguna' }}</x-button>
            <x-button :href="route('users.index')" variant="secondary">Batal</x-button>
        </div>
    </form>

    @vite('resources/js/users/form.js')
</x-layouts.app>
