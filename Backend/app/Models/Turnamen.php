<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Turnamen extends Model
{
    protected $table = 'turnamen';

    protected $primaryKey = 'id_turnamen';

    protected $fillable = [
        'id_pengajuan',
        'id_penyelenggara',
        'status',
        'status_sebelumnya',
        'jadwal_pendaftaran_tutup',
        'jadwal_main',
        'jadwal_pendaftaran_tutup_baru',
        'jadwal_main_baru',
        'waktu_mulai_koreksi',
        'alasan_penghentian',
        'tanggal_dihentikan',
    ];

    protected $casts = [
        'jadwal_pendaftaran_tutup' => 'datetime',
        'jadwal_main' => 'datetime',
        'jadwal_pendaftaran_tutup_baru' => 'datetime',
        'jadwal_main_baru' => 'datetime',
        'waktu_mulai_koreksi' => 'datetime',
        'tanggal_dihentikan' => 'datetime',
    ];

    /**
     * PB-24: jadwal awal disalin dari pengajuan saat turnamen dibuat
     * (Admin menyetujui pengajuan), supaya controller Admin tidak perlu diubah.
     */
    protected static function booted(): void
    {
        static::creating(function (Turnamen $turnamen) {
            if ($turnamen->jadwal_pendaftaran_tutup !== null && $turnamen->jadwal_main !== null) {
                return;
            }

            $pengajuan = PengajuanTurnamen::find($turnamen->id_pengajuan);
            $turnamen->jadwal_pendaftaran_tutup ??= $pengajuan?->jadwal_pendaftaran_tutup;
            $turnamen->jadwal_main ??= $pengajuan?->jadwal_main;
        });
    }

    // ==========================================
    // JADWAL (PB-24)
    // Aktif = hasil perpanjangan kalau ada, kalau tidak jadwal awal.
    // Selalu pakai *Aktif() untuk logika & tampilan operasional.
    // ==========================================

    public function jadwalPendaftaranTutupAwal(): ?Carbon
    {
        return $this->jadwal_pendaftaran_tutup ?? $this->pengajuan?->jadwal_pendaftaran_tutup;
    }

    public function jadwalMainAwal(): ?Carbon
    {
        return $this->jadwal_main ?? $this->pengajuan?->jadwal_main;
    }

    public function jadwalPendaftaranTutupAktif(): ?Carbon
    {
        return $this->jadwal_pendaftaran_tutup_baru ?? $this->jadwalPendaftaranTutupAwal();
    }

    public function jadwalMainAktif(): ?Carbon
    {
        return $this->jadwal_main_baru ?? $this->jadwalMainAwal();
    }

    public function sudahDiperpanjang(): bool
    {
        return $this->jadwal_pendaftaran_tutup_baru !== null || $this->jadwal_main_baru !== null;
    }

    public const STATUS_DIBATALKAN = 'dibatalkan';

    /** Fase 3 PB-11/PB-12: dihentikan Admin Platform (R17.05, R17.11). */
    public const STATUS_DIHENTIKAN = 'dihentikan';

    /** Turnamen aktif (dapat dihentikan saat penyelenggara di-suspend, R17.11). */
    public const STATUS_AKTIF = ['pendaftaran', 'berlangsung'];

    /**
     * Revisi PB-18/PB-19 (R17.14, R17.15): turnamen aktif milik akun yang sedang dalam masa banding turnamen.
     * Dibekukan: pendaftaran, verifikasi pendaftar, dan seluruh pengelolaan turnamen tidak dapat dilakukan.
     */
    public const STATUS_DALAM_PENINJAUAN = 'Dalam Peninjauan';
    public const PESAN_DALAM_PENINJAUAN = 'Turnamen sedang ditinjau Admin Platform. Pendaftaran dan pengelolaan turnamen ditutup sementara.';

    /** Turnamen sedang dibekukan karena masa banding turnamen (R17.15). */
    public function dalamPeninjauan(): bool
    {
        return $this->status === self::STATUS_DALAM_PENINJAUAN;
    }

    /** Query turnamen yang diselenggarakan user (lewat penyelenggara → player → id_user). */
    public function scopeMilikUser($query, int $idUser)
    {
        return $query->whereHas('penyelenggara.player', fn ($q) => $q->where('id_user', $idUser));
    }

    /**
     * SD Tinjau Laporan Turnamen/Komunitas/Akun: getTurnamenAktifByPenyelenggara(id_user) — R17.11, R17.14.
     * Turnamen berstatus pendaftaran/berlangsung yang diselenggarakan user.
     */
    public static function getTurnamenAktifByPenyelenggara(int $idUser)
    {
        return static::with('pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara,nomor_telepon_penyelenggara')
            ->whereIn('status', self::STATUS_AKTIF)
            ->milikUser($idUser)
            ->orderBy('id_turnamen')
            ->get();
    }

    /**
     * SD Tinjau Laporan: tandaiDalamPeninjauan(id_user) — R17.14.
     * status_sebelumnya = status, status = 'Dalam Peninjauan' untuk seluruh turnamen aktif milik user.
     * Mengembalikan daftar turnamen yang dibekukan.
     */
    public static function tandaiDalamPeninjauan(int $idUser): array
    {
        $daftarTurnamen = static::with('pengajuan:id_pengajuan,nama_turnamen')
            ->whereIn('status', self::STATUS_AKTIF)
            ->milikUser($idUser)
            ->lockForUpdate()
            ->get();

        foreach ($daftarTurnamen as $turnamen) {
            $turnamen->update([
                'status_sebelumnya' => $turnamen->status,
                'status' => self::STATUS_DALAM_PENINJAUAN,
            ]);
        }

        return $daftarTurnamen->all();
    }

    /**
     * SD Tinjau Banding Turnamen: pulihkanStatus(id_user) — R17.17.
     * Turnamen Dalam Peninjauan milik user kembali ke status sebelumnya.
     * Jika batas pendaftaran sudah terlewati, pendaftaran otomatis tertutup (alasanTurnamenTertutup
     * membaca jadwal tutup, dan scheduler turnamen:mulai memulai turnamen sesuai jadwal main).
     */
    public static function pulihkanStatus(int $idUser): array
    {
        $daftarTurnamen = static::with('pengajuan:id_pengajuan,nama_turnamen')
            ->where('status', self::STATUS_DALAM_PENINJAUAN)
            ->milikUser($idUser)
            ->lockForUpdate()
            ->get();

        foreach ($daftarTurnamen as $turnamen) {
            $turnamen->update([
                'status' => $turnamen->status_sebelumnya ?? 'pendaftaran',
                'status_sebelumnya' => null,
            ]);
        }

        return $daftarTurnamen->all();
    }

    /**
     * Revisi Asprak PB-15 — SD Melihat Dashboard Admin: hitungTurnamenAktif().
     * WAJIB NOT IN ('dibatalkan','dihentikan','selesai') (catatan SA), bukan IN ('pendaftaran','berlangsung'),
     * supaya turnamen yang pendaftarannya sudah ditutup tetapi belum berlangsung tetap terhitung aktif.
     */
    public static function hitungTurnamenAktif(): int
    {
        return static::whereNotIn('status', [self::STATUS_DIBATALKAN, self::STATUS_DIHENTIKAN, 'selesai'])->count();
    }

    /** Turnamen sudah berakhir (selesai, dibatalkan, atau dihentikan): tidak ada aksi operasional lagi. */
    public function sudahBerakhir(): bool
    {
        return in_array($this->status, ['selesai', self::STATUS_DIBATALKAN, self::STATUS_DIHENTIKAN], true);
    }

    public function pesanBerakhir(): string
    {
        return match ($this->status) {
            self::STATUS_DIBATALKAN => 'Turnamen sudah dibatalkan.',
            self::STATUS_DIHENTIKAN => 'Turnamen sudah dihentikan oleh Admin Platform.',
            default => 'Turnamen sudah selesai.',
        };
    }

    /**
     * SD Tinjau Laporan Turnamen: hentikan(alasan_penghentian) — R17.03, R17.05.
     * Seluruh aktivitas turnamen dihentikan, final, tanpa pengembalian dana melalui sistem.
     * Revisi UAT: alasan_penghentian (alasan sanksi penyelenggara) & tanggal_dihentikan disimpan
     * untuk halaman suspend penyelenggara dan Turnamen Saya peserta.
     */
    public function hentikan(?string $alasanPenghentian = null): void
    {
        $this->update([
            'status' => self::STATUS_DIHENTIKAN,
            'status_sebelumnya' => null,
            'alasan_penghentian' => $alasanPenghentian !== null ? mb_substr($alasanPenghentian, 0, 500) : null,
            'tanggal_dihentikan' => now(),
        ]);
    }

    /**
     * SD Tinjau Laporan Akun: hentikanTurnamenAktif(id_user) : array — R17.11.
     * Menghentikan semua turnamen aktif (pendaftaran/berlangsung/Dalam Peninjauan) yang diselenggarakan user tersebut.
     * Mengembalikan daftar turnamen yang dihentikan (untuk notifikasi peserta).
     */
    public static function hentikanTurnamenAktif(int $idUser, ?string $alasanPenghentian = null): array
    {
        // Revisi PB-18/PB-19: termasuk turnamen yang sedang Dalam Peninjauan (masa banding turnamen)
        $daftarTurnamen = static::with('pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara,nomor_telepon_penyelenggara')
            ->whereIn('status', [...self::STATUS_AKTIF, self::STATUS_DALAM_PENINJAUAN])
            ->milikUser($idUser)
            ->lockForUpdate()
            ->get();

        foreach ($daftarTurnamen as $turnamen) {
            $turnamen->hentikan($alasanPenghentian);
        }

        return $daftarTurnamen->all();
    }

    /**
     * Revisi UAT — SD Ajukan Banding Akun / Ajukan Banding Akun Lanjutan:
     * getTurnamenDihentikanByPenyelenggara(id_user) : array.
     * SELECT turnamen JOIN pengajuan_turnamen WHERE penyelenggara = id_user AND status = 'dihentikan'.
     * Ditampilkan di halaman informasi suspend (peserta akan menghubungi penyelenggara).
     */
    public static function getTurnamenDihentikanByPenyelenggara(int $idUser): array
    {
        return static::with('pengajuan:id_pengajuan,nama_turnamen')
            ->where('status', self::STATUS_DIHENTIKAN)
            ->milikUser($idUser)
            ->orderByDesc('tanggal_dihentikan')
            ->orderByDesc('id_turnamen')
            ->get()
            ->map(fn (Turnamen $t) => [
                'id_turnamen' => $t->id_turnamen,
                'nama_turnamen' => $t->pengajuan?->nama_turnamen,
                'alasan_penghentian' => $t->alasan_penghentian,
                'tanggal_dihentikan' => $t->tanggal_dihentikan?->toDateTimeString(),
            ])
            ->values()
            ->all();
    }

    // ==========================================
    // MASA KOREKSI HASIL FINAL (PB-21)
    // ==========================================

    public const STATUS_SELESAI = 'selesai';
    /** Masa koreksi hasil final sebelum juara ditetapkan (diperpendek dari 30 menjadi 5 menit untuk pengujian). */
    public const MASA_KOREKSI_MENIT = 5;
    public const PESAN_HASIL_TERKUNCI = 'Turnamen sudah selesai, hasil tidak dapat diubah.';

    /** SD: getStatusTurnamen(id_turnamen) — status terbaru langsung dari database. */
    public static function getStatusTurnamen(int $idTurnamen): ?string
    {
        return static::whereKey($idTurnamen)->value('status');
    }

    
    /**
     * PB-29 — SD Melihat Home Player: getTurnamenTerbaru().
     * Turnamen publik (sama dengan daftar /turnamen: bukan selesai/dibatalkan dan
     * hari main belum lewat), urut paling baru dibuat, maksimal 5 (Player::BATAS_HOME).
     */
    public static function getTurnamenTerbaru(): array
    {
        $query = static::query()
            ->join('pengajuan_turnamen as pj', 'pj.id_pengajuan', '=', 'turnamen.id_pengajuan')
            ->where(fn ($q) => $q->whereNull('turnamen.status')
                ->orWhereNotIn('turnamen.status', [self::STATUS_SELESAI, self::STATUS_DIBATALKAN, self::STATUS_DIHENTIKAN]))
            ->whereRaw(
                'COALESCE(turnamen.jadwal_main_baru, turnamen.jadwal_main, pj.jadwal_main) >= ?',
                [now()->startOfDay()->toDateTimeString()]
            );

        return [
            'total' => (clone $query)->count(),
            'data' => $query
                ->select('turnamen.*')
                ->with([
                    'pengajuan:id_pengajuan,id_game,nama_turnamen,poster,tipe_turnamen,slot,total_hadiah,jadwal_pendaftaran_tutup,jadwal_main',
                    'pengajuan.game:id_game,nama_game',
                    'pengajuan.pendanaan',
                ])
                // slot terisi = pendaftaran menunggu + diterima (1 query untuk semua)
                ->withCount(['pendaftaran as slot_terisi' => fn ($q) => $q->aktif()])
                ->orderByDesc('turnamen.created_at')
                ->orderByDesc('turnamen.id_turnamen')
                ->limit(Player::BATAS_HOME)
                ->get(),
        ];
    }

    /**
     * SD: mulaiMasaKoreksi(id_turnamen). Dipanggil saat hasil final & perebutan
     * Juara 3 lengkap, dan dipanggil lagi setiap ada koreksi (waktu di-reset).
     */
    public static function mulaiMasaKoreksi(int $idTurnamen): bool
    {
        return static::whereKey($idTurnamen)->update(['waktu_mulai_koreksi' => now()]) > 0;
    }

    /** SD: getTurnamenMasaKoreksiBerakhir() — dipakai Scheduler tiap menit. */
    public static function getTurnamenMasaKoreksiBerakhir()
    {
        return static::where('status', 'berlangsung')
            ->whereNotNull('waktu_mulai_koreksi')
            ->where('waktu_mulai_koreksi', '<=', now()->subMinutes(self::MASA_KOREKSI_MENIT))
            ->get();
    }

    public function batasMasaKoreksi(): ?Carbon
    {
        return $this->waktu_mulai_koreksi?->copy()->addMinutes(self::MASA_KOREKSI_MENIT);
    }

    public function masaKoreksiBerakhir(): bool
    {
        return $this->waktu_mulai_koreksi !== null && now()->gte($this->batasMasaKoreksi());
    }

    // ==========================================
    // STATISTIK SQUAD (PB-21) — hanya turnamen selesai & pendaftaran diterima
    // ==========================================

    /** SD: getTotalTurnamenBySquad(id_squad) */
    public static function getTotalTurnamenBySquad(int $idSquad): int
    {
        return static::where('status', self::STATUS_SELESAI)
            ->whereHas('pendaftaran', fn ($q) => $q->where('id_squad', $idSquad)->where('status_pendaftaran', 'diterima'))
            ->count();
    }

    /** SD: getTotalTurnamenBySquadAndGame(id_squad, id_game) */
    public static function getTotalTurnamenBySquadAndGame(int $idSquad, int $idGame): int
    {
        return static::where('status', self::STATUS_SELESAI)
            ->whereHas('pengajuan', fn ($q) => $q->where('id_game', $idGame))
            ->whereHas('pendaftaran', fn ($q) => $q->where('id_squad', $idSquad)->where('status_pendaftaran', 'diterima'))
            ->count();
    }

    public function pengajuanPembatalan(): HasMany
    {
        return $this->hasMany(PengajuanPembatalanTurnamen::class, 'id_turnamen', 'id_turnamen');
    }

    /**
     * Pengajuan pembatalan paling baru (kartu turnamen kelolaan).
     */
    public function pengajuanPembatalanTerakhir(): HasOne
    {
        return $this->hasOne(PengajuanPembatalanTurnamen::class, 'id_turnamen', 'id_turnamen')
            ->latestOfMany('id_pengajuan_pembatalan');
    }

    public function pengajuan(): BelongsTo
    {
        return $this->belongsTo(
            PengajuanTurnamen::class,
            'id_pengajuan',
            'id_pengajuan'
        );
    }

    public function penyelenggara(): BelongsTo
    {
        return $this->belongsTo(
            Penyelenggara::class,
            'id_penyelenggara',
            'id_penyelenggara'
        );
    }

    public function pendaftaran(): HasMany
    {
        return $this->hasMany(
            PendaftaranTurnamen::class,
            'id_turnamen',
            'id_turnamen'
        );
    }

    public function bracket(): HasOne
    {
        return $this->hasOne(BracketTurnamen::class, 'id_turnamen', 'id_turnamen');
    }

    public function pengumuman(): HasMany
    {
        return $this->hasMany(Pengumuman::class, 'id_turnamen', 'id_turnamen')
            ->latest();
    }

    /**
     * Jumlah slot yang terisi (pendaftaran menunggu + diterima).
     */
    public function slotTerisi(): int
    {
        // Sudah dihitung di query daftar (withCount 'pendaftaran as slot_terisi')
        if (array_key_exists('slot_terisi', $this->attributes)) {
            return (int) $this->attributes['slot_terisi'];
        }

        return $this->pendaftaran()->aktif()->count();
    }
}