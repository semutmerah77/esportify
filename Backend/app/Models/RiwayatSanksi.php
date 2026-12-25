<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Fase 3 PB-12 — Riwayat Sanksi (R16.05, R17.06–R17.09, R17.11).
 * Setiap sanksi yang dijatuhkan Admin Platform dicatat, termasuk Peringatan.
 * Fase 3 PB-14: sanksi yang bandingnya diterima ditandai Dibatalkan, tidak dihapus (R18.05).
 * Revisi PB-18/PB-19: sanksi Suspend bagi akun yang menyelenggarakan turnamen aktif berstatus
 * Menunggu Banding selama masa banding turnamen (R17.14), lalu berlaku lewat berlakukan().
 */
class RiwayatSanksi extends Model
{
    protected $table = 'riwayat_sanksi';

    protected $primaryKey = 'id_riwayat_sanksi';

    public const PERINGATAN = 'Peringatan';
    public const SUSPEND_7_HARI = 'Suspend 7 Hari';
    public const SUSPEND_30_HARI = 'Suspend 30 Hari';
    public const SUSPEND_SELAMANYA = 'Suspend Selamanya';

    public const STATUS_MENUNGGU_BANDING = 'Menunggu Banding';
    public const STATUS_BERLAKU = 'Berlaku';
    public const STATUS_DIBATALKAN = 'Dibatalkan';

    /** Revisi PB-18/PB-19: asal tindakan Admin Platform. */
    public const SUMBER_LAPORAN_AKUN = 'Laporan Akun';
    public const SUMBER_LAPORAN_TURNAMEN = 'Laporan Turnamen';
    public const SUMBER_PENGHENTIAN_KOMUNITAS = 'Penghentian Komunitas';

    /** R17.07: empat tingkat sanksi, tanpa batasan jumlah pelapor. */
    public const TINGKAT_SANKSI = [
        self::PERINGATAN,
        self::SUSPEND_7_HARI,
        self::SUSPEND_30_HARI,
        self::SUSPEND_SELAMANYA,
    ];

    /** Lama suspend dalam hari; null = selamanya. */
    public const LAMA_SUSPEND_HARI = [
        self::SUSPEND_7_HARI => 7,
        self::SUSPEND_30_HARI => 30,
        self::SUSPEND_SELAMANYA => null,
    ];

    protected $fillable = [
        'id_user',
        'tingkat_sanksi',
        'alasan',
        'tanggal_mulai',
        'tanggal_berakhir',
        'status_sanksi',
        'sumber',
        'batas_banding',
    ];

    protected $casts = [
        'tanggal_mulai' => 'datetime',
        'tanggal_berakhir' => 'datetime',
        'batas_banding' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /** Revisi PB-18: banding turnamen atas sanksi ini (satu banding per sanksi). */
    public function bandingTurnamen(): HasOne
    {
        return $this->hasOne(BandingTurnamen::class, 'id_riwayat_sanksi', 'id_riwayat_sanksi');
    }

    /**
     * Masa banding turnamen dalam menit (R17.14): asli 7 hari (10080 menit),
     * diatur lewat config/banding.php (masa_banding_menit) supaya bisa diuji dengan angka kecil.
     */
    public static function menitMasaBanding(): int
    {
        return (int) config('banding.masa_banding_menit', 10080);
    }

    public static function menitLamaSuspend(string $tingkatSanksi): ?int
    {
        return match ($tingkatSanksi) {
            self::SUSPEND_7_HARI => (int) config('sanksi.lama_suspend_7_hari_menit', 10080),
            self::SUSPEND_30_HARI => (int) config('sanksi.lama_suspend_30_hari_menit', 43200),
            default => null,
        };
    }

    public static function isSuspend(string $tingkatSanksi): bool
    {
        return array_key_exists($tingkatSanksi, self::LAMA_SUSPEND_HARI);
    }

    /**
     * SD Ajukan Banding / Lanjutan / Tinjau Banding: getSanksiAktif(id_user).
     * Sanksi Suspend terbaru yang masih Berlaku, atau null.
     */
    public static function getSanksiAktif(int $idUser): ?self
    {
        return static::where('id_user', $idUser)
            ->where('tingkat_sanksi', 'like', 'Suspend%')
            ->where('status_sanksi', self::STATUS_BERLAKU)
            ->orderByDesc('tanggal_mulai')
            ->orderByDesc('id_riwayat_sanksi')
            ->first();
    }

    /**
     * SD Ajukan Banding Turnamen: getSanksiMenungguBanding(id_user) — R17.14.
     * Sanksi yang sedang dalam masa banding turnamen (paling baru), atau null.
     */
    public static function getSanksiMenungguBanding(int $idUser): ?self
    {
        return static::where('id_user', $idUser)
            ->where('status_sanksi', self::STATUS_MENUNGGU_BANDING)
            ->orderByDesc('id_riwayat_sanksi')
            ->first();
    }

    /**
     * SD Tinjau Laporan / Tinjau Banding Turnamen: berlakukan() — R17.17, R17.18.
     * status_sanksi = 'Berlaku', tanggal_mulai = sekarang, tanggal_berakhir sesuai tingkat
     * (masa suspend 7/30 hari dihitung sejak sanksi berlaku).
     */
    public function berlakukan(): bool
    {
        $lamaMenit = self::menitLamaSuspend($this->tingkat_sanksi);

        return $this->update([
            'status_sanksi' => self::STATUS_BERLAKU,
            'tanggal_mulai' => now(),
            'tanggal_berakhir' => $lamaMenit === null ? null : now()->addMinutes($lamaMenit),
        ]);
    }

    /** SD Tinjau Banding: batalkan() — status_sanksi = 'Dibatalkan' (banding diterima). */
    public function batalkan(): bool
    {
        return $this->update(['status_sanksi' => self::STATUS_DIBATALKAN]);
    }

    /** SD Tinjau Laporan Akun: getRiwayatSanksi(id_user) — terbaru di atas (R17.09). */
    public static function getRiwayatSanksi(int $idUser): Collection
    {
        // Sanksi Menunggu Banding belum punya tanggal_mulai → urut dari yang paling baru dibuat
        return static::where('id_user', $idUser)
            ->orderByDesc('created_at')
            ->orderByDesc('id_riwayat_sanksi')
            ->get();
    }

    public function format(): array
    {
        return [
            'id_riwayat_sanksi' => $this->id_riwayat_sanksi,
            'tingkat_sanksi' => $this->tingkat_sanksi,
            'alasan' => $this->alasan,
            'tanggal_mulai' => $this->tanggal_mulai?->toDateTimeString(),
            'tanggal_berakhir' => $this->tanggal_berakhir?->toDateTimeString(),
            // Menunggu Banding / Berlaku / Dibatalkan (R17.09)
            'status_sanksi' => $this->status_sanksi ?? self::STATUS_BERLAKU,
            'sumber' => $this->sumber,
            'batas_banding' => $this->batas_banding?->toDateTimeString(),
        ];
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}