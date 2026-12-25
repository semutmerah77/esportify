<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Facades\DB;

/**
 * Fase 3 — Posting Komunitas (R12.04, R14.01–R14.04, R14.07, R16.04).
 * PB-05: getBerandaKomunitas. PB-06: hapusOlehAdmin(kategori_pelanggaran, keterangan_pelanggaran).
 * PB-08: relasi laporan (R15.06), sorot di beranda. F3-US56: hitungPostingBaru sejak terakhir_dilihat (R12.10).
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
        'keterangan_pelanggaran',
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
     * SD Posting Komunitas: getBerandaKomunitas(id_komunitas, id_player, sorot) — R14.01.
     * Hanya posting Aktif (R14.07: posting yang dihapus tidak ditampilkan). Terbaru di atas, 10 per halaman.
     * Penulis & jumlah komentar aktif diambil sekaligus (tanpa N+1).
     * dilaporkan_saya: posting yang pernah dilaporkan Player ini disembunyikan darinya (R15.06, PB-08).
     * sorot (PB-08 Lihat Konten): posting itu ditaruh paling atas di halaman 1 dan tidak muncul lagi
     * di urutan normal. Controller hanya meneruskan sorot untuk Admin Komunitas.
     * id_player null: Admin Platform melihat beranda dalam mode lihat saja (PB-11, R17.02).
     */
    public static function getBerandaKomunitas(int $idKomunitas, ?int $idPlayer, ?int $sorot = null): LengthAwarePaginator
    {
        return static::with('player.user:id_user,username')
            ->withCount('komentarAktif as jumlah_komentar')
            ->withExists(['laporan as dilaporkan_saya' => fn ($q) => $q->where('id_pelapor', $idPlayer)])
            ->where('id_komunitas', $idKomunitas)
            ->where('status_posting', self::STATUS_AKTIF)
            ->when($sorot, fn ($q) => $q->orderByRaw('CASE WHEN id_posting = ? THEN 0 ELSE 1 END', [$sorot]))
            ->orderByDesc('created_at')
            ->orderByDesc('id_posting')
            ->paginate(self::PER_HALAMAN);
    }

    /**
     * SD Komunitas Saya: hitungPostingBaru(daftar_id_komunitas, id_player) — F3-US56, R12.10.
     * Jumlah posting Aktif yang dibuat setelah anggota terakhir membuka beranda (terakhir_dilihat;
     * jika NULL sejak tanggal_bergabung), tanpa posting milik sendiri dan tanpa posting yang pernah
     * dilaporkan Player ini. 1 query (GROUP BY id_komunitas).
     * Hasil: [id_komunitas => jumlah]; komunitas tanpa posting baru tidak ada di array (berarti 0).
     */
    public static function hitungPostingBaru(array $daftarIdKomunitas, int $idPlayer): array
    {
        if (!$daftarIdKomunitas) {
            return [];
        }

        return static::query()
            ->join('anggota_komunitas as ak', function ($j) use ($idPlayer) {
                $j->on('ak.id_komunitas', '=', 'posting_komunitas.id_komunitas')
                    ->where('ak.id_player', $idPlayer)
                    ->where('ak.status_anggota', AnggotaKomunitas::STATUS_AKTIF);
            })
            ->whereIn('posting_komunitas.id_komunitas', $daftarIdKomunitas)
            ->where('posting_komunitas.status_posting', self::STATUS_AKTIF)
            ->whereColumn('posting_komunitas.created_at', '>', DB::raw('COALESCE(ak.terakhir_dilihat, ak.tanggal_bergabung)'))
            ->where('posting_komunitas.id_player', '!=', $idPlayer)
            ->whereDoesntHave('laporan', fn ($q) => $q->where('id_pelapor', $idPlayer))
            ->groupBy('posting_komunitas.id_komunitas')
            ->selectRaw('posting_komunitas.id_komunitas, COUNT(*) as jumlah')
            ->pluck('jumlah', 'id_komunitas')
            ->map(fn ($n) => (int) $n)
            ->all();
    }

    public function getFotoUrlAttribute(): ?string
    {
        return $this->foto_posting ? asset('storage/' . $this->foto_posting) : null;
    }

    /**
     * SD Hapus Postingan / Tinjau Laporan: hapusOlehAdmin(kategori_pelanggaran, keterangan_pelanggaran) — R13.01, R14.07, R16.04.
     * Data tetap tersimpan (soft delete), status menjadi Dihapus dan tidak ditampilkan lagi (R14.07).
     * Kategori: alasan yang dipilih Admin Komunitas, atau kategori laporan terbanyak (PB-08).
     * Keterangan: hanya untuk kategori Lainnya saat dihapus langsung; lewat tinjauan laporan selalu NULL.
     */
    public function hapusOlehAdmin(string $kategoriPelanggaran, ?string $keteranganPelanggaran = null): void
    {
        $this->update([
            'status_posting' => self::STATUS_DIHAPUS,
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