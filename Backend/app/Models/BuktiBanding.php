<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fase 3 PB-14 — Bukti Banding (PDM: bukti_banding).
 * Hanya penyimpanan gambar bukti (tidak digambar sebagai class di class diagram karena tanpa method).
 */
class BuktiBanding extends Model
{
    protected $table = 'bukti_banding';

    protected $primaryKey = 'id_bukti_banding';

    public const UPDATED_AT = null;

    protected $fillable = [
        'id_banding',
        'path_bukti',
    ];

    public function banding(): BelongsTo
    {
        return $this->belongsTo(Banding::class, 'id_banding', 'id_banding');
    }

    public function getUrlAttribute(): ?string
    {
        return $this->path_bukti ? asset('storage/' . $this->path_bukti) : null;
    }
}