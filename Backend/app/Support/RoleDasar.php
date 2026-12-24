<?php

namespace App\Support;

use App\Models\Admin;
use App\Models\Player;
use App\Models\User;

class RoleDasar
{
    public const ADMIN = 'admin';

    public const PLAYER = 'player';

    public const DAFTAR = [self::ADMIN, self::PLAYER];

    public const PESAN_ROLE_DASAR = 'Role user hanya bisa admin atau player.';

    public const PESAN_ADMIN_TERAKHIR = 'Minimal harus ada satu Admin Platform aktif.';

    public static function jumlahAdminAktif(): int
    {
        return User::role(self::ADMIN)->where('status', 'aktif')->count();
    }

    public static function adminAktifTerakhir(User $user): bool
    {
        return $user->hasRole(self::ADMIN)
            && $user->status === 'aktif'
            && self::jumlahAdminAktif() <= 1;
    }

    public static function pastikanProfil(User $user, string $role): void
    {
        if ($role === self::ADMIN) {
            Admin::firstOrCreate(['id_user' => $user->id_user]);
        }

        if ($role === self::PLAYER) {
            Player::firstOrCreate(['id_user' => $user->id_user]);
        }
    }
}