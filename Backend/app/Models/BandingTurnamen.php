<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Revisi PB-18 — Banding Turnamen (US63, US64; R17.14–R17.18).
 * SD Ajukan Banding Turnamen, SD Tinjau Banding Turnamen.
 * Diajukan penyelenggara selama masa banding turnamen (sanksi Menunggu Banding), satu kali per sanksi.
 * Diterima → sanksi Dibatalkan & turnamen pulih; Ditolak → sanksi berlaku (final, tidak dapat banding akun).
 */
class BandingTurnamen extends Model
{
    protected $table = 'banding_turnamen';

    protected $primaryKey = 'id_banding_turnamen';

    public const STATUS_MENUNGGU = 'Menunggu';
    public const STATUS_DITERIMA = 'Diterima';
    public const STATUS_DITOLAK = 'Ditolak';

    /** R17.16, R17.17 */
    public const MAKS_KETERANGAN = 1000;
    public const MAKS_BUKTI = 3;
    public const MAKS_BUKTI_KB = 2048;
    public const MAKS_ALASAN_PENOLAKAN = 500;

    public const PER_HALAMAN = 20;

    protected $fillable = [
        'id_riwayat_sanksi',
        'id_user',
        'keterangan',
        'status_banding',
        'alasan_penolakan',
        'tanggal_tinjau',
    ];

    protected $casts = [
        'tanggal_tinjau' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    public function riwayatSanksi(): BelongsTo
    {
        return $this->belongsTo(RiwayatSanksi::class, 'id_riwayat_sanksi', 'id_riwayat_sanksi');
    }

    public function bukti(): HasMany
    {
        return $this->hasMany(BuktiBandingTurnamen::class, 'id_banding_turnamen', 'id_banding_turnamen')
            ->orderBy('id_bukti_banding_turnamen');
    }

    /** SD Tinjau Banding Turnamen: terima() — status Diterima, tanggal_tinjau = sekarang. */
    public function terima(): bool
    {
        return $this->update([
            'status_banding' => self::STATUS_DITERIMA,
            'tanggal_tinjau' => now(),
        ]);
    }

    /** SD Tinjau Banding Turnamen: tolak(alasan_penolakan) — status Ditolak, final (R17.17). */
    public function tolak(string $alasanPenolakan): bool
    {
        return $this->update([
            'status_banding' => self::STATUS_DITOLAK,
            'alasan_penolakan' => $alasanPenolakan,
            'tanggal_tinjau' => now(),
        ]);
    }

    /** Status banding untuk halaman turnamen kelolaan & halaman informasi suspend (R17.13, R17.16). */
    public function formatStatus(): array
    {
        return [
            'id_banding_turnamen' => $this->id_banding_turnamen,
            'status_banding' => $this->status_banding,
            'tanggal_pengajuan' => $this->created_at?->toDateTimeString(),
            'alasan_penolakan' => $this->status_banding === self::STATUS_DITOLAK ? $this->alasan_penolakan : null,
        ];
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}