<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fase 3 PB-08 — Laporan Konten (R15.01–R15.09, R16.04).
 * Laporan posting & komentar oleh anggota komunitas, ditinjau Admin Komunitas.
 */
class LaporanKonten extends Model
{
    protected $table = 'laporan_konten';

    protected $primaryKey = 'id_laporan_konten';

    public const JENIS_POSTING = 'posting';
    public const JENIS_KOMENTAR = 'komentar';
    public const JENIS_KONTEN = [self::JENIS_POSTING, self::JENIS_KOMENTAR];

    public const STATUS_MENUNGGU = 'Menunggu';
    public const STATUS_DITINDAKLANJUTI = 'Ditindaklanjuti';
    public const STATUS_DITOLAK = 'Ditolak';

    /** R15.03: kategori laporan posting & komentar (sama dengan kategori pelanggaran). */
    public const KATEGORI_LAPORAN = PostingKomunitas::KATEGORI_PELANGGARAN;
    public const KATEGORI_LAINNYA = 'Lainnya';

    /** R15.04 */
    public const MAKS_KETERANGAN = 500;

    /** Tab Laporan: 20 konten per halaman. */
    public const PER_HALAMAN = 20;

    protected $fillable = [
        'id_komunitas',
        'id_pelapor',
        'jenis_konten',
        'id_konten',
        'kategori_laporan',
        'keterangan',
        'status_laporan',
        'tanggal_tindakan',
    ];

    protected $casts = [
        'tanggal_tindakan' => 'datetime',
    ];

    public function komunitas(): BelongsTo
    {
        return $this->belongsTo(Komunitas::class, 'id_komunitas', 'id_komunitas');
    }

    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'id_pelapor', 'id_player');
    }

    /**
     * SD Melaporkan Posting/Komentar: sudahMelaporkan(id_player, jenis_konten, id_konten) — R15.05.
     * Berlaku untuk laporan dengan status apa pun (laporan yang ditolak tetap dihitung).
     */
    public static function sudahMelaporkan(int $idPlayer, string $jenisKonten, int $idKonten): bool
    {
        return static::where('id_pelapor', $idPlayer)
            ->where('jenis_konten', $jenisKonten)
            ->where('id_konten', $idKonten)
            ->exists();
    }

    /**
     * SD Tinjau Laporan: getLaporanPerKonten(id_komunitas) — R15.08.
     * Laporan Menunggu dikelompokkan per konten, urut jumlah pelapor terbanyak
     * (jika sama, yang paling awal dilaporkan). Konten yang sudah tidak tampil
     * (dihapus, atau komentar dari posting yang dihapus) tidak dimunculkan (R14.07).
     */
    public static function getLaporanPerKonten(int $idKomunitas): LengthAwarePaginator
    {
        return DB::table('laporan_konten as lk')
            ->leftJoin('posting_komunitas as p', function ($j) {
                $j->on('p.id_posting', '=', 'lk.id_konten')->where('lk.jenis_konten', self::JENIS_POSTING);
            })
            ->leftJoin('komentar_posting as k', function ($j) {
                $j->on('k.id_komentar', '=', 'lk.id_konten')->where('lk.jenis_konten', self::JENIS_KOMENTAR);
            })
            ->leftJoin('posting_komunitas as pk', 'pk.id_posting', '=', 'k.id_posting')
            ->where('lk.id_komunitas', $idKomunitas)
            ->where('lk.status_laporan', self::STATUS_MENUNGGU)
            ->where(function ($q) {
                $q->where('p.status_posting', PostingKomunitas::STATUS_AKTIF)
                    ->orWhere(function ($k) {
                        $k->where('k.status_komentar', KomentarPosting::STATUS_AKTIF)
                            ->where('pk.status_posting', PostingKomunitas::STATUS_AKTIF);
                    });
            })
            ->groupBy('lk.jenis_konten', 'lk.id_konten')
            ->select([
                'lk.jenis_konten',
                'lk.id_konten',
                DB::raw('COUNT(*) as jumlah_pelapor'),
                DB::raw('MIN(lk.created_at) as laporan_pertama'),
                DB::raw('MAX(lk.created_at) as laporan_terakhir'),
            ])
            ->orderByDesc('jumlah_pelapor')
            ->orderBy('laporan_pertama')
            ->orderBy('lk.jenis_konten')
            ->orderBy('lk.id_konten')
            ->paginate(self::PER_HALAMAN);
    }

    /**
     * SD Tinjau Laporan: getKategoriTerbanyak(jenis_konten, id_konten) — R16.04.
     * Kategori laporan Menunggu yang paling banyak; jika sama, kategori yang paling awal dilaporkan.
     */
    public static function getKategoriTerbanyak(string $jenisKonten, int $idKonten): ?string
    {
        return static::where('jenis_konten', $jenisKonten)
            ->where('id_konten', $idKonten)
            ->where('status_laporan', self::STATUS_MENUNGGU)
            ->groupBy('kategori_laporan')
            ->orderByRaw('COUNT(*) DESC')
            ->orderByRaw('MIN(created_at) ASC')
            ->orderByRaw('MIN(id_laporan_konten) ASC')
            ->value('kategori_laporan');
    }

    /**
     * SD Tinjau Laporan / Hapus Postingan / Hapus Komentar: tindakLanjuti(jenis_konten, id_konten) — R15.09.
     * Semua laporan Menunggu untuk konten itu menjadi Ditindaklanjuti.
     * Mengembalikan daftar pelapor (id_pelapor, id_user, id_komunitas) untuk notifikasi R15.07.
     */
    public static function tindakLanjuti(string $jenisKonten, int $idKonten): Collection
    {
        $daftarPelapor = DB::table('laporan_konten as lk')
            ->join('players as p', 'p.id_player', '=', 'lk.id_pelapor')
            ->where('lk.jenis_konten', $jenisKonten)
            ->where('lk.id_konten', $idKonten)
            ->where('lk.status_laporan', self::STATUS_MENUNGGU)
            ->lockForUpdate()
            ->get(['lk.id_laporan_konten', 'lk.id_pelapor', 'p.id_user', 'lk.id_komunitas', 'lk.jenis_konten', 'lk.id_konten']);

        if ($daftarPelapor->isNotEmpty()) {
            static::whereIn('id_laporan_konten', $daftarPelapor->pluck('id_laporan_konten'))->update([
                'status_laporan' => self::STATUS_DITINDAKLANJUTI,
                'tanggal_tindakan' => now(),
            ]);
        }

        return $daftarPelapor;
    }

    /**
     * SD Tinjau Laporan: tolak(jenis_konten, id_konten) — R15.07, R15.09.
     * Semua laporan Menunggu untuk konten itu menjadi Ditolak (tanpa notifikasi; konten tetap tersembunyi bagi pelapor).
     */
    public static function tolak(string $jenisKonten, int $idKonten): void
    {
        static::where('jenis_konten', $jenisKonten)
            ->where('id_konten', $idKonten)
            ->where('status_laporan', self::STATUS_MENUNGGU)
            ->update([
                'status_laporan' => self::STATUS_DITOLAK,
                'tanggal_tindakan' => now(),
            ]);
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}