<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fase 3 PB-10 — Bukti Laporan (PDM: bukti_laporan).
 * Hanya penyimpanan gambar bukti (tidak digambar sebagai class di class diagram karena tanpa method).
 */
class BuktiLaporan extends Model
{
    protected $table = 'bukti_laporan';

    protected $primaryKey = 'id_bukti_laporan';

    public const UPDATED_AT = null;

    protected $fillable = [
        'id_laporan_objek',
        'path_bukti',
    ];

    public function laporan(): BelongsTo
    {
        return $this->belongsTo(LaporanObjek::class, 'id_laporan_objek', 'id_laporan_objek');
    }

    public function getUrlAttribute(): ?string
    {
        return $this->path_bukti ? asset('storage/' . $this->path_bukti) : null;
    }
}