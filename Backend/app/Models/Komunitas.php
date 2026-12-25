<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\Storage;

/**
 * Fase 3 — Komunitas (R11.04, R12.01–R12.04, R12.09, R12.11, R12.12, R13.04).
 * Nama & tujuan berasal dari pengajuan_komunitas.
 */
class Komunitas extends Model
{
    protected $table = 'komunitas';

    protected $primaryKey = 'id_komunitas';

    public const STATUS_AKTIF = 'Aktif';
    public const STATUS_DIHENTIKAN = 'Dihentikan';
    public const STATUS_DIARSIPKAN = 'Diarsipkan';

    /** Revisi Asprak PB-15 — SD Melihat Dashboard Admin: hitungKomunitasAktif(). */
    public static function hitungKomunitasAktif(): int
    {
        return static::where('status_komunitas', self::STATUS_AKTIF)->count();
    }

    /** R12.04: rentang hari aktivitas Komunitas Populer. */
    public const HARI_POPULER = 7;

    /** Batas jumlah Komunitas Populer yang ditampilkan. */
    public const BATAS_POPULER = 10;

    /** R12.12: badge "Baru" untuk komunitas yang dipublikasikan dalam 8 jam terakhir. */
    public const JAM_BARU = 8;

    /** R12.11: pilihan urutan daftar komunitas (bawaan Populer). */
    public const URUTAN_POPULER = 'populer';
    public const URUTAN_TERBARU = 'terbaru';
    public const URUTAN_TERLAMA = 'terlama';
    public const URUTAN_ANGGOTA_TERBANYAK = 'anggota_terbanyak';
    public const DAFTAR_URUTAN = [
        self::URUTAN_POPULER,
        self::URUTAN_TERBARU,
        self::URUTAN_TERLAMA,
        self::URUTAN_ANGGOTA_TERBANYAK,
    ];

    protected $fillable = [
        'id_pengajuan_komunitas',
        'logo_komunitas',
        'deskripsi',
        'status_komunitas',
        'alasan_penghentian',
        'tanggal_dihentikan',
        'tanggal_publikasi',
    ];

    protected $casts = [
        'tanggal_publikasi' => 'datetime',
        'tanggal_dihentikan' => 'datetime',
        'baru' => 'boolean',
    ];

    protected $appends = ['logo_url'];

