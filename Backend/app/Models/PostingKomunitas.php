<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fase 3 — Posting Komunitas (R12.04, R14.01–R14.04, R14.07).
 * PB-05: getBerandaKomunitas. hapusOlehAdmin(kategori_pelanggaran) dibuat di PB-06.
 */
class PostingKomunitas extends Model
{
    protected $table = 'posting_komunitas';

    protected $primaryKey = 'id_posting';

    public const STATUS_AKTIF = 'Aktif';
    public const STATUS_DIHAPUS = 'Dihapus';

    /** R14.03 */
    public const MAKS_KARAKTER = 2000;
    public const MAKS_FOTO_KB = 2048;

    /** R14.01: beranda dimuat 10 posting per halaman. */
    public const PER_HALAMAN = 10;

    /** R14.07: pengganti isi posting/komentar yang dihapus Admin Komunitas. */
    public const KETERANGAN_DIHAPUS = 'Konten ini telah dihapus oleh admin komunitas';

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

    public function komentar(): HasMany
    {
        return $this->hasMany(KomentarPosting::class, 'id_posting', 'id_posting');
    }

    public function komentarAktif(): HasMany
    {
        return $this->komentar()->where('status_komentar', KomentarPosting::STATUS_AKTIF);
    }

    /**
     * SD Posting Komunitas: getBerandaKomunitas(id_komunitas, id_player) — R14.01.
     * Posting terbaru di atas, 10 per halaman (?page=), tanpa pencarian.
     * Penulis & jumlah komentar aktif diambil sekaligus (tanpa N+1).
     * id_player disiapkan untuk penanda "Kamu telah melaporkan konten ini" (R15.06, dibuat di PB-08).
     */
    public static function getBerandaKomunitas(int $idKomunitas, int $idPlayer): LengthAwarePaginator
    {
        return static::with('player.user:id_user,username')
            ->withCount('komentarAktif as jumlah_komentar')
            ->where('id_komunitas', $idKomunitas)
            ->orderByDesc('created_at')
            ->orderByDesc('id_posting')
            ->paginate(self::PER_HALAMAN);
    }

    public function getFotoUrlAttribute(): ?string
    {
        return $this->foto_posting ? asset('storage/' . $this->foto_posting) : null;
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}