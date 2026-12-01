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
 * Fase 3 — Komunitas (R12.01–R12.04, R12.09, R13.04).
 * Nama & tujuan berasal dari pengajuan_komunitas.
 */
class Komunitas extends Model
{
    protected $table = 'komunitas';

    protected $primaryKey = 'id_komunitas';

    public const STATUS_AKTIF = 'Aktif';
    public const STATUS_DIHENTIKAN = 'Dihentikan';
    public const STATUS_DIARSIPKAN = 'Diarsipkan';

    /** R12.04: rentang hari aktivitas Komunitas Populer. */
    public const HARI_POPULER = 7;

    /** Batas jumlah Komunitas Populer yang ditampilkan. */
    public const BATAS_POPULER = 10;

    protected $fillable = [
        'id_pengajuan_komunitas',
        'logo_komunitas',
        'deskripsi',
        'status_komunitas',
        'tanggal_publikasi',
    ];

    protected $casts = [
        'tanggal_publikasi' => 'datetime',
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
            ->withCount(['anggotaAktif as jumlah_anggota']);
    }

    /**
     * SD Jelajahi Komunitas: komunitasPopuler() — R12.04.
     * Minimal 1 posting dalam 7 hari terakhir, urut jumlah posting 7 hari terbanyak lalu jumlah anggota terbanyak.
     */
    public static function komunitasPopuler(int $batas = self::BATAS_POPULER): Collection
    {
        $sejak = now()->subDays(self::HARI_POPULER);
        $postingTerbaru = fn ($q) => $q->where('status_posting', PostingKomunitas::STATUS_AKTIF)
            ->where('created_at', '>=', $sejak);

        return static::aktif()
            ->denganRingkasan()
            ->whereHas('posting', $postingTerbaru)
            ->withCount(['posting as jumlah_posting_7_hari' => $postingTerbaru])
            ->orderByDesc('jumlah_posting_7_hari')
            ->orderByDesc('jumlah_anggota')
            ->orderBy('komunitas.id_komunitas')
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