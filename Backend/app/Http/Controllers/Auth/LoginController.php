<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;

class LoginController extends Controller
{
    /**
     * Login user menggunakan Laravel Sanctum Bearer Token.
     */
    public function login(Request $request)
    {
        // Validasi input login
        $validator = Validator::make($request->all(), [
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ], [
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'password.required' => 'Password wajib diisi.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => 'Data login tidak valid.',
                'errors' => $validator->errors(),
            ], 422);
        }

        $credentials = $validator->validated();

        // Cek email dan password
        if (!Auth::guard('web')->validate($credentials)) {
            return response()->json([
                'success' => false,
                'message' => 'Email atau password salah.',
            ], 401);
        }

        // Ambil user berdasarkan email
        $user = \App\Models\User::where(
            'email',
            $credentials['email']
        )->first();

        // Cek status akun
        if ($user->status !== 'aktif') {
            return response()->json([
                'success' => false,
                'message' => 'Akun Anda tidak aktif.',
            ], 403);
        }

        // Fase 3 PB-12 & PB-14: cekSuspend(id_user) (R17.11–R17.13).
        // Suspend 7/30 hari yang sudah lewat otomatis Aktif kembali; selain itu akun tidak masuk ke aplikasi,
        // FE menampilkan halaman informasi suspend beserta status banding (SD Ajukan Banding / Lanjutan).
        // Belum pernah mengajukan banding → diberi token khusus banding (bukan token login biasa).
        if (\App\Models\User::cekSuspend($user->id_user)) {
            $user->refresh();
            $infoSuspend = $user->infoSuspend();
            $tokenBanding = $infoSuspend['boleh_banding']
                ? $user->buatTokenBanding()
                : ['token_banding' => null, 'token_banding_berakhir' => null];

            return response()->json([
                'success' => false,
                'message' => 'Akun kamu sedang disuspend.',
                'kode' => 'akun_disuspend',
                'data' => $infoSuspend + $tokenBanding,
            ], 403);
        }

        // Simpan waktu login terakhir
        $user->terakhir_login = now();
        $user->save();

        // Hapus token lama jika ingin membatasi satu token per login
        // (Tidak digunakan agar perangkat lain tetap bisa login)

        // Buat Bearer Token Sanctum
        $token = $user->createToken('esportify-token')->plainTextToken;

        return response()->json([
            'success' => true,
            'message' => 'Login berhasil.',
            'data' => [
                'id_user' => $user->id_user,
                'username' => $user->username,
                'email' => $user->email,
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name')->values(),
                'token' => $token,
                'token_type' => 'Bearer',
                // Revisi PB-19 (TSK-264, R17.19): FE menampilkan pop up masa banding turnamen bila tampilkan_popup = true
                'masa_banding_turnamen' => app(\App\Services\MasaBandingService::class)->ringkasanMasaBanding($user->id_user),
            ],
        ], 200);
    }

    /**
     * Logout dengan menghapus token yang sedang digunakan.
     */
    public function logout(Request $request)
    {
        $request->user()->currentAccessToken()->delete();

        return response()->json([
            'success' => true,
            'message' => 'Logout berhasil.',
        ], 200);
    }
}
?>