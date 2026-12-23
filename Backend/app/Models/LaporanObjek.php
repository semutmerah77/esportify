<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection as EloquentCollection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Fase 3 PB-10 / PB-11 / PB-12 — Laporan Objek (R15.01–R15.07, R17.01–R17.09).
 * Laporan komunitas, turnamen, dan akun oleh Player, ditinjau Admin Platform.
 * Tanpa batas minimum: 1 laporan langsung masuk daftar tinjauan, diurutkan dari jumlah pelapor terbanyak.
 */
class LaporanObjek extends Model
{
    protected $table = 'laporan_objek';

    protected $primaryKey = 'id_laporan_objek';

    public const JENIS_KOMUNITAS = 'komunitas';
    public const JENIS_TURNAMEN = 'turnamen';
    public const JENIS_AKUN = 'akun';
    public const JENIS_OBJEK = [self::JENIS_KOMUNITAS, self::JENIS_TURNAMEN, self::JENIS_AKUN];

    public const STATUS_MENUNGGU = 'Menunggu';
    /** Revisi PB-18/PB-19 (R17.14): tindakan sedang dalam masa banding turnamen, tidak tampil di daftar tinjauan. */
    public const STATUS_MENUNGGU_BANDING = 'Menunggu Banding';
    public const STATUS_DITINDAKLANJUTI = 'Ditindaklanjuti';
    public const STATUS_DITOLAK = 'Ditolak';

    public const KATEGORI_LAINNYA = 'Lainnya';

    /** R15.03: kategori laporan per objek. */
    public const KATEGORI_LAPORAN = [
        self::JENIS_KOMUNITAS => [
            'Perjudian',
            'Penipuan',
            'Ujaran kebencian/SARA',
            'Konten tidak pantas',
            'Konten ilegal',
            self::KATEGORI_LAINNYA,
        ],
        self::JENIS_TURNAMEN => [
            'Penipuan hadiah',
            'Turnamen fiktif',
            'Manipulasi hasil',
            self::KATEGORI_LAINNYA,
        ],
        self::JENIS_AKUN => [
            'Spam/promosi berlebihan',
            'Kata kasar/pelecehan',
            'Kecurangan pertandingan',
            'Ujaran kebencian/SARA',
            'Akun palsu/menyamar',
            'Konten tidak pantas',
            'Penipuan',
            'Promosi judi',
            self::KATEGORI_LAINNYA,
        ],
    ];

    /** R15.03, R15.04 */
    public const MAKS_KETERANGAN = 500;
    public const MAKS_BUKTI = 3;
    public const MAKS_BUKTI_KB = 2048;

    public const PER_HALAMAN = 20;

    protected $fillable = [
        'id_pelapor',
        'jenis_objek',
        'id_objek',
        'kategori_laporan',
        'keterangan',
        'status_laporan',
        'tanggal_tindakan',
    ];

    protected $casts = [
        'tanggal_tindakan' => 'datetime',
    ];

