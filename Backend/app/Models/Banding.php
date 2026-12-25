<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fase 3 PB-14 — Banding Sanksi Suspend (US49–US51; R17.13, R18.01–R18.06).
 * SD Ajukan Banding, SD Ajukan Banding Lanjutan, SD Tinjau Banding.
 * - Hanya sanksi Suspend yang dapat dibanding; satu banding per sanksi, penolakan bersifat final.
 * - Tanpa notifikasi: hasil terlihat saat login (halaman informasi suspend).
 */
class Banding extends Model
{
    protected $table = 'banding';

    protected $primaryKey = 'id_banding';

    public const STATUS_MENUNGGU = 'Menunggu';
    public const STATUS_DITERIMA = 'Diterima';
    public const STATUS_DITOLAK = 'Ditolak';

    /** R18.02, R18.04 */
    public const MAKS_NAMA_LENGKAP = 100;
    public const MAKS_KETERANGAN = 1000;
    public const MAKS_BUKTI = 3;
    public const MAKS_BUKTI_KB = 2048;
    public const MAKS_ALASAN_PENOLAKAN = 500;

    public const PER_HALAMAN = 20;

    protected $fillable = [
        'id_riwayat_sanksi',
        'id_user',
        'nama_lengkap',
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
        return $this->hasMany(BuktiBanding::class, 'id_banding', 'id_banding')->orderBy('id_bukti_banding');
    }

    /** SD Ajukan Banding: sudahMengajukan(id_riwayat_sanksi) — R18.03. */
    public static function sudahMengajukan(int $idRiwayatSanksi): bool
    {
        return static::where('id_riwayat_sanksi', $idRiwayatSanksi)->exists();
    }

    /** SD Ajukan Banding / Lanjutan: getBandingBySanksi(id_riwayat_sanksi), atau null jika belum mengajukan. */
    public static function getBandingBySanksi(int $idRiwayatSanksi): ?self
    {
        return static::where('id_riwayat_sanksi', $idRiwayatSanksi)->first();
    }

    /** SD Tinjau Banding: hitungBandingMenunggu() — indikator Inbox. */
    public static function hitungBandingMenunggu(): int
    {
        return static::where('status_banding', self::STATUS_MENUNGGU)->count();
    }

    /** SD Tinjau Banding: getDaftarBanding(status) — JOIN users, paling lama diajukan di atas. */
    public static function getDaftarBanding(string $status): LengthAwarePaginator
    {
        return static::with(['user:id_user,username', 'riwayatSanksi:id_riwayat_sanksi,tingkat_sanksi'])
            ->where('status_banding', $status)
            ->orderBy('created_at')
            ->orderBy('id_banding')
            ->paginate(self::PER_HALAMAN);
    }

    /** SD Tinjau Banding: getDetailBanding(id_banding) — JOIN users (email), riwayat_sanksi, bukti_banding. */
    public static function getDetailBanding(int $idBanding): ?self
    {
        return static::with(['user:id_user,username,email', 'riwayatSanksi', 'bukti'])->find($idBanding);
    }

    /** SD Tinjau Banding: terima() — status Diterima, tanggal_tinjau = sekarang. */
    public function terima(): bool
    {
        return $this->update([
            'status_banding' => self::STATUS_DITERIMA,
            'tanggal_tinjau' => now(),
        ]);
    }

    /** SD Tinjau Banding: tolak(alasan_penolakan) — status Ditolak; sanksi tetap berlaku (R18.04). */
    public function tolak(string $alasanPenolakan): bool
    {
        return $this->update([
            'status_banding' => self::STATUS_DITOLAK,
            'alasan_penolakan' => $alasanPenolakan,
            'tanggal_tinjau' => now(),
        ]);
    }

    /** Status banding untuk halaman informasi suspend (R17.13). */
    public function formatStatus(): array
    {
        return [
            'id_banding' => $this->id_banding,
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