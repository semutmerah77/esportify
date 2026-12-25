<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Revisi PB-18 — Bukti Banding Turnamen (PDM: bukti_banding_turnamen).
 * Hanya penyimpanan gambar bukti (tidak digambar sebagai class di class diagram karena tanpa method).
 */
class BuktiBandingTurnamen extends Model
{
    protected $table = 'bukti_banding_turnamen';

    protected $primaryKey = 'id_bukti_banding_turnamen';

    public const UPDATED_AT = null;

    protected $fillable = [
        'id_banding_turnamen',
        'path_bukti',
    ];

    public function banding(): BelongsTo
    {
        return $this->belongsTo(BandingTurnamen::class, 'id_banding_turnamen', 'id_banding_turnamen');
    }

    public function getUrlAttribute(): ?string
    {
        return $this->path_bukti ? asset('storage/' . $this->path_bukti) : null;
    }
}