<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\LaporanObjek;
use App\Models\PengajuanKomunitas;
use App\Models\PengajuanPembatalanTurnamen;
use App\Models\PengajuanTurnamen;

/**
 * Fase 3 PB-15 — Dashboard Admin (US53; R19.02). SD Melihat Dashboard Admin (DashboardAdminController).
 * Empat kartu ringkasan (revisi SA: tanpa kartu Turnamen Aktif); klik kartu menuju halaman terkait ditangani FE (tanpa endpoint tambahan).
 */
class DashboardAdminController extends Controller
{
    /**
     * GET /admin/dashboard/ringkasan
     * Class Admin: lihatDashboardAdmin() : array
     */
    public function lihatDashboardAdmin()
    {
        return response()->json([
            'success' => true,
            'message' => 'Ringkasan dashboard berhasil diambil.',
            'data' => [
                // SD: hitungPengajuanMenunggu() — Menunggu Verifikasi / Sedang ditinjau
                'pengajuan_turnamen_menunggu' => PengajuanTurnamen::hitungPengajuanMenunggu(),
                // SD: hitungPembatalanMenunggu()
                'pengajuan_pembatalan_menunggu' => PengajuanPembatalanTurnamen::hitungPembatalanMenunggu(),
                // SD: hitungPengajuanKomunitasMenunggu()
                'pengajuan_komunitas_menunggu' => PengajuanKomunitas::hitungPengajuanKomunitasMenunggu(),
                // SD: hitungLaporanMenunggu() — jumlah objek laporan yang menunggu tinjauan
                'laporan_menunggu' => LaporanObjek::hitungLaporanMenunggu(),
            ],
        ]);
    }
}