<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Enums\UserRole;
use App\Http\Requests\User\ResetUserPasswordRequest;
use App\Http\Requests\User\StoreUserRequest;
use App\Http\Requests\User\UpdateUserRequest;
use App\Models\User;
use App\Services\UserManagementService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

/**
 * Kelola Pengguna (PRD § 2H). Akses: Admin saja (middleware `role:admin` di
 * routes + UserPolicy). Guru & siswa tidak pernah sampai ke sini.
 *
 * "Hapus" di modul ini berarti MENONAKTIFKAN akun (`is_active = false`),
 * bukan menghapus baris `users`. Alasannya dijelaskan di migrasi
 * `add_is_active_to_users_table` dan `UserManagementService`.
 */
class UserController extends Controller
{
    public function __construct(private readonly UserManagementService $users) {}

    /**
     * Daftar pengguna + pencarian (nama/NIS) + filter peran & status.
     */
    public function index(Request $request): View
    {
        // Flash agar helper old() mengembalikan nilai filter setelah submit
        // form GET (x-input dan <select> merender nilainya lewat old()).
        $request->flash();

        $role = (string) $request->query('role', '');
        $status = (string) $request->query('status', '');
        $search = trim((string) $request->query('q', ''));

        $users = User::query()
            ->when($search !== '', function (Builder $query) use ($search): void {
                $query->where(function (Builder $query) use ($search): void {
                    $query->where('name', 'like', "%{$search}%")
                        ->orWhere('username', 'like', "%{$search}%");
                });
            })
            ->when(
                in_array($role, UserRole::values(), true),
                fn (Builder $query) => $query->where('role', $role),
            )
            ->when(
                $status === 'aktif',
                fn (Builder $query) => $query->where('is_active', true),
            )
            ->when(
                $status === 'nonaktif',
                fn (Builder $query) => $query->where('is_active', false),
            )
            ->orderBy('role')
            ->orderBy('name')
            ->paginate(15)
            ->withQueryString();

        // Jumlah per peran ditampilkan sebagai kartu ringkasan; dihitung dari
        // SELURUH data (bukan hasil filter) supaya tidak berubah saat admin
        // menyaring daftar.
        $summary = [
            'total' => User::query()->count(),
            'admin' => User::query()->where('role', UserRole::Admin->value)->count(),
            'guru' => User::query()->where('role', UserRole::Guru->value)->count(),
            'siswa' => User::query()->where('role', UserRole::Siswa->value)->count(),
        ];

        return view('users.index', [
            'users' => $users,
            'summary' => $summary,
        ]);
    }

    /**
     * Form tambah pengguna.
     */
    public function create(): View
    {
        $this->authorize('create', User::class);

        return $this->form(null);
    }

    /**
     * Simpan pengguna baru.
     */
    public function store(StoreUserRequest $request): RedirectResponse
    {
        $this->authorize('create', User::class);

        $user = $this->users->create($request->validated());

        return redirect()
            ->route('users.index')
            ->with('success', "Pengguna {$user->name} berhasil ditambahkan.");
    }

    /**
     * Form ubah pengguna.
     */
    public function edit(User $user): View
    {
        $this->authorize('update', $user);

        return $this->form($user);
    }

    /**
     * Simpan perubahan profil pengguna (kata sandi tidak diubah di sini).
     */
    public function update(UpdateUserRequest $request, User $user): RedirectResponse
    {
        $this->authorize('update', $user);

        $this->users->update($user, $request->validated());

        return redirect()
            ->route('users.index')
            ->with('success', 'Data pengguna berhasil diperbarui.');
    }

    /**
     * Form reset kata sandi (admin tidak perlu tahu sandi lama).
     */
    public function editPassword(User $user): View
    {
        $this->authorize('resetPassword', $user);

        return view('users.password', ['user' => $user]);
    }

    /**
     * Terapkan kata sandi baru.
     */
    public function resetPassword(ResetUserPasswordRequest $request, User $user): RedirectResponse
    {
        $this->authorize('resetPassword', $user);

        $this->users->resetPassword($user, $request->validated()['password']);

        return redirect()
            ->route('users.index')
            ->with('success', "Kata sandi {$user->name} berhasil direset.");
    }

    /**
     * Nonaktifkan akun (PRD § 2H "hapus" tanpa memusnahkan riwayat).
     */
    public function deactivate(User $user): RedirectResponse
    {
        $this->authorize('deactivate', $user);

        $this->users->deactivate($user);

        return redirect()
            ->route('users.index')
            ->with('success', "Akun {$user->name} dinonaktifkan. Riwayat nilainya tetap tersimpan.");
    }

    /**
     * Aktifkan kembali akun yang dinonaktifkan.
     */
    public function activate(User $user): RedirectResponse
    {
        $this->authorize('activate', $user);

        $this->users->activate($user);

        return redirect()
            ->route('users.index')
            ->with('success', "Akun {$user->name} diaktifkan kembali.");
    }

    /**
     * Data bersama untuk form tambah/ubah.
     */
    private function form(?User $user): View
    {
        return view('users.form', [
            'user' => $user,
            'roles' => UserRole::cases(),
        ]);
    }
}
