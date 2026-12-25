<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;

/**
 * Fase 3 — Anggota Komunitas (R11.07, R12.02, R12.05–R12.08, R13.02–R13.06).
 * PB-01–PB-03: cekKeanggotaan, getAdminKomunitas.
 * PB-04: pernahDikeluarkan, gabung, keluar, adminTerakhir, angkatAdminPengganti, jumlahAdmin, getDaftarAnggota,
 *        perbaruiTerakhirDilihat (R12.10).
 * PB-06: turunkanAdmin (R13.07).
 */
class AnggotaKomunitas extends Model
{
    protected $table = 'anggota_komunitas';

    protected $primaryKey = 'id_anggota_komunitas';

    public const ROLE_ADMIN = 'Admin';
    public const ROLE_ANGGOTA = 'Anggota';

    public const STATUS_AKTIF = 'Aktif';
    public const STATUS_KELUAR = 'Keluar';
    public const STATUS_DIKELUARKAN = 'Dikeluarkan';

    /** R13.02 */
    public const MAKS_ADMIN = 5;

    /** R12.08: daftar anggota per halaman. */
    public const PER_HALAMAN = 20;

    protected $fillable = [
        'id_komunitas',
        'id_player',
        'role_komunitas',
        'status_anggota',
        'tanggal_bergabung',
        'tanggal_keluar',
        'terakhir_dilihat',
    ];

    protected $casts = [
        'tanggal_bergabung' => 'datetime',
        'tanggal_keluar' => 'datetime',
        'terakhir_dilihat' => 'datetime',
    ];

    public function komunitas(): BelongsTo
    {
        return $this->belongsTo(Komunitas::class, 'id_komunitas', 'id_komunitas');
    }

    public function player(): BelongsTo
    {
        return $this->belongsTo(Player::class, 'id_player', 'id_player');
    }

    /**
     * SD: cekKeanggotaan(id_komunitas, id_player).
     * Mengembalikan baris keanggotaan Player di komunitas (status apa pun), atau null jika belum pernah bergabung.
     * Pemanggil memeriksa status_anggota (Aktif / Keluar / Dikeluarkan).
     */
    public static function cekKeanggotaan(int $idKomunitas, int $idPlayer): ?self
    {
        return static::where('id_komunitas', $idKomunitas)
            ->where('id_player', $idPlayer)
            ->first();
    }

    /** SD: getAdminKomunitas(id_komunitas) — Admin Komunitas aktif beserta avatar & username (R12.01). */
    public static function getAdminKomunitas(int $idKomunitas): Collection
    {
        return static::with('player.user:id_user,username')
            ->where('id_komunitas', $idKomunitas)
            ->where('role_komunitas', self::ROLE_ADMIN)
            ->where('status_anggota', self::STATUS_AKTIF)
            ->orderBy('tanggal_bergabung')
            ->get();
    }

    /**
     * SD Bergabung: pernahDikeluarkan(id_komunitas, id_player) — R13.06.
     * Player yang pernah dikeluarkan Admin Komunitas tidak bisa bergabung kembali.
     */
    public static function pernahDikeluarkan(int $idKomunitas, int $idPlayer): bool
    {
        return static::where('id_komunitas', $idKomunitas)
            ->where('id_player', $idPlayer)
            ->where('status_anggota', self::STATUS_DIKELUARKAN)
            ->exists();
    }

    /**
     * SD Bergabung: gabung(id_komunitas, id_player) — R12.05.
     * Bergabung langsung tanpa persetujuan, role Anggota.
     * Jika sebelumnya pernah Keluar, baris lama diaktifkan kembali (unik id_komunitas + id_player).
     */
    public static function gabung(int $idKomunitas, int $idPlayer): self
    {
        $anggota = static::firstOrNew([
            'id_komunitas' => $idKomunitas,
            'id_player' => $idPlayer,
        ]);

        $anggota->fill([
            'role_komunitas' => self::ROLE_ANGGOTA,
            'status_anggota' => self::STATUS_AKTIF,
            'tanggal_bergabung' => now(),
            'tanggal_keluar' => null,
            // R12.10: bergabung (lagi) → posting baru dihitung sejak tanggal_bergabung
            'terakhir_dilihat' => null,
        ])->save();

        return $anggota;
    }

