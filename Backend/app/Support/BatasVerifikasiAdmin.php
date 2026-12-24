<?php

namespace App\Support;

use App\Models\PengajuanTurnamen;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class BatasVerifikasiAdmin
{
    public const STATUS_MENUNGGU_PENGAJUAN = ['Menunggu Verifikasi', 'Sedang ditinjau'];

    public static function menitPengajuanTurnamen(): int
    {
        return max(1, (int) config('verifikasi_admin.batas_pengajuan_turnamen_menit', 4320));
    }

    public static function menitPembatalanTurnamen(): int
    {
        return max(1, (int) config('verifikasi_admin.batas_pembatalan_turnamen_menit', 4320));
    }

    public static function teks(int $menit): string
    {
        if ($menit % 1440 === 0) {
            return ($menit / 1440) . ' hari';
        }
        if ($menit % 60 === 0) {
            return ($menit / 60) . ' jam';
        }

        return $menit . ' menit';
    }

    public static function sisaDetik(?Carbon $batas): ?int
    {
        if ($batas === null) {
            return null;
        }

        $sisa = now()->diffInSeconds($batas, false);

        return $sisa > 0 ? (int) ceil($sisa) : 0;
    }

    public static function batasPengajuanTurnamen(PengajuanTurnamen $pengajuan): ?Carbon
    {
        if (!in_array($pengajuan->status, self::STATUS_MENUNGGU_PENGAJUAN, true)) {
            return null;
        }

        $mulai = $pengajuan->diajukan_ulang_pada ?? $pengajuan->created_at;

        return $mulai ? Carbon::parse($mulai)->addMinutes(self::menitPengajuanTurnamen()) : null;
    }

    public static function infoPengajuanTurnamen(PengajuanTurnamen $pengajuan): array
    {
        $batas = self::batasPengajuanTurnamen($pengajuan);

        return [
            'batas_verifikasi' => $batas?->toIso8601String(),
            'melewati_batas' => $batas !== null && now()->gte($batas),
            'sisa_detik' => self::sisaDetik($batas),
        ];
    }

    public static function pengajuanTurnamenMenunggu(): Collection
    {
        return PengajuanTurnamen::query()
            ->whereIn('status', self::STATUS_MENUNGGU_PENGAJUAN)
            ->orderByRaw('COALESCE(diajukan_ulang_pada, created_at) ASC')
            ->get(['id_pengajuan', 'nama_turnamen', 'status', 'created_at', 'diajukan_ulang_pada']);
    }

    public static function pengajuanTurnamenTerlambat(): Collection
    {
        return PengajuanTurnamen::query()
            ->whereIn('status', self::STATUS_MENUNGGU_PENGAJUAN)
            ->whereRaw('COALESCE(diajukan_ulang_pada, created_at) <= ?', [now()->subMinutes(self::menitPengajuanTurnamen())])
            ->orderByRaw('COALESCE(diajukan_ulang_pada, created_at) ASC')
            ->get(['id_pengajuan', 'nama_turnamen', 'status', 'created_at', 'diajukan_ulang_pada']);
    }
}