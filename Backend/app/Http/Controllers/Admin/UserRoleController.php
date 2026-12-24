<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Support\RoleDasar;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

class UserRoleController extends Controller
{
    // READ - Melihat role yang dimiliki user
    public function index($id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'message' => 'Daftar role user berhasil diambil.',
            'data' => [
                'id_user' => $user->id_user,
                'username' => $user->username,
                'roles' => $user->getRoleNames(),
            ],
        ]);
    }

    // ASSIGN - Mengganti role sekaligus memastikan profil tersedia
    public function store(Request $request, $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        if ((int) $request->user()->id_user === (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'message' => 'Kamu tidak dapat mengubah role akunmu sendiri. Minta admin lain untuk mengubahnya.',
            ], 403);
        }

        $validated = $request->validate([
            'role' => [
                'required',
                'string',
                Rule::in(RoleDasar::DAFTAR),
                Rule::exists('roles', 'name')
                    ->where('guard_name', 'web'),
            ],
        ], [
            'role.in' => RoleDasar::PESAN_ROLE_DASAR,
        ]);

        if ($user->hasRole($validated['role']) && $user->getRoleNames()->count() === 1) {
            return response()->json([
                'success' => true,
                'message' => 'Role user tidak berubah.',
                'data' => [
                    'id_user' => $user->id_user,
                    'username' => $user->username,
                    'roles' => $user->getRoleNames(),
                ],
            ]);
        }

        if ($validated['role'] !== RoleDasar::ADMIN && RoleDasar::adminAktifTerakhir($user)) {
            return response()->json([
                'success' => false,
                'message' => RoleDasar::PESAN_ADMIN_TERAKHIR,
            ], 422);
        }

        $role = Role::where('guard_name', 'web')
            ->where('name', $validated['role'])
            ->first();

        DB::transaction(function () use ($user, $role) {
            RoleDasar::pastikanProfil($user, $role->name);

            $user->syncRoles([$role]);

            $user->tokens()->delete();
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();

        return response()->json([
            'success' => true,
            'message' => 'Role user berhasil diperbarui. User perlu login ulang.',
            'data' => [
                'id_user' => $user->id_user,
                'username' => $user->username,
                'roles' => $user->fresh()->getRoleNames(),
            ],
        ]);
    }
}
?>