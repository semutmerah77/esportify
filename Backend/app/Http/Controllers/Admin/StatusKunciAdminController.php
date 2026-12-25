<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\PengajuanPembatalanTurnamen;
use App\Models\PengajuanTurnamen;
use App\Services\PembatalanTurnamenService;
use App\Support\BatasVerifikasiAdmin;

class StatusKunciAdminController extends Controller
{
    public function __construct(private PembatalanTurnamenService $pembatalan)
    {
    }

    /** GET /admin/status-kunci */
    public function lihatStatusKunci()
    {
        $pengajuan = BatasVerifikasiAdmin::pengajuanTurnamenMenunggu()
            ->map(fn (PengajuanTurnamen $p) => [
                'id_pengajuan' => $p->id_pengajuan,
                'nama_turnamen' => $p->nama_turnamen,
                'status' => $p->status,
            ] + BatasVerifikasiAdmin::infoPengajuanTurnamen($p))
            ->values();

        $pembatalan = PengajuanPembatalanTurnamen::menunggu()
            ->with('turnamen.pengajuan:id_pengajuan,nama_turnamen')
            ->orderBy('tanggal_pengajuan')
            ->get()
            ->map(function (PengajuanPembatalanTurnamen $p) {
                $batas = $this->pembatalan->batasVerifikasi($p);

                return [
                    'id_pengajuan_pembatalan' => $p->id_pengajuan_pembatalan,
                    'nama_turnamen' => $p->turnamen?->pengajuan?->nama_turnamen,
                    'batas_verifikasi' => $batas->toIso8601String(),
                    'melewati_batas' => now()->gte($batas),
                    'sisa_detik' => BatasVerifikasiAdmin::sisaDetik($batas),
                ];
            })
            ->values();

        $ringkas = fn ($daftar, int $menit) => [
            'batas_menit_verifikasi' => $menit,
            'teks_batas_verifikasi' => BatasVerifikasiAdmin::teks($menit),
            'jumlah_menunggu' => $daftar->count(),
            'jumlah_terlambat' => $daftar->where('melewati_batas', true)->count(),
            'terlambat' => $daftar->where('melewati_batas', true)->values(),
            'berikutnya' => $daftar->where('melewati_batas', false)->sortBy('sisa_detik')->first(),
        ];

        $dataPengajuan = $ringkas($pengajuan, BatasVerifikasiAdmin::menitPengajuanTurnamen());
        $dataPembatalan = $ringkas($pembatalan, BatasVerifikasiAdmin::menitPembatalanTurnamen());

        return response()->json([
            'success' => true,
            'message' => 'Status kunci panel Admin berhasil diambil.',
            'data' => [
                'terkunci' => $dataPengajuan['jumlah_terlambat'] > 0 || $dataPembatalan['jumlah_terlambat'] > 0,
                'waktu_server' => now()->toIso8601String(),
                'pengajuan_turnamen' => $dataPengajuan,
                'pembatalan_turnamen' => $dataPembatalan,
            ],
        ]);
    }
}
?>