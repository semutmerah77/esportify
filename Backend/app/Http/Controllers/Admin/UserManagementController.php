<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\RiwayatSanksi;
use App\Models\User;
use App\Rules\PasswordKuat;
use App\Support\RoleDasar;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\DB;

class UserManagementController extends Controller
{
    // Menampilkan semua user
    public function index()
    {
        $users = User::select(
            'id_user',
            'username',
            'email',
            'status',
            'status_akun',
            'suspend_berakhir',
            'terakhir_login',
            'created_at',
            'updated_at'
        )->with('roles')->get();

        return response()->json([
            'success' => true,
            'message' => 'Daftar user berhasil diambil.',
            'data' => $users,
        ]);
    }

    // Membuat user baru oleh admin
    public function store(Request $request)
    {
        $validated = $request->validate([
            'username' => [
                'required',
                'string',
                'max:50',
                Rule::unique('users', 'username'),
            ],
            'email' => [
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email'),
            ],
            'password' => [
                'required',
                'string',
                new PasswordKuat($request->input('password_confirmation')),
            ],
            'role' => [
                'required',
                'string',
                Rule::in(RoleDasar::DAFTAR),
                Rule::exists('roles', 'name')
                    ->where('guard_name', 'web'),
            ],
        ], [
            'username.max' => 'Username maksimal 50 karakter.',
            'role.in' => RoleDasar::PESAN_ROLE_DASAR,
        ]);

        // Membuat user, memberikan role, dan membuat profil
        // dalam satu transaksi database
        $user = DB::transaction(function () use ($validated) {
            $user = User::create([
                'username' => $validated['username'],
                'email' => $validated['email'],
                'password' => Hash::make($validated['password']),
                'status' => 'aktif',
            ]);

            $user->assignRole($validated['role']);

            RoleDasar::pastikanProfil($user, $validated['role']);

            return $user;
        });

        return response()->json([
            'success' => true,
            'message' => 'User berhasil ditambahkan.',
            'data' => $user->fresh()->load(['roles', 'player']),
        ], 201);
    }

    // Menampilkan detail user berdasarkan ID
    public function show($id)
    {
        $user = User::select(
            'id_user',
            'username',
            'email',
            'status',
            'status_akun',
            'suspend_berakhir',
            'terakhir_login',
            'created_at',
            'updated_at'
        )->with('roles')->find($id);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        // Fase 3 PB-12 (TSK-127): riwayat sanksi akun di Kelola User (R17.09)
        $user->setAttribute(
            'riwayat_sanksi',
            RiwayatSanksi::getRiwayatSanksi($user->id_user)->map(fn (RiwayatSanksi $r) => $r->format())->values()
        );

        return response()->json([
            'success' => true,
            'message' => 'Detail user berhasil diambil.',
            'data' => $user,
        ]);
    }

    // Mengubah data user menggunakan PATCH
    public function update(Request $request, $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        $menonaktifkan = $request->input('status') === 'nonaktif' && $user->status !== 'nonaktif';

        if ($menonaktifkan && (int) $request->user()->id_user === (int) $user->id_user) {
            return response()->json([
                'success' => false,
                'message' => 'Kamu tidak dapat menonaktifkan akunmu sendiri.',
            ], 403);
        }

        if ($menonaktifkan && RoleDasar::adminAktifTerakhir($user)) {
            return response()->json([
                'success' => false,
                'message' => RoleDasar::PESAN_ADMIN_TERAKHIR,
            ], 422);
        }

        $validated = $request->validate([
            'username' => [
                'sometimes',
                'required',
                'string',
                'max:50',
                Rule::unique('users', 'username')->ignore(
                    $user->id_user,
                    'id_user'
                ),
            ],
            'email' => [
                'sometimes',
                'required',
                'email',
                'max:255',
                Rule::unique('users', 'email')->ignore(
                    $user->id_user,
                    'id_user'
                ),
            ],
            'status' => [
                'sometimes',
                'required',
                'string',
                Rule::in(['aktif', 'nonaktif']),
            ],
        ], [
            'username.max' => 'Username maksimal 50 karakter.',
        ]);

        if (empty($validated)) {
            return response()->json([
                'success' => false,
                'message' => 'Tidak ada data yang dikirim untuk diperbarui.',
            ], 422);
        }

        $user->update($validated);

        return response()->json([
            'success' => true,
            'message' => 'Data user berhasil diperbarui.',
            'data' => $user->fresh()->load('roles'),
        ]);
    }

    // Menghapus user berdasarkan ID
    public function destroy(Request $request, $id)
    {
        $user = User::find($id);

        if (!$user) {
            return response()->json([
                'success' => false,
                'message' => 'User tidak ditemukan.',
            ], 404);
        }

        // Admin tidak boleh menghapus akunnya sendiri
        if ($request->user()->id_user == $user->id_user) {
            return response()->json([
                'success' => false,
                'message' => 'Anda tidak dapat menghapus akun sendiri.',
            ], 403);
        }

        $user->delete();

        return response()->json([
            'success' => true,
            'message' => 'User berhasil dihapus.',
        ]);
    }
}
?>