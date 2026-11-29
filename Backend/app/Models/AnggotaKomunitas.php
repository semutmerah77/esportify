<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fase 3 — Anggota Komunitas (R11.07, R12.02, R12.05–R12.08, R13.02–R13.06).
 * PB-01–PB-03 memakai cekKeanggotaan & getAdminKomunitas; method keanggotaan lain di PB-04.
 */
class AnggotaKomunitas extends Model
{
    protected $table = 'anggota_komunitas';

    protected $primaryKey = 'id_anggota_komunitas';

    public const ROLE_ADMIN = 'Admin';
    public const ROLE_ANGGOTA = 'Anggota';

    public const STATUS_AKTIF = 'Aktif';
    public const STATUS_KELUAR = 'Keluar';
    public const STATUS_DIKELUARKAN = 'Dikeluarkan';

    /** R13.02 */
    public const MAKS_ADMIN = 5;

    protected $fillable = [
        'id_komunitas',
        'id_player',
        'role_komunitas',
        'status_anggota',
        'tanggal_bergabung',
        'tanggal_keluar',
    ];

    protected $casts = [
        'tanggal_bergabung' => 'datetime',
        'tanggal_keluar' => 'datetime',
    ];

    public function komunitas(): BelongsTo
    {
        return $this->belongsTo(Komunitas::class, 'id_komunitas', 'id_komunitas');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'id_player', 'id_player');
    }

    /**
     * SD: cekKeanggotaan(id_komunitas, id_player).
     * Mengembalikan baris keanggotaan Player di komunitas (status apa pun), atau null jika belum pernah bergabung.
     * Pemanggil memeriksa status_anggota (Aktif / Keluar / Dikeluarkan).
     */
    public static function cekKeanggotaan(int $idKomunitas, int $idPlayer): ?self
    {
        return static::where('id_komunitas', $idKomunitas)
            ->where('id_player', $idPlayer)
            ->first();
    }

    /** SD: getAdminKomunitas(id_komunitas) — Admin Komunitas aktif beserta avatar & username (R12.01). */
    public static function getAdminKomunitas(int $idKomunitas): Collection
    {
        return static::with('player.user:id_user,username')
            ->where('id_komunitas', $idKomunitas)
            ->where('role_komunitas', self::ROLE_ADMIN)
            ->where('status_anggota', self::STATUS_AKTIF)
            ->orderBy('tanggal_bergabung')
            ->get();
    }
}