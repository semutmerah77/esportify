<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Revisi Sprint 3 Fase 3 — PB-17: riwayat alasan revisi pengajuan komunitas (R11.10).
 * Tanpa method sendiri (cukup di PDM); diisi oleh PengajuanKomunitas::mintaRevisi().
 */
class RiwayatRevisiPengajuanKomunitas extends Model
{
    protected $table = 'riwayat_revisi_pengajuan_komunitas';

    protected $primaryKey = 'id_riwayat_revisi';

    protected $fillable = [
        'id_pengajuan_komunitas',
        'revisi_ke',
        'alasan_revisi',
        'tanggal_diminta',
    ];

    protected $casts = [
        'revisi_ke' => 'integer',
        'tanggal_diminta' => 'datetime',
    ];

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(PengajuanKomunitas::class, 'id_pengajuan_komunitas', 'id_pengajuan_komunitas');
    }
}