    /** SD Keluar: keluar() — status_anggota = 'Keluar', tanggal_keluar diisi (R12.07). */
    public function keluar(): void
    {
        $this->update([
            'status_anggota' => self::STATUS_KELUAR,
            'tanggal_keluar' => now(),
        ]);
    }

    /** jumlahAdmin(id_komunitas) — Admin Komunitas aktif (R13.02). */
    public static function jumlahAdmin(int $idKomunitas): int
    {
        return static::where('id_komunitas', $idKomunitas)
            ->where('role_komunitas', self::ROLE_ADMIN)
            ->where('status_anggota', self::STATUS_AKTIF)
            ->count();
    }

    /** SD Keluar: adminTerakhir(id_komunitas, id_player) — Player adalah satu-satunya Admin Komunitas aktif (R13.04). */
    public static function adminTerakhir(int $idKomunitas, int $idPlayer): bool
    {
        $anggota = static::cekKeanggotaan($idKomunitas, $idPlayer);

        return $anggota
            && $anggota->status_anggota === self::STATUS_AKTIF
            && $anggota->role_komunitas === self::ROLE_ADMIN
            && static::jumlahAdmin($idKomunitas) === 1;
    }

    /**
     * SD Keluar: angkatAdminPengganti(id_komunitas, id_player) — R13.04 (dipakai juga R13.05).
     * Memilih anggota aktif lain yang paling lama bergabung; jika tanggal bergabung sama,
     * dipilih yang tercatat lebih dulu (id_anggota_komunitas terkecil).
     * Mengembalikan anggota yang diangkat, atau null jika tidak ada anggota lain.
     */
    public static function angkatAdminPengganti(int $idKomunitas, int $idPlayer): ?self
    {
        // SD: ORDER BY tanggal_bergabung ASC, id_anggota_komunitas ASC LIMIT 1
        $pengganti = static::where('id_komunitas', $idKomunitas)
            ->where('id_player', '!=', $idPlayer)
            ->where('status_anggota', self::STATUS_AKTIF)
            ->orderBy('tanggal_bergabung')
            ->orderBy('id_anggota_komunitas')
            ->lockForUpdate()
            ->first();

        if (!$pengganti) {
            return null;
        }

        $pengganti->update(['role_komunitas' => self::ROLE_ADMIN]);

        return $pengganti;
    }

    /**
     * getDaftarAnggota(id_komunitas, keyword) — R12.08 (dipakai SD Jadikan Admin & Mengeluarkan Anggota).
     * Anggota aktif; Admin Komunitas di atas, lalu yang paling lama bergabung. Cari berdasarkan username.
     */
    public static function getDaftarAnggota(int $idKomunitas, ?string $keyword = null): LengthAwarePaginator
    {
        return static::query()
            ->join('players as p', 'p.id_player', '=', 'anggota_komunitas.id_player')
            ->join('users as u', 'u.id_user', '=', 'p.id_user')
            ->where('anggota_komunitas.id_komunitas', $idKomunitas)
            ->where('anggota_komunitas.status_anggota', self::STATUS_AKTIF)
            ->when($keyword !== null && $keyword !== '', fn ($q) => $q->where(
                'u.username',
                'like',
                '%' . addcslashes($keyword, '%_\\') . '%'
            ))
            ->select([
                'anggota_komunitas.id_anggota_komunitas',
                'anggota_komunitas.id_player',
                'u.username',
                'p.avatar',
                'anggota_komunitas.role_komunitas',
                'anggota_komunitas.tanggal_bergabung',
            ])
            ->orderByRaw('CASE WHEN anggota_komunitas.role_komunitas = ? THEN 0 ELSE 1 END', [self::ROLE_ADMIN])
            ->orderBy('anggota_komunitas.tanggal_bergabung')
            ->orderBy('anggota_komunitas.id_anggota_komunitas')
            ->paginate(self::PER_HALAMAN);
    }

