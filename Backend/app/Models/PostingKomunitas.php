<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Fase 3 — Posting Komunitas (R12.04, R14.01–R14.04, R14.07, R16.04).
 * PB-05: getBerandaKomunitas. PB-06: hapusOlehAdmin(kategori_pelanggaran).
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

    /** Alasan penghapusan oleh Admin Komunitas (sama dengan kategori laporan konten, R16.04). */
    public const KATEGORI_PELANGGARAN = [
        'Spam',
        'Kata kasar/pelecehan',
        'Ujaran kebencian/SARA',
        'Konten tidak pantas',
        'Penipuan',
        'Lainnya',
    ];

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
    
    /** Laporan untuk posting ini (PB-08). */
    public function laporan(): HasMany
    {
        return $this->hasMany(LaporanKonten::class, 'id_konten', 'id_posting')
            ->where('jenis_konten', LaporanKonten::JENIS_POSTING);
    }

    /**
     * SD Posting Komunitas: getBerandaKomunitas(id_komunitas, id_player) — R14.01.
     * Hanya posting Aktif (R14.07: posting yang dihapus tidak ditampilkan). Terbaru di atas, 10 per halaman.
     * Penulis & jumlah komentar aktif diambil sekaligus (tanpa N+1).
     * id_player disiapkan untuk penanda "Kamu telah melaporkan konten ini" (R15.06, dibuat di PB-08).
     */
    public static function getBerandaKomunitas(int $idKomunitas, int $idPlayer): LengthAwarePaginator
    {
        return static::with('player.user:id_user,username')
            ->withCount('komentarAktif as jumlah_komentar')
            ->withExists(['laporan as dilaporkan_saya' => fn ($q) => $q->where('id_pelapor', $idPlayer)])
            ->where('id_komunitas', $idKomunitas)
            ->where('status_posting', self::STATUS_AKTIF)
            ->orderByDesc('created_at')
            ->orderByDesc('id_posting')
            ->paginate(self::PER_HALAMAN);
    }

    public function getFotoUrlAttribute(): ?string
    {
        return $this->foto_posting ? asset('storage/' . $this->foto_posting) : null;
    }

    /**
     * SD Hapus Postingan: hapusOlehAdmin(kategori_pelanggaran) — R13.01, R14.07.
     * Data tetap tersimpan (soft delete), status menjadi Dihapus dan tidak ditampilkan lagi (R14.07).
     * Kategori: alasan yang dipilih Admin Komunitas, atau kategori laporan terbanyak (PB-08).
     */
    public function hapusOlehAdmin(string $kategoriPelanggaran): void
    {
        $this->update([
            'status_posting' => self::STATUS_DIHAPUS,
            'kategori_pelanggaran' => $kategoriPelanggaran,
            'tanggal_dihapus' => now(),
        ]);
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}