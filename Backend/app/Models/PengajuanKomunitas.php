<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Fase 3 PB-01, PB-02 & PB-17 — Pengajuan Komunitas (R11.01–R11.12).
 */
class PengajuanKomunitas extends Model
{
    protected $table = 'pengajuan_komunitas';

    protected $primaryKey = 'id_pengajuan_komunitas';

    public const STATUS_MENUNGGU = 'Menunggu';
    public const STATUS_PERLU_REVISI = 'Perlu Revisi';
    public const STATUS_DISETUJUI = 'Disetujui';
    public const STATUS_DITOLAK = 'Ditolak';

    /** R11.08: status yang dihitung sebagai pengajuan berjalan. */
    public const STATUS_BERJALAN = [self::STATUS_MENUNGGU, self::STATUS_PERLU_REVISI];

    /** R11.12: status yang tampil di Riwayat Pengajuan Komunitas (Admin Platform). */
    public const STATUS_RIWAYAT = [self::STATUS_DISETUJUI, self::STATUS_DITOLAK, self::STATUS_PERLU_REVISI];

    /** Revisi Sprint 3 (R11.06): kategori alasan penolakan; Lainnya wajib keterangan (maks 500). */
    public const KATEGORI_LAINNYA = 'Lainnya';
    public const KATEGORI_PENOLAKAN = [
        'Melanggar aturan ESPORTIFY',
        'Mengarah ke kegiatan ilegal',
        'Komunitas yang sama persis sudah ada',
        'Pengajuan spam/tidak serius',
        self::KATEGORI_LAINNYA,
    ];

    /** Revisi Sprint 3 (R11.09): kategori alasan revisi; Lainnya wajib keterangan (maks 500). */
    public const KATEGORI_REVISI = [
        'Tujuan belum jelas',
        'Nama kurang jelas atau tidak menggambarkan komunitas',
        'Nama tidak pantas',
        'Komunitas serupa sudah ada',
        self::KATEGORI_LAINNYA,
    ];
    public const MAKS_KETERANGAN = 500;

    /** R11.11 */
    public const ALASAN_TOLAK_OTOMATIS = 'Batas waktu revisi terlewati';

    /** R11.08: maksimal pengajuan berstatus Menunggu atau Perlu Revisi per Player. */
    public const MAKS_MENUNGGU = 3;

    protected $fillable = [
        'id_player',
        'id_admin',
        'nama_komunitas',
        'tujuan_komunitas',
        'status_pengajuan_komunitas',
        'alasan_penolakan',
        'tanggal_pengajuan',
        'tanggal_verifikasi',
        'revisi_diminta_pada',
        'diajukan_ulang_pada',
        'jumlah_revisi',
    ];