    /** SD PB-06: isAdmin(id_komunitas, id_player) — Player adalah Admin Komunitas aktif (R13.01). */
    public static function isAdmin(int $idKomunitas, int $idPlayer): bool
    {
        return static::where('id_komunitas', $idKomunitas)
            ->where('id_player', $idPlayer)
            ->where('role_komunitas', self::ROLE_ADMIN)
            ->where('status_anggota', self::STATUS_AKTIF)
            ->exists();
    }

    /** SD Jadikan Admin: jadikanAdmin() — role_komunitas = 'Admin' (R13.02). */
    public function jadikanAdmin(): void
    {
        $this->update(['role_komunitas' => self::ROLE_ADMIN]);
    }

    /** SD Turunkan Admin: turunkanAdmin() — role_komunitas kembali 'Anggota', tanpa notifikasi (R13.07). */
    public function turunkanAdmin(): void
    {
        $this->update(['role_komunitas' => self::ROLE_ANGGOTA]);
    }

    /**
     * SD Beranda Komunitas: perbaruiTerakhirDilihat(id_komunitas, id_player) — R12.10.
     * Dipanggil saat anggota membuka beranda (halaman 1); badge posting baru di Komunitas Saya hilang.
     */
    public static function perbaruiTerakhirDilihat(int $idKomunitas, int $idPlayer): void
    {
        static::where('id_komunitas', $idKomunitas)
            ->where('id_player', $idPlayer)
            ->where('status_anggota', self::STATUS_AKTIF)
            ->update(['terakhir_dilihat' => now()]);
    }

    /** SD Mengeluarkan Anggota: keluarkan() — status Dikeluarkan, tanggal_keluar diisi (R13.01, R13.03, R13.06). */
    public function keluarkan(): void
    {
        $this->update([
            'status_anggota' => self::STATUS_DIKELUARKAN,
            'tanggal_keluar' => now(),
        ]);
    }

    /**
     * SD Mention: cariAnggotaByUsername(id_komunitas, username) — R14.08.
     * Anggota aktif dengan username tersebut (tanpa membedakan huruf besar/kecil), atau null.
     */
    public static function cariAnggotaByUsername(int $idKomunitas, string $username): ?self
    {
        return static::query()
            ->join('players as p', 'p.id_player', '=', 'anggota_komunitas.id_player')
            ->join('users as u', 'u.id_user', '=', 'p.id_user')
            ->where('anggota_komunitas.id_komunitas', $idKomunitas)
            ->where('anggota_komunitas.status_anggota', self::STATUS_AKTIF)
            ->whereRaw('LOWER(u.username) = ?', [mb_strtolower($username)])
            ->select(['anggota_komunitas.*', 'u.username', 'u.id_user', 'p.avatar'])
            ->first();
    }

    /**
     * SD Mention: filterAnggotaTag(id_komunitas, daftarUsername) — R14.08, R16.02.
     * Dari daftar username, ambil yang merupakan anggota aktif komunitas (1 query).
     */
    public static function filterAnggotaTag(int $idKomunitas, array $daftarUsername): Collection
    {
        $daftarUsername = array_values(array_unique(array_map('mb_strtolower', $daftarUsername)));
        if (!$daftarUsername) {
            return new Collection();
        }

        return static::query()
            ->join('players as p', 'p.id_player', '=', 'anggota_komunitas.id_player')
            ->join('users as u', 'u.id_user', '=', 'p.id_user')
            ->where('anggota_komunitas.id_komunitas', $idKomunitas)
            ->where('anggota_komunitas.status_anggota', self::STATUS_AKTIF)
            ->whereIn(DB::raw('LOWER(u.username)'), $daftarUsername)
            ->select(['anggota_komunitas.id_player', 'u.username', 'u.id_user'])
            ->get();
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}