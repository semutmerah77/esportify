<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fase 3 — Komentar Posting (R14.02, R14.04–R14.07).
 * PB-05: menulis & melihat komentar. PB-06: hapusOlehAdmin(kategori_pelanggaran, keterangan_pelanggaran).
 * PB-08: relasi laporan (R15.06).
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
        'keterangan_pelanggaran',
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

    /** Laporan untuk komentar ini (PB-08). */
    public function laporan(): HasMany
    {
        return $this->hasMany(LaporanKonten::class, 'id_konten', 'id_komentar')
            ->where('jenis_konten', LaporanKonten::JENIS_KOMENTAR);
    }

    /**
     * SD Hapus Komentar / Tinjau Laporan: hapusOlehAdmin(kategori_pelanggaran, keterangan_pelanggaran) — R13.01, R14.07, R16.04.
     * Data tetap tersimpan (soft delete), status menjadi Dihapus dan tidak ditampilkan lagi (R14.07).
     * Kategori: alasan yang dipilih Admin Komunitas, atau kategori laporan terbanyak (PB-08).
     * Keterangan: hanya untuk kategori Lainnya saat dihapus langsung; lewat tinjauan laporan selalu NULL.
     */
    public function hapusOlehAdmin(string $kategoriPelanggaran, ?string $keteranganPelanggaran = null): void
    {
        $this->update([
            'status_komentar' => self::STATUS_DIHAPUS,
            'kategori_pelanggaran' => $kategoriPelanggaran,
            'keterangan_pelanggaran' => $keteranganPelanggaran,
            'tanggal_dihapus' => now(),
        ]);
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}