    protected $hidden = ['logo_komunitas'];

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(PengajuanKomunitas::class, 'id_pengajuan_komunitas', 'id_pengajuan_komunitas');
    }

    public function anggota(): HasMany
    {
        return $this->hasMany(AnggotaKomunitas::class, 'id_komunitas', 'id_komunitas');
    }

    public function anggotaAktif(): HasMany
    {
        return $this->anggota()->where('status_anggota', AnggotaKomunitas::STATUS_AKTIF);
    }

    public function posting(): HasMany
    {
        return $this->hasMany(PostingKomunitas::class, 'id_komunitas', 'id_komunitas');
    }

    /** R12.09: hanya komunitas Aktif yang tampil di daftar, pencarian, dan profil. */
    public function scopeAktif(Builder $query): Builder
    {
        return $query->where('komunitas.status_komunitas', self::STATUS_AKTIF);
    }

    /**
     * Data kartu komunitas (nama, tujuan, logo, deskripsi, jumlah anggota) dalam 2 query:
     * join pengajuan untuk nama/tujuan + subquery hitung anggota aktif.
     * baru = dipublikasikan dalam 8 jam terakhir (R12.12).
     */
    public function scopeDenganRingkasan(Builder $query): Builder
    {
        return $query
            ->join('pengajuan_komunitas as pk', 'pk.id_pengajuan_komunitas', '=', 'komunitas.id_pengajuan_komunitas')
            ->select([
                'komunitas.id_komunitas',
                'komunitas.id_pengajuan_komunitas',
                'komunitas.logo_komunitas',
                'komunitas.deskripsi',
                'komunitas.status_komunitas',
                'komunitas.tanggal_publikasi',
                'pk.nama_komunitas',
                'pk.tujuan_komunitas',
                'pk.id_player as id_player_pembuat',
            ])
            ->selectRaw(
                'CASE WHEN komunitas.tanggal_publikasi >= ? THEN 1 ELSE 0 END as baru',
                [now()->subHours(self::JAM_BARU)]
            )
            ->withCount(['anggotaAktif as jumlah_anggota']);
    }

    /**
     * SD Jelajahi Komunitas: where(status_komunitas = 'Aktif')->orderBy(urutan) — R12.11.
     * Populer (bawaan): jumlah posting 7 hari DESC, jumlah anggota DESC, tanggal_publikasi DESC
     *   (komunitas tanpa posting 7 hari tetap tampil di bawah).
     * Terbaru / Terlama: tanggal_publikasi. Anggota terbanyak: jumlah anggota aktif.
     * Dipakai setelah denganRingkasan() (butuh alias jumlah_anggota).
     */
    public function scopeUrutkan(Builder $query, string $urutan): Builder
    {
        return match ($urutan) {
            self::URUTAN_TERBARU => $query
                ->orderByDesc('komunitas.tanggal_publikasi')
                ->orderByDesc('komunitas.id_komunitas'),
            self::URUTAN_TERLAMA => $query
                ->orderBy('komunitas.tanggal_publikasi')
                ->orderBy('komunitas.id_komunitas'),
            self::URUTAN_ANGGOTA_TERBANYAK => $query
                ->orderByDesc('jumlah_anggota')
                ->orderByDesc('komunitas.tanggal_publikasi')
                ->orderByDesc('komunitas.id_komunitas'),
            default => $query
                ->withCount(['posting as jumlah_posting_7_hari' => self::postingTujuhHari()])
                ->orderByDesc('jumlah_posting_7_hari')
                ->orderByDesc('jumlah_anggota')
                ->orderByDesc('komunitas.tanggal_publikasi')
                ->orderByDesc('komunitas.id_komunitas'),
        };
    }

    /** Posting Aktif dalam 7 hari terakhir (R12.04). */
    private static function postingTujuhHari(): \Closure
    {
        $sejak = now()->subDays(self::HARI_POPULER);

        return fn ($q) => $q->where('status_posting', PostingKomunitas::STATUS_AKTIF)
            ->where('created_at', '>=', $sejak);
    }

    /**
     * SD Jelajahi Komunitas: komunitasPopuler() — R12.04.
     * Minimal 1 posting dalam 7 hari terakhir, urut jumlah posting 7 hari terbanyak, jumlah anggota terbanyak,
     * lalu yang terbaru dipublikasikan.
     */
    public static function komunitasPopuler(int $batas = self::BATAS_POPULER): Collection
    {
        return static::aktif()
            ->denganRingkasan()
            ->whereHas('posting', self::postingTujuhHari())
            ->urutkan(self::URUTAN_POPULER)
            ->limit($batas)
            ->get();
    }

    /**
     * SD Keluar: arsipkan() — R13.04.
     * Satu-satunya anggota keluar → komunitas Diarsipkan (tidak tampil di daftar, pencarian, profil).
     */
    public function arsipkan(): void
    {
        $this->update(['status_komunitas' => self::STATUS_DIARSIPKAN]);
    }

    /**
     * SD Tinjau Laporan Komunitas: hentikan() — R17.03, R17.04.
     * Komunitas langsung tidak dapat diakses (scope aktif()); alasan & tanggal penghentian disimpan untuk
     * halaman informasi penghentian (R18.08). Hanya dapat dipulihkan lewat banding komunitas (pulihkan()).
     */
    public function hentikan(?string $alasanPenghentian = null): void
    {
        $this->update([
            'status_komunitas' => self::STATUS_DIHENTIKAN,
            'alasan_penghentian' => $alasanPenghentian,
            'tanggal_dihentikan' => now(),
        ]);
    }

    /**
     * SD Tinjau Banding Komunitas: pulihkan() — R18.10.
     * Komunitas aktif kembali beserta anggota, posting, dan komentarnya (data tidak pernah dihapus).
     * alasan_penghentian & tanggal_dihentikan tetap disimpan sebagai riwayat.
     */
    public function pulihkan(): void
    {
        $this->update(['status_komunitas' => self::STATUS_AKTIF]);
    }

    /**
     * SD Mengubah Informasi Komunitas: ubahInformasi(deskripsi, logo_komunitas) — R11.04.
     * Deskripsi kosong disimpan NULL. Logo hanya diganti jika ada file baru; file logo lama dihapus.
     * Nama & tujuan komunitas tidak dapat diubah.
     */
    public function ubahInformasi(?string $deskripsi, ?string $logoKomunitas = null): void
    {
        $logoLama = $this->logo_komunitas;

        $this->deskripsi = ($deskripsi !== null && trim($deskripsi) !== '') ? trim($deskripsi) : null;
        if ($logoKomunitas !== null) {
            $this->logo_komunitas = $logoKomunitas;
        }
        $this->save();

        if ($logoKomunitas !== null && $logoLama && $logoLama !== $logoKomunitas) {
            Storage::disk('public')->delete($logoLama);
        }
    }

    /** Tanggal dikirim sebagai "Y-m-d H:i:s" waktu lokal (bukan ISO UTC) agar FE tidak bergeser tanggal. */
    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }

    public function getLogoUrlAttribute(): ?string
    {
        return $this->logo_komunitas ? asset('storage/' . $this->logo_komunitas) : null;
    }
}