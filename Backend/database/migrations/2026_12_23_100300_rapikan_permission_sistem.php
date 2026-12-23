<?php

use App\Support\PermissionSistem;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    private const DIHAPUS = [
        'kelola_game',
        'kelola_profile_player',
        'pengajuan_turnamen',
        'kelola_turnamen',
        'lihat_turnamen',
        'ubah_turnamen',
        'ajukan_ulang_turnamen',
        'selesaikan_turnamen',
    ];

    private const TAMBAHAN_ROLE = [
        'player' => ['lihat_profil', 'ubah_profil', 'ubah_password', 'lihat_detail_turnamen'],
        'admin' => ['lihat_detail_turnamen', ...PermissionSistem::WAJIB_ROLE_ADMIN],
    ];

    public function up(): void
    {
        $sekarang = now();

        $idDihapus = DB::table('permissions')->where('guard_name', 'web')->whereIn('name', self::DIHAPUS)->pluck('id');
        if ($idDihapus->isNotEmpty()) {
            DB::table('role_has_permissions')->whereIn('permission_id', $idDihapus)->delete();
            DB::table('model_has_permissions')->whereIn('permission_id', $idDihapus)->delete();
            DB::table('permissions')->whereIn('id', $idDihapus)->delete();
        }

        $ada = DB::table('permissions')->where('guard_name', 'web')->pluck('name')->all();
        foreach (array_diff(PermissionSistem::DAFTAR, $ada) as $nama) {
            DB::table('permissions')->insert(['name' => $nama, 'guard_name' => 'web', 'created_at' => $sekarang, 'updated_at' => $sekarang]);
        }

        foreach (self::TAMBAHAN_ROLE as $namaRole => $daftar) {
            $idRole = DB::table('roles')->where('guard_name', 'web')->where('name', $namaRole)->value('id');
            if (!$idRole) {
                continue;
            }
            foreach (DB::table('permissions')->where('guard_name', 'web')->whereIn('name', $daftar)->pluck('id') as $idPermission) {
                DB::table('role_has_permissions')->insertOrIgnore(['permission_id' => $idPermission, 'role_id' => $idRole]);
            }
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};