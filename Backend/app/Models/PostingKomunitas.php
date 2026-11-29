<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fase 3 — Posting Komunitas.
 * Di PB-03 hanya dipakai untuk menghitung Komunitas Populer; fitur posting di PB-05.
 */
class PostingKomunitas extends Model
{
    protected $table = 'posting_komunitas';

    protected $primaryKey = 'id_posting';

    public const STATUS_AKTIF = 'Aktif';
    public const STATUS_DIHAPUS = 'Dihapus';

    protected $fillable = [
        'id_komunitas',
        'id_player',
        'isi_posting',
        'foto_posting',
        'status_posting',
        'kategori_pelanggaran',
        'tanggal_dihapus',
    ];

    protected $casts = [
        'tanggal_dihapus' => 'datetime',
    ];

    public function komunitas(): BelongsTo
    {
        return $this->belongsTo(Komunitas::class, 'id_komunitas', 'id_komunitas');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'id_player', 'id_player');
    }
}