<?php

use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\PermissionRegistrar;

return new class extends Migration
{
    public function up(): void
    {
        $idOwner = DB::table('roles')->where('guard_name', 'web')->where('name', 'owner')->value('id');

        if (!$idOwner) {
            return;
        }

        $tipe = (new User())->getMorphClass();
        $idPlayer = DB::table('roles')->where('guard_name', 'web')->where('name', 'player')->value('id');
        $sekarang = now();

        $daftarUser = DB::table('model_has_roles')
            ->where('role_id', $idOwner)
            ->where('model_type', $tipe)
            ->pluck('model_id');

        foreach ($daftarUser as $idUser) {
            $punyaRoleLain = DB::table('model_has_roles')
                ->where('model_type', $tipe)
                ->where('model_id', $idUser)
                ->where('role_id', '!=', $idOwner)
                ->exists();

            if ($punyaRoleLain || !$idPlayer) {
                continue;
            }

            DB::table('model_has_roles')->insert(['role_id' => $idPlayer, 'model_type' => $tipe, 'model_id' => $idUser]);

            if (!DB::table('players')->where('id_user', $idUser)->exists()) {
                DB::table('players')->insert(['id_user' => $idUser, 'created_at' => $sekarang, 'updated_at' => $sekarang]);
            }
        }

        DB::table('model_has_roles')->where('role_id', $idOwner)->delete();
        DB::table('role_has_permissions')->where('role_id', $idOwner)->delete();
        DB::table('roles')->where('id', $idOwner)->delete();

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }

    public function down(): void
    {
        $sekarang = now();

        DB::table('roles')->insertOrIgnore(['name' => 'owner', 'guard_name' => 'web', 'created_at' => $sekarang, 'updated_at' => $sekarang]);

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
};