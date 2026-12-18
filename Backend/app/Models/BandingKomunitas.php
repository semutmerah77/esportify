<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Revisi PB-19 — Banding Penghentian Komunitas (US61, US62; R16.09, R18.08–R18.10).
 * SD Ajukan Banding Komunitas, SD Tinjau Banding Komunitas.
 * Diajukan Admin Komunitas yang tidak disuspend, satu kali per penghentian; penolakan final.
 */
class BandingKomunitas extends Model
{
    protected $table = 'banding_komunitas';

    protected $primaryKey = 'id_banding_komunitas';

    public const STATUS_MENUNGGU = 'Menunggu';
    public const STATUS_DITERIMA = 'Diterima';
    public const STATUS_DITOLAK = 'Ditolak';

    /** R18.09, R18.10 */
    public const MAKS_KETERANGAN = 1000;
    public const MAKS_BUKTI = 3;
    public const MAKS_BUKTI_KB = 2048;
    public const MAKS_ALASAN_PENOLAKAN = 500;

    public const PER_HALAMAN = 20;

    protected $fillable = [
        'id_komunitas',
        'id_player',
        'keterangan',
        'status_banding',
        'alasan_penolakan',
        'tanggal_tinjau',
    ];

    protected $casts = [
        'tanggal_tinjau' => 'datetime',
    ];

    public function komunitas(): BelongsTo
    {
        return $this->belongsTo(Komunitas::class, 'id_komunitas', 'id_komunitas');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'id_player', 'id_player');
    }

    public function bukti(): HasMany
    {
        return $this->hasMany(BuktiBandingKomunitas::class, 'id_banding_komunitas', 'id_banding_komunitas')
            ->orderBy('id_bukti_banding_komunitas');
    }

    /**
     * SD Ajukan Banding Komunitas: getBandingByKomunitas(id_komunitas) — R18.09.
     * Banding untuk penghentian yang sedang berlaku (diajukan setelah tanggal_dihentikan), atau null.
     */
    public static function getBandingByKomunitas(int $idKomunitas): ?self
    {
        $tanggalDihentikan = Komunitas::whereKey($idKomunitas)->value('tanggal_dihentikan');

        return static::where('id_komunitas', $idKomunitas)
            ->when($tanggalDihentikan, fn ($q) => $q->where('created_at', '>=', $tanggalDihentikan))
            ->orderByDesc('id_banding_komunitas')
            ->first();
    }

    /** SD Tinjau Banding Komunitas: terima() — status Diterima, tanggal_tinjau = sekarang. */
    public function terima(): bool
    {
        return $this->update([
            'status_banding' => self::STATUS_DITERIMA,
            'tanggal_tinjau' => now(),
        ]);
    }

    /** SD Tinjau Banding Komunitas: tolak(alasan_penolakan) — status Ditolak, final (R18.10). */
    public function tolak(string $alasanPenolakan): bool
    {
        return $this->update([
            'status_banding' => self::STATUS_DITOLAK,
            'alasan_penolakan' => $alasanPenolakan,
            'tanggal_tinjau' => now(),
        ]);
    }

    /**
     * Status banding untuk halaman informasi penghentian (R18.08).
     * Desain: "Diajukan oleh @username · tanggal" → username_pengaju + tanggal_banding
     * (tanggal_pengajuan tetap dikirim untuk FE lama, nilainya sama).
     */
    public function formatStatus(): array
    {
        $tanggal = $this->created_at?->toDateTimeString();

        return [
            'id_banding_komunitas' => $this->id_banding_komunitas,
            'status_banding' => $this->status_banding,
            'id_user_pengaju' => $this->player?->id_user !== null ? (int) $this->player->id_user : null,
            'username_pengaju' => $this->player?->user?->username,
            'tanggal_banding' => $tanggal,
            'tanggal_pengajuan' => $tanggal,
            'alasan_penolakan' => $this->status_banding === self::STATUS_DITOLAK ? $this->alasan_penolakan : null,
        ];
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}