<?php

namespace App\Http\Middleware;

use App\Support\BatasVerifikasiAdmin;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckAdminPengajuanDeadline
{
    public function handle(Request $request, Closure $next): Response
    {
        $overduePengajuan = BatasVerifikasiAdmin::pengajuanTurnamenTerlambat();

        if ($overduePengajuan->isNotEmpty()) {
            return response()->json([
                'success' => false,
                'message' => 'Ada pengajuan turnamen yang sudah melewati tenggat '
                    . BatasVerifikasiAdmin::teks(BatasVerifikasiAdmin::menitPengajuanTurnamen())
                    . ' dan wajib diputuskan terlebih dahulu.',
                'data' => [
                    'jenis' => 'pengajuan_turnamen',
                    'jumlah_pengajuan_terlambat' => $overduePengajuan->count(),
                    'pengajuan' => $overduePengajuan,
                ],
            ], 423);
        }

        return $next($request);
    }
}
?>