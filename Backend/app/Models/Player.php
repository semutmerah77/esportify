<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Player extends Model
{
    protected $table = 'players';

    protected $primaryKey = 'id_player';

    protected $fillable = [
        'id_user',
        'avatar',
        'bio',
        'jenis_kelamin',
    ];

    protected $casts = [
        'terakhir_aktif' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /**
     * PB-23 — SD Lihat Badge Profil Player: getPlayerById(id_player).
     * Hanya Player dengan akun aktif (sama seperti hasil Cari Player).
     */
    public static function getPlayerById(int $idPlayer): ?self
    {
        return static::with('user')
            ->whereHas('user', fn ($q) => $q->where('status', 'aktif'))
            ->find($idPlayer);
    }

    // ==========================================
    // PB-29 — SD Melihat Home Player
    // Setiap bagian Home dibatasi 5 data (keputusan SA); sisanya lewat "Lihat semua".
    // ==========================================

    public const BATAS_HOME = 5;

    /**
     * SD: lihatTurnamenDiikuti(id_player).
     * Sama dengan /turnamen-saya: turnamen yang roster pendaftarannya memuat Player.
     */
    public static function lihatTurnamenDiikuti(int $idPlayer): array
    {
        $query = PendaftaranTurnamen::whereHas('anggota', fn ($q) => $q->where('id_player', $idPlayer));

        return [
            'total' => (clone $query)->count(),
            'data' => $query
                ->with([
                    'turnamen:id_turnamen,id_pengajuan,status,jadwal_main,jadwal_main_baru',
                    'turnamen.pengajuan:id_pengajuan,id_game,nama_turnamen,poster,tipe_turnamen,jadwal_main',
                    'turnamen.pengajuan.game:id_game,nama_game',
                    'squad:id_squad,nama_squad,logo_squad',
                ])
                ->latest('tanggal_daftar')
                ->limit(self::BATAS_HOME)
                ->get(),
        ];
    }

    /**
     * SD: lihatKomunitasDiikuti(id_player).
     * Komunitas Aktif yang diikuti Player (keanggotaan Aktif), terbaru bergabung di atas.
     * Home memakai batas 5 (BATAS_HOME); halaman Komunitas Saya mengirim null (semua).
     */
    public static function lihatKomunitasDiikuti(int $idPlayer, ?int $batas = self::BATAS_HOME): array
    {
        // Revisi PB-19 (R18.08): komunitas Dihentikan tetap tampil di Komunitas Saya (tanpa batas),
        // supaya anggota bisa membuka halaman informasi penghentian. Home Player tetap komunitas Aktif saja.
        $query = Komunitas::query()
            ->when(
                $batas === null,
                fn ($q) => $q->whereIn('komunitas.status_komunitas', [Komunitas::STATUS_AKTIF, Komunitas::STATUS_DIHENTIKAN]),
                fn ($q) => $q->aktif()
            )
            ->join('anggota_komunitas as ak', 'ak.id_komunitas', '=', 'komunitas.id_komunitas')
            ->where('ak.id_player', $idPlayer)
            ->where('ak.status_anggota', AnggotaKomunitas::STATUS_AKTIF);

        $data = (clone $query)
            ->denganRingkasan()
            ->addSelect(['ak.role_komunitas', 'ak.tanggal_bergabung'])
            ->orderByDesc('ak.tanggal_bergabung')
            ->when($batas, fn ($q) => $q->limit($batas))
            ->get();

        return [
            'total' => $query->count(),
            'data' => $data,
        ];
    }

    /**
     * SD: lihatSquadSaya(id_player). Memakai Squad::getSquadByPlayer (PB-23).
     */
    public static function lihatSquadSaya(int $idPlayer): array
    {
        $squad = Squad::getSquadByPlayer($idPlayer);

        return [
            'total' => $squad->count(),
            // jumlah anggota aktif untuk 5 squad sekaligus (1 query)
            'data' => $squad->take(self::BATAS_HOME)->values()->loadCount('anggotaAktif'),
        ];
    }

    
    /**
     * PB-30 — SD Tandai Semua Dibaca: tandaiSemuaDibaca() : int
     * Player meneruskan ke User.tandaiSemuaNotifikasiDibaca().
     */
    public function tandaiSemuaDibaca(): int
    {
        return $this->user->tandaiSemuaNotifikasiDibaca();
    }

    // ==========================================
    // Revisi Asprak — Status Online / Terakhir dilihat di Chat
    // ==========================================

    /** Player dianggap online bila terakhir_aktif tidak lebih lama dari batas ini. */
    public const MENIT_ONLINE = 2;

    /** SD Kirim Pesan / Cari Player dan Kirim Pesan: getTerakhirAktif(id_player) : datetime */
    public static function getTerakhirAktif(int $idPlayer): ?\Illuminate\Support\Carbon
    {
        return static::whereKey($idPlayer)->first(['id_player', 'terakhir_aktif'])?->terakhir_aktif;
    }

    /** updateTerakhirAktif(id_player) : boolean — dipanggil middleware UpdateTerakhirAktif. */
    public static function updateTerakhirAktif(int $idPlayer): bool
    {
        // toBase(): updated_at profil tidak ikut berubah setiap menit
        return static::whereKey($idPlayer)->toBase()->update(['terakhir_aktif' => now()]) > 0;
    }
}