<?php

namespace App\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fase 3 PB-12 — cek status akun untuk sesi yang sedang aktif (R17.11, TSK-128/TSK-129).
 * Dipasang di grup api: hanya berlaku untuk request yang membawa token login.
 * - Masa Suspend 7/30 hari sudah lewat → akun otomatis Aktif kembali (cekSuspend).
 * - Masih Suspend → 403 + info suspend, token dicabut.
 * Fase 3 PB-14 — token khusus banding hanya boleh dipakai untuk endpoint ajukan banding (route banding.ajukan).
 * Status 'nonaktif' dari Kelola User tetap mengikuti aturan Fase 1.
 */
class CekStatusAkun
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->bearerToken() ? auth('sanctum')->user() : null;
        if (!$user) {
            return $next($request);
        }

        // Token khusus banding: akses terbatas ke form banding saja (R17.13)
        if ($user->currentAccessToken()?->name === User::NAMA_TOKEN_BANDING) {
            if ($request->routeIs('banding.ajukan')) {
                return $next($request);
            }

            return response()->json([
                'success' => false,
                'message' => 'Akun kamu sedang disuspend.',
                'kode' => 'akun_disuspend',
            ], 403);
        }

        // SD: cekSuspend(id_user)
        if (User::cekSuspend($user->id_user)) {
            $user->tokens()->delete();

            return response()->json([
                'success' => false,
                'message' => 'Akun kamu sedang disuspend.',
                'kode' => 'akun_disuspend',
                'data' => $user->fresh()->infoSuspend(),
            ], 403);
        }

        return $next($request);
    }
}