    protected $casts = [
        'tanggal_pengajuan' => 'datetime',
        'tanggal_verifikasi' => 'datetime',
        'revisi_diminta_pada' => 'datetime',
        'diajukan_ulang_pada' => 'datetime',
        'jumlah_revisi' => 'integer',
    ];

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'id_player', 'id_player');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'id_admin', 'id_admin');
    }

    public function komunitas(): HasOne
    {
        return $this->hasOne(Komunitas::class, 'id_pengajuan_komunitas', 'id_pengajuan_komunitas');
    }

    /** R11.10: alasan revisi sebelumnya, urut revisi pertama → terakhir. */
    public function riwayatRevisi(): HasMany
    {
        return $this->hasMany(RiwayatRevisiPengajuanKomunitas::class, 'id_pengajuan_komunitas', 'id_pengajuan_komunitas')
            ->orderBy('revisi_ke');
    }

    public function scopeMenunggu(Builder $query): Builder
    {
        return $query->where('status_pengajuan_komunitas', self::STATUS_MENUNGGU);
    }

    /** Jumlah pengajuan berjalan (Menunggu atau Perlu Revisi) milik Player (R11.08). */
    public static function jumlahMenunggu(int $idPlayer): int
    {
        return static::where('id_player', $idPlayer)
            ->whereIn('status_pengajuan_komunitas', self::STATUS_BERJALAN)
            ->count();
    }

    /**
     * SD Pengajuan Komunitas: batasPengajuanTercapai(id_player) — R11.08.
     * true jika Player sudah memiliki 3 pengajuan berstatus Menunggu atau Perlu Revisi.
     */
    public static function batasPengajuanTercapai(int $idPlayer): bool
    {
        return static::jumlahMenunggu($idPlayer) >= self::MAKS_MENUNGGU;
    }

    /**
     * SD Pengajuan Komunitas / Revisi Pengajuan Komunitas: namaSudahDigunakan(nama_komunitas) — R11.03.
     * Sama dengan pengajuan yang masih Menunggu / Perlu Revisi, atau pengajuan Disetujui yang komunitasnya masih Aktif.
     * Saat revisi, pengajuan itu sendiri dikecualikan ($kecualiIdPengajuan).
     * Perbandingan tidak membedakan huruf besar/kecil (collation MySQL) dan spasi tepi sudah dibuang (TrimStrings).
     */
    public static function namaSudahDigunakan(string $namaKomunitas, ?int $kecualiIdPengajuan = null): bool
    {
        return static::where('nama_komunitas', trim($namaKomunitas))
            ->when($kecualiIdPengajuan, fn ($q) => $q->whereKeyNot($kecualiIdPengajuan))
            ->where(function ($q) {
                $q->whereIn('status_pengajuan_komunitas', self::STATUS_BERJALAN)
                    ->orWhere(function ($q) {
                        $q->where('status_pengajuan_komunitas', self::STATUS_DISETUJUI)
                            ->whereHas('komunitas', fn ($k) => $k->where('status_komunitas', Komunitas::STATUS_AKTIF));
                    });
            })
            ->exists();
    }

    /** SD Verifikasi Pengajuan Komunitas: setujui(admin). */
    public function setujui(Admin $admin): void
    {
        $this->update([
            'status_pengajuan_komunitas' => self::STATUS_DISETUJUI,
            'id_admin' => $admin->id_admin,
            'tanggal_verifikasi' => now(),
        ]);
    }

    /** SD Verifikasi Pengajuan Komunitas: tolak(admin, alasan_penolakan). */
    public function tolak(Admin $admin, string $alasanPenolakan): void
    {
        $this->update([
            'status_pengajuan_komunitas' => self::STATUS_DITOLAK,
            'alasan_penolakan' => $alasanPenolakan,
            'id_admin' => $admin->id_admin,
            'tanggal_verifikasi' => now(),
        ]);
    }

    // ==========================================
    // Revisi Sprint 3 — PB-17 Perlu Revisi (R11.09–R11.11)
    // ==========================================

    /** Batas kirim ulang revisi (menit). Asli 30 hari; nilai pengujian diatur di config/pengajuan_komunitas.php. */
    public static function menitBatasRevisi(): int
    {
        return (int) config('pengajuan_komunitas.batas_revisi_menit', 43200);
    }

    /** revisi_diminta_pada + batas revisi (R11.11). */
    public function batasRevisi(): ?Carbon
    {
        return $this->revisi_diminta_pada?->copy()->addMinutes(static::menitBatasRevisi());
    }

    /**
     * SD Verifikasi Pengajuan Komunitas: mintaRevisi(admin, alasan_revisi) — R11.09.
     * Dalam satu transaksi: status 'Perlu Revisi', revisi_diminta_pada = sekarang, jumlah_revisi + 1,
     * INSERT riwayat_revisi_pengajuan_komunitas.
     */
    public function mintaRevisi(Admin $admin, string $alasanRevisi): void
    {
        DB::transaction(function () use ($admin, $alasanRevisi) {
            $revisiKe = ((int) $this->jumlah_revisi) + 1;

            $this->update([
                'status_pengajuan_komunitas' => self::STATUS_PERLU_REVISI,
                'id_admin' => $admin->id_admin,
                // Catatan SA PB-02: tanggal diproses (urutan riwayat ORDER BY tanggal_verifikasi DESC)
                'tanggal_verifikasi' => now(),
                'revisi_diminta_pada' => now(),
                'jumlah_revisi' => $revisiKe,
            ]);

            RiwayatRevisiPengajuanKomunitas::create([
                'id_pengajuan_komunitas' => $this->id_pengajuan_komunitas,
                'revisi_ke' => $revisiKe,
                'alasan_revisi' => $alasanRevisi,
                'tanggal_diminta' => $this->revisi_diminta_pada,
            ]);
        });
    }

    /**
     * SD Revisi Pengajuan Komunitas: kirimUlangRevisi(nama_komunitas, tujuan_komunitas) — R11.10.
     * Status kembali Menunggu; tidak dihitung sebagai pengajuan baru (R11.08), tanggal_pengajuan tidak berubah.
     */
    public function kirimUlangRevisi(string $namaKomunitas, string $tujuanKomunitas): void
    {
        $this->update([
            'nama_komunitas' => trim($namaKomunitas),
            'tujuan_komunitas' => trim($tujuanKomunitas),
            'status_pengajuan_komunitas' => self::STATUS_MENUNGGU,
            'diajukan_ulang_pada' => now(),
            // kembali Menunggu → belum diproses lagi
            'tanggal_verifikasi' => null,
        ]);
    }

    /** SD Revisi Pengajuan Komunitas: batasRevisiTerlewati() — revisi_diminta_pada + 30 hari < sekarang (R11.11). */
    public function batasRevisiTerlewati(): bool
    {
        return $this->status_pengajuan_komunitas === self::STATUS_PERLU_REVISI
            && $this->batasRevisi() !== null
            && now()->gt($this->batasRevisi());
    }

    /**
     * SD Revisi Pengajuan Komunitas: tolakOtomatis() — R11.11, R16.03.
     * Status 'Ditolak' dengan alasan "Batas waktu revisi terlewati" + notifikasi hasil ke pengaju.
     */
    public function tolakOtomatis(): void
    {
        DB::transaction(function () {
            $this->update([
                'status_pengajuan_komunitas' => self::STATUS_DITOLAK,
                'alasan_penolakan' => self::ALASAN_TOLAK_OTOMATIS,
                'tanggal_verifikasi' => now(),
            ]);

            Notification::buatNotifikasiHasilPengajuanKomunitas($this);
        });
    }

    /**
     * Scheduler (routes/console.php): jalankan tolakOtomatis() untuk semua pengajuan Perlu Revisi
     * yang batas revisinya sudah lewat. Dipakai juga sebelum menampilkan status milik satu Player.
     */
    public static function tolakOtomatisKedaluwarsa(?int $idPlayer = null): int
    {
        $daftarPengajuan = static::where('status_pengajuan_komunitas', self::STATUS_PERLU_REVISI)
            ->where('revisi_diminta_pada', '<', now()->subMinutes(static::menitBatasRevisi()))
            ->when($idPlayer, fn ($q) => $q->where('id_player', $idPlayer))
            ->get();

        foreach ($daftarPengajuan as $pengajuan) {
            $pengajuan->tolakOtomatis();
        }

        return $daftarPengajuan->count();
    }

    /** Fase 3 PB-15 — SD Melihat Dashboard Admin: hitungPengajuanKomunitasMenunggu() (R19.02). */
    public static function hitungPengajuanKomunitasMenunggu(): int
    {
        return static::where('status_pengajuan_komunitas', self::STATUS_MENUNGGU)->count();
    }
}