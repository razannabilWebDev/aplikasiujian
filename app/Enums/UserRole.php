<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Peran pengguna (PRD § 4H — RBAC).
 *
 * Dipakai lewat Gate/Policy, BUKAN pengecekan `$user->role == 'admin'`
 * langsung di dalam view blade (skills/laravel_rbac.md).
 */
enum UserRole: string
{
    case Admin = 'admin';
    case Guru = 'guru';
    case Siswa = 'siswa';

    /**
     * Label ramah untuk ditampilkan di UI.
     */
    public function label(): string
    {
        return match ($this) {
            self::Admin => 'Administrator',
            self::Guru => 'Guru',
            self::Siswa => 'Siswa',
        };
    }

    /**
     * Role yang diizinkan masuk ke area yang diberi middleware `role:...`.
     */
    public static function forDashboard(): array
    {
        return [self::Admin->value, self::Guru->value, self::Siswa->value];
    }

    /**
     * @return array<int, string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
