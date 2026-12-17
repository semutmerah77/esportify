<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

/**
 * Fase 3 PB-01 & PB-02 — Pengajuan Komunitas (R11.01–R11.08).
 */
class PengajuanKomunitas extends Model
{
    protected $table = 'pengajuan_komunitas';

    protected $primaryKey = 'id_pengajuan_komunitas';

    public const STATUS_MENUNGGU = 'Menunggu';
    public const STATUS_DISETUJUI = 'Disetujui';
    public const STATUS_DITOLAK = 'Ditolak';

    /** Revisi Sprint 3 (R11.06): kategori alasan penolakan; Lainnya wajib keterangan (maks 500). */
    public const KATEGORI_LAINNYA = 'Lainnya';
    public const KATEGORI_PENOLAKAN = [
        'Melanggar aturan ESPORTIFY',
        'Mengarah ke kegiatan ilegal',
        'Komunitas yang sama persis sudah ada',
        'Pengajuan spam/tidak serius',
        self::KATEGORI_LAINNYA,
    ];
    public const MAKS_KETERANGAN = 500;

    /** R11.08: maksimal pengajuan berstatus Menunggu per Player. */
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
    ];

    protected $casts = [
        'tanggal_pengajuan' => 'datetime',
        'tanggal_verifikasi' => 'datetime',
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

    public function scopeMenunggu(Builder $query): Builder
    {
        return $query->where('status_pengajuan_komunitas', self::STATUS_MENUNGGU);
    }

    /** Jumlah pengajuan berstatus Menunggu milik Player (R11.08). */
    public static function jumlahMenunggu(int $idPlayer): int
    {
        return static::where('id_player', $idPlayer)
            ->where('status_pengajuan_komunitas', self::STATUS_MENUNGGU)
            ->count();
    }

    /**
     * SD Pengajuan Komunitas: batasPengajuanTercapai(id_player) — R11.08.
     * true jika Player sudah memiliki 3 pengajuan berstatus Menunggu.
     */
    public static function batasPengajuanTercapai(int $idPlayer): bool
    {
        return static::jumlahMenunggu($idPlayer) >= self::MAKS_MENUNGGU;
    }

    /**
     * SD Pengajuan Komunitas: namaSudahDigunakan(nama_komunitas) — R11.03.
     * Sama dengan pengajuan yang masih Menunggu, atau pengajuan Disetujui yang komunitasnya masih Aktif.
     * Perbandingan tidak membedakan huruf besar/kecil (collation MySQL) dan spasi tepi sudah dibuang (TrimStrings).
     */
    public static function namaSudahDigunakan(string $namaKomunitas): bool
    {
        return static::where('nama_komunitas', trim($namaKomunitas))
            ->where(function ($q) {
                $q->where('status_pengajuan_komunitas', self::STATUS_MENUNGGU)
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

    /** Fase 3 PB-15 — SD Melihat Dashboard Admin: hitungPengajuanKomunitasMenunggu() (R19.02). */
    public static function hitungPengajuanKomunitasMenunggu(): int
    {
        return static::where('status_pengajuan_komunitas', self::STATUS_MENUNGGU)->count();
    }
}