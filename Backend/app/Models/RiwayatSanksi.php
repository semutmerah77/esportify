<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Fase 3 PB-12 — Riwayat Sanksi (R16.05, R17.06–R17.09, R17.11).
 * Setiap sanksi yang dijatuhkan Admin Platform dicatat, termasuk Peringatan.
 * Fase 3 PB-14: sanksi yang bandingnya diterima ditandai Dibatalkan, tidak dihapus (R18.05).
 */
class RiwayatSanksi extends Model
{
    protected $table = 'riwayat_sanksi';

    protected $primaryKey = 'id_riwayat_sanksi';

    public const PERINGATAN = 'Peringatan';
    public const SUSPEND_7_HARI = 'Suspend 7 Hari';
    public const SUSPEND_30_HARI = 'Suspend 30 Hari';
    public const SUSPEND_SELAMANYA = 'Suspend Selamanya';

    public const STATUS_BERLAKU = 'Berlaku';
    public const STATUS_DIBATALKAN = 'Dibatalkan';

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
    ];

    protected $casts = [
        'tanggal_mulai' => 'datetime',
        'tanggal_berakhir' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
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

    /** SD Tinjau Banding: batalkan() — status_sanksi = 'Dibatalkan' (banding diterima). */
    public function batalkan(): bool
    {
        return $this->update(['status_sanksi' => self::STATUS_DIBATALKAN]);
    }

    /** SD Tinjau Laporan Akun: getRiwayatSanksi(id_user) — terbaru di atas (R17.09). */
    public static function getRiwayatSanksi(int $idUser): Collection
    {
        return static::where('id_user', $idUser)
            ->orderByDesc('tanggal_mulai')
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
            // Dibatalkan → tampilkan label "Dibatalkan (banding diterima)" (R17.09)
            'status_sanksi' => $this->status_sanksi ?? self::STATUS_BERLAKU,
        ];
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}