<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Revisi PB-19 — Bukti Banding Komunitas (PDM: bukti_banding_komunitas).
 * Hanya penyimpanan gambar bukti (tidak digambar sebagai class di class diagram karena tanpa method).
 */
class BuktiBandingKomunitas extends Model
{
    protected $table = 'bukti_banding_komunitas';

    protected $primaryKey = 'id_bukti_banding_komunitas';

    public const UPDATED_AT = null;

    protected $fillable = [
        'id_banding_komunitas',
        'path_bukti',
    ];

    public function banding(): BelongsTo
    {
        return $this->belongsTo(BandingKomunitas::class, 'id_banding_komunitas', 'id_banding_komunitas');
    }

    public function getUrlAttribute(): ?string
    {
        return $this->path_bukti ? asset('storage/' . $this->path_bukti) : null;
    }
}