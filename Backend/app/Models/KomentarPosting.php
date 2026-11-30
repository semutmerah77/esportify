<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fase 3 — Komentar Posting (R14.02, R14.04–R14.07).
 * PB-05: menulis & melihat komentar. hapusOlehAdmin(kategori_pelanggaran) dibuat di PB-06.
 */
class KomentarPosting extends Model
{
    protected $table = 'komentar_posting';

    protected $primaryKey = 'id_komentar';

    public const STATUS_AKTIF = 'Aktif';
    public const STATUS_DIHAPUS = 'Dihapus';

    /** R14.05 */
    public const MAKS_KARAKTER = 500;

    /** R14.05: komentar dimuat 20 per halaman, urut paling lama. */
    public const PER_HALAMAN = 20;

    protected $fillable = [
        'id_posting',
        'id_player',
        'isi_komentar',
        'status_komentar',
        'kategori_pelanggaran',
        'tanggal_dihapus',
    ];

    protected $casts = [
        'tanggal_dihapus' => 'datetime',
    ];

    public function posting(): BelongsTo
    {
        return $this->belongsTo(PostingKomunitas::class, 'id_posting', 'id_posting');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'id_player', 'id_player');
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}