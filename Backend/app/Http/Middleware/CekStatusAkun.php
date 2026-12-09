<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Fase 3 PB-12 — cek status akun untuk sesi yang sedang aktif (R17.11, TSK-128/TSK-129).
 * Dipasang di grup api: hanya berlaku untuk request yang membawa token login.
 * - Masa Suspend 7/30 hari sudah lewat → akun otomatis Aktif kembali (cekMasaSuspend).
 * - Masih Suspend → 403 + info suspend, token dicabut.
 * Status 'nonaktif' dari Kelola User tetap mengikuti aturan Fase 1.
 */
class CekStatusAkun
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->bearerToken() ? auth('sanctum')->user() : null;

        if ($user && $user->cekMasaSuspend()) {
            $user->tokens()->delete();

            return response()->json([
                'success' => false,
                'message' => 'Akun kamu sedang disuspend.',
                'kode' => 'akun_disuspend',
                'data' => $user->infoSuspend(),
            ], 403);
        }

        return $next($request);
    }
}