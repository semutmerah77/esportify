<?php

namespace App\Http\Middleware;

use App\Models\Turnamen;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Revisi PB-18/PB-19 (R17.15): turnamen berstatus 'Dalam Peninjauan' dibekukan selama masa banding turnamen.
 * Seluruh aksi yang mengubah data (POST/PUT/PATCH/DELETE) pada:
 *   - /turnamen-kelolaan/{id}/...                (pengelolaan & verifikasi pendaftar oleh penyelenggara)
 *   - /turnamen/{id}/daftar                      (pendaftaran)
 *   - /turnamen/{id}/pertandingan/{..}/laporan   (kirim hasil pertandingan oleh peserta)
 *   - /turnamen/{id}/refund                      (pengajuan refund)
 * ditolak 423. Endpoint GET tetap bisa dibuka (halaman tetap tampil dengan banner/informasi).
 */
class CekTurnamenDalamPeninjauan
{
    private const URI_PESERTA = [
        'api/turnamen/{id}/daftar',
        'api/turnamen/{id}/pertandingan/{idPertandingan}/laporan',
        'api/turnamen/{id}/refund',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        if ($request->isMethodSafe()) {
            return $next($request);
        }

        $uri = $request->route()?->uri() ?? '';
        $dibatasi = str_starts_with($uri, 'api/turnamen-kelolaan/{id}/') || in_array($uri, self::URI_PESERTA, true);
        $idTurnamen = $request->route('id');

        if ($dibatasi && is_numeric($idTurnamen)
            && Turnamen::whereKey((int) $idTurnamen)->value('status') === Turnamen::STATUS_DALAM_PENINJAUAN) {
            return response()->json([
                'success' => false,
                'message' => Turnamen::PESAN_DALAM_PENINJAUAN,
                'data' => ['status_turnamen' => Turnamen::STATUS_DALAM_PENINJAUAN],
            ], 423);
        }

        return $next($request);
    }
}