    public function pelapor(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'id_pelapor', 'id_player');
    }

    public function bukti(): HasMany
    {
        return $this->hasMany(BuktiLaporan::class, 'id_laporan_objek', 'id_laporan_objek');
    }

    /** Laporan yang masih ditinjau (belum diproses Admin Platform). */
    public const STATUS_AKTIF = [self::STATUS_MENUNGGU, self::STATUS_MENUNGGU_BANDING];

    /**
     * SD Laporkan Komunitas/Turnamen/Akun: sudahMelaporkan(id_pelapor, jenis_objek, id_objek) — R15.05.
     * Revisi UAT: hanya laporan yang masih ditinjau (Menunggu / Menunggu Banding).
     * Laporan yang sudah Ditolak / Ditindaklanjuti tidak menghalangi laporan baru atas objek yang sama.
     */
    public static function sudahMelaporkan(int $idPelapor, string $jenisObjek, int $idObjek): bool
    {
        return static::where('id_pelapor', $idPelapor)
            ->where('jenis_objek', $jenisObjek)
            ->where('id_objek', $idObjek)
            ->whereIn('status_laporan', self::STATUS_AKTIF)
            ->exists();
    }

    /**
     * Laporan milik Player atas suatu objek (untuk keterangan "Kamu telah melaporkan … ini", R15.06), atau null.
     */
    public static function getLaporanSaya(?int $idPelapor, string $jenisObjek, int $idObjek): ?self
    {
        if (!$idPelapor) {
            return null;
        }

        return static::where('id_pelapor', $idPelapor)
            ->where('jenis_objek', $jenisObjek)
            ->where('id_objek', $idObjek)
            // Revisi UAT: pelapor bisa punya beberapa laporan atas objek yang sama → ambil yang terbaru
            ->orderByDesc('id_laporan_objek')
            ->first(['id_laporan_objek', 'status_laporan', 'created_at']);
    }

    /**
     * SD Tinjau Laporan: getDaftarObjekTerlapor(jenis_objek) — R17.01.
     * Laporan Menunggu per objek: COUNT(DISTINCT id_pelapor), kategori_terbanyak, laporan_terakhir;
     * urut jumlah_pelapor DESC, laporan_terakhir DESC (SD 25–27 terbaru). Tanpa batas minimum (tanpa HAVING).
     */
    public static function getDaftarObjekTerlapor(string $jenisObjek): LengthAwarePaginator
    {
        $daftar = DB::table('laporan_objek')
            ->where('jenis_objek', $jenisObjek)
            ->where('status_laporan', self::STATUS_MENUNGGU)
            ->groupBy('id_objek')
            ->select([
                'id_objek',
                DB::raw('COUNT(DISTINCT id_pelapor) as jumlah_pelapor'),
                DB::raw('MIN(created_at) as laporan_pertama'),
                DB::raw('MAX(created_at) as laporan_terakhir'),
            ])
            ->orderByDesc('jumlah_pelapor')
            ->orderByDesc('laporan_terakhir')
            ->orderBy('id_objek')
            ->paginate(self::PER_HALAMAN);

        // kategori_terbanyak per objek dalam satu query (aturan sama dengan getKategoriTerbanyak)
        $daftarId = collect($daftar->items())->pluck('id_objek')->all();
        $kategoriTerbanyak = $daftarId ? DB::table('laporan_objek')
            ->where('jenis_objek', $jenisObjek)
            ->whereIn('id_objek', $daftarId)
            ->where('status_laporan', self::STATUS_MENUNGGU)
            ->groupBy('id_objek', 'kategori_laporan')
            ->select('id_objek', 'kategori_laporan', DB::raw('COUNT(*) as jumlah'), DB::raw('MIN(created_at) as laporan_pertama'))
            ->orderByDesc('jumlah')
            ->orderBy('laporan_pertama')
            ->get()
            ->groupBy('id_objek')
            ->map(fn ($k) => $k->first()->kategori_laporan) : collect();

        $daftar->getCollection()->each(function ($objek) use ($kategoriTerbanyak) {
            $objek->kategori_terbanyak = $kategoriTerbanyak[$objek->id_objek] ?? null;
        });

        return $daftar;
    }

    /**
     * SD Tinjau Laporan: getLaporanPerObjek(jenis_objek, id_objek) — laporan Menunggu
     * beserta pelapor dan bukti, terbaru di atas.
     */
    public static function getLaporanPerObjek(string $jenisObjek, int $idObjek): LengthAwarePaginator
    {
        return static::with(['pelapor.user:id_user,username', 'bukti'])
            ->where('jenis_objek', $jenisObjek)
            ->where('id_objek', $idObjek)
            ->where('status_laporan', self::STATUS_MENUNGGU)
            ->orderByDesc('created_at')
            ->orderByDesc('id_laporan_objek')
            ->paginate(self::PER_HALAMAN);
    }

    /**
     * SD Tinjau Laporan Akun: getLaporanSebelumnya(jenis_objek, id_objek) — R17.09.
     * Laporan yang sudah ditindaklanjuti tetap tersimpan dan ditampilkan kembali (tidak di-reset).
     */
    public static function getLaporanSebelumnya(string $jenisObjek, int $idObjek): EloquentCollection
    {
        return static::with(['pelapor.user:id_user,username', 'bukti'])
            ->where('jenis_objek', $jenisObjek)
            ->where('id_objek', $idObjek)
            ->where('status_laporan', self::STATUS_DITINDAKLANJUTI)
            ->orderByDesc('created_at')
            ->orderByDesc('id_laporan_objek')
            ->get();
    }

    /**
     * SD Tinjau Laporan Komunitas/Turnamen/Akun: getKategoriTerbanyak(jenis_objek, id_objek) : string — R17.03, R17.07.
     * Kategori laporan Menunggu yang paling banyak dilaporkan; jika jumlahnya sama, yang paling awal dilaporkan.
     * Null jika tidak ada laporan Menunggu.
     */
    public static function getKategoriTerbanyak(string $jenisObjek, int $idObjek): ?string
    {
        return DB::table('laporan_objek')
            ->where('jenis_objek', $jenisObjek)
            ->where('id_objek', $idObjek)
            ->where('status_laporan', self::STATUS_MENUNGGU)
            ->groupBy('kategori_laporan')
            ->select('kategori_laporan', DB::raw('COUNT(*) as jumlah'), DB::raw('MIN(created_at) as laporan_pertama'))
            ->orderByDesc('jumlah')
            ->orderBy('laporan_pertama')
            ->first()?->kategori_laporan;
    }

    /** Ringkasan kategori laporan Menunggu untuk satu objek (terbanyak di atas). */
    public static function getRingkasanKategori(string $jenisObjek, int $idObjek): Collection
    {
        return DB::table('laporan_objek')
            ->where('jenis_objek', $jenisObjek)
            ->where('id_objek', $idObjek)
            ->where('status_laporan', self::STATUS_MENUNGGU)
            ->groupBy('kategori_laporan')
            ->select('kategori_laporan', DB::raw('COUNT(*) as jumlah'), DB::raw('MIN(created_at) as pertama'))
            ->orderByDesc('jumlah')
            ->orderBy('pertama')
            ->get()
            ->map(fn ($k) => ['kategori_laporan' => $k->kategori_laporan, 'jumlah' => (int) $k->jumlah]);
    }

    /**
     * SD Tinjau Laporan: tindakLanjuti(jenis_objek, id_objek) — R15.07.
     * Semua laporan Menunggu untuk objek itu menjadi Ditindaklanjuti.
     * Mengembalikan daftar pelapor (id_user, jenis_objek, id_objek) untuk notifikasi.
     */
    public static function tindakLanjuti(string $jenisObjek, int $idObjek, bool $termasukMenungguBanding = false): Collection
    {
        // Revisi PB-18/PB-19: saat sanksi masa banding berlaku, laporan Menunggu Banding ikut ditindaklanjuti
        $status = $termasukMenungguBanding
            ? [self::STATUS_MENUNGGU, self::STATUS_MENUNGGU_BANDING]
            : [self::STATUS_MENUNGGU];

        $daftarPelapor = DB::table('laporan_objek as lo')
            ->join('players as p', 'p.id_player', '=', 'lo.id_pelapor')
            ->where('lo.jenis_objek', $jenisObjek)
            ->where('lo.id_objek', $idObjek)
            ->whereIn('lo.status_laporan', $status)
            ->lockForUpdate()
            ->get(['lo.id_laporan_objek', 'lo.id_pelapor', 'p.id_user', 'lo.jenis_objek', 'lo.id_objek']);

        if ($daftarPelapor->isNotEmpty()) {
            static::whereIn('id_laporan_objek', $daftarPelapor->pluck('id_laporan_objek'))->update([
                'status_laporan' => self::STATUS_DITINDAKLANJUTI,
                'tanggal_tindakan' => now(),
            ]);
        }

        return $daftarPelapor;
    }

    /**
     * SD Tinjau Laporan / Tinjau Banding Turnamen: tolak(jenis_objek, id_objek) — R15.07, R17.17.
     * Semua laporan Menunggu untuk objek itu menjadi Ditolak, tanpa notifikasi.
     * Mengembalikan jumlah laporan yang ditolak.
     */
    public static function tolak(string $jenisObjek, int $idObjek, string $status = self::STATUS_MENUNGGU): int
    {
        // Revisi PB-18: banding turnamen diterima → laporan Menunggu Banding menjadi Ditolak (status = Menunggu Banding)
        return static::where('jenis_objek', $jenisObjek)
            ->where('id_objek', $idObjek)
            ->where('status_laporan', $status)
            ->update([
                'status_laporan' => self::STATUS_DITOLAK,
                'tanggal_tindakan' => now(),
            ]);
    }

    /**
     * SD Tinjau Laporan Turnamen/Akun: tandaiMenungguBanding(jenis_objek, id_objek) — R17.14.
     * Laporan Menunggu untuk objek itu menjadi 'Menunggu Banding' (keluar dari daftar tinjauan laporan).
     */
    public static function tandaiMenungguBanding(string $jenisObjek, int $idObjek): int
    {
        return static::where('jenis_objek', $jenisObjek)
            ->where('id_objek', $idObjek)
            ->where('status_laporan', self::STATUS_MENUNGGU)
            ->update(['status_laporan' => self::STATUS_MENUNGGU_BANDING]);
    }

    /**
     * Objek terkait sanksi masa banding milik user: laporan Menunggu Banding atas akun itu sendiri
     * atau atas turnamen yang diselenggarakannya. Satu akun hanya punya satu sanksi Menunggu Banding,
     * jadi seluruh objek ini milik sanksi tersebut. Hasil: [['jenis_objek' => …, 'id_objek' => …], …].
     */
    public static function getObjekMenungguBanding(int $idUser): array
    {
        $idTurnamen = Turnamen::milikUser($idUser)->pluck('id_turnamen');

        return DB::table('laporan_objek')
            ->where('status_laporan', self::STATUS_MENUNGGU_BANDING)
            ->where(fn ($q) => $q
                ->where(fn ($a) => $a->where('jenis_objek', self::JENIS_AKUN)->where('id_objek', $idUser))
                ->orWhere(fn ($t) => $t->where('jenis_objek', self::JENIS_TURNAMEN)->whereIn('id_objek', $idTurnamen)))
            ->select('jenis_objek', 'id_objek')
            ->distinct()
            ->get()
            ->map(fn ($o) => ['jenis_objek' => $o->jenis_objek, 'id_objek' => (int) $o->id_objek])
            ->all();
    }

    /**
     * SD Melihat Dashboard Admin: hitungLaporanMenunggu() — COUNT(DISTINCT jenis_objek, id_objek)
     * untuk laporan Menunggu (jumlah objek yang menunggu tinjauan, R19.02).
     */
    public static function hitungLaporanMenunggu(): int
    {
        $objekMenunggu = DB::table('laporan_objek')
            ->where('status_laporan', self::STATUS_MENUNGGU)
            ->select('jenis_objek', 'id_objek')
            ->distinct();

        return DB::query()->fromSub($objekMenunggu, 'objek_menunggu')->count();
    }

    public function format(): array
    {
        return [
            'id_laporan_objek' => $this->id_laporan_objek,
            'pelapor' => $this->pelapor ? [
                'id_player' => $this->pelapor->id_player,
                'username' => $this->pelapor->user?->username,
                'avatar_url' => $this->pelapor->avatar ? asset('storage/' . $this->pelapor->avatar) : null,
            ] : null,
            'kategori_laporan' => $this->kategori_laporan,
            'keterangan' => $this->keterangan,
            'status_laporan' => $this->status_laporan,
            'bukti' => $this->relationLoaded('bukti')
                ? $this->bukti->map(fn (BuktiLaporan $b) => [
                    'id_bukti_laporan' => $b->id_bukti_laporan,
                    'url' => $b->url,
                ])->values()
                : [],
            'created_at' => $this->created_at?->toDateTimeString(),
            'tanggal_tindakan' => $this->tanggal_tindakan?->toDateTimeString(),
        ];
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}