<?php

namespace App\Models;

use App\Models\Player;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Role;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Laravel\Sanctum\HasApiTokens;
use Spatie\Permission\Traits\HasRoles;

class User extends Authenticatable
{
    use HasApiTokens, HasFactory, Notifiable, HasRoles;

    protected $table = 'users';

    protected $primaryKey = 'id_user';

    public $incrementing = true;

    protected $keyType = 'int';

    protected $fillable = [
        'username',
        'email',
        'password',
        'status',
        'status_akun',
        'suspend_berakhir',
        'terakhir_login',
    ];

    // ==========================================
    // Fase 3 PB-12 — status akun dari sanksi (R17.11, R17.12)
    // Kolom status ('aktif','nonaktif') Fase 1 tetap dipakai Kelola User.
    // ==========================================

    public const STATUS_AKUN_AKTIF = 'Aktif';
    public const STATUS_AKUN_SUSPEND = 'Suspend';

    protected $hidden = [
        'password',
    ];

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'terakhir_login' => 'datetime',
            'suspend_berakhir' => 'datetime',
        ];
    }

    /**
     * Relasi ke profil Player.
     */
    public function player(): HasOne
    {
        return $this->hasOne(
            Player::class,
            'id_user',
            'id_user'
        );
    }

    /**
     * Relasi ke profil Admin.
     */
    public function admin(): HasOne
    {
        return $this->hasOne(
            Admin::class,
            'id_user',
            'id_user'
        );
    }
    
    /** Fase 3 PB-12: riwayat sanksi akun (R17.09). */
    public function riwayatSanksi(): HasMany
    {
        return $this->hasMany(RiwayatSanksi::class, 'id_user', 'id_user');
    }

    /**
     * SD Tinjau Laporan Komunitas/Turnamen/Akun: suspend(id_user, tingkat_sanksi) — R17.04, R17.05, R17.11.
     * status_akun = 'Suspend', suspend_berakhir = sekarang + 7 hari / + 30 hari / NULL (selamanya).
     * Seluruh token login dicabut, sehingga sesi yang sedang aktif langsung berakhir.
     * Jabatan Admin Komunitas dan Squad yang dipimpin tidak diubah.
     */
    public static function suspend(int $idUser, string $tingkatSanksi): ?self
    {
        $user = static::find($idUser);
        if (!$user || !RiwayatSanksi::isSuspend($tingkatSanksi)) {
            return null;
        }

        $lamaMenit = RiwayatSanksi::menitLamaSuspend($tingkatSanksi);

        $user->forceFill([
            'status_akun' => self::STATUS_AKUN_SUSPEND,
            'suspend_berakhir' => $lamaMenit === null ? null : now()->addMinutes($lamaMenit),
        ])->save();

        $user->tokens()->delete();

        return $user;
    }

    /**
     * SD Ajukan Banding / Lanjutan: cekSuspend(id_user) — dipakai saat login dan di middleware auth (R17.12).
     * Suspend 7/30 hari yang sudah lewat → akun otomatis Aktif kembali (tanpa scheduler).
     * Mengembalikan true jika akun masih dalam masa suspend.
     * (Menggantikan cekMasaSuspend() dari PB-12 agar tidak ada method dobel.)
     */
    public static function cekSuspend(int $idUser): bool
    {
        $user = static::find($idUser, ['id_user', 'status_akun', 'suspend_berakhir']);
        if (!$user || $user->status_akun !== self::STATUS_AKUN_SUSPEND) {
            return false;
        }

        if ($user->suspend_berakhir !== null && now()->gte($user->suspend_berakhir)) {
            static::unsuspend($idUser);

            return false;
        }

        return true;
    }

    /** SD Tinjau Banding: unsuspend(id_user) — status_akun = 'Aktif', suspend_berakhir = NULL. */
    public static function unsuspend(int $idUser): bool
    {
        return static::whereKey($idUser)->update([
            'status_akun' => self::STATUS_AKUN_AKTIF,
            'suspend_berakhir' => null,
        ]) > 0;
    }

    /**
     * SD Registrasi: register(data) — dalam satu transaction:
     * INSERT users (status 'aktif', status_akun 'Aktif') → role Player → INSERT players → COMMIT
     * (ROLLBACK otomatis bila salah satu langkah gagal). Password di-hash oleh cast 'hashed'.
     */
    public static function register(array $data): self
    {
        return DB::transaction(function () use ($data) {
            $user = static::create([
                'username' => $data['username'],
                'email' => $data['email'],
                'password' => $data['password'],
                'status' => 'aktif',
                'status_akun' => self::STATUS_AKUN_AKTIF,
            ]);

            $user->assignRole(Role::findByName('player', 'web'));

            $user->player()->create([
                'avatar' => null,
                'bio' => null,
                'jenis_kelamin' => null,
            ]);

            return $user;
        });
    }

    /**
     * SD Lupa Password: ubahPassword(id_user, password_baru) — R19.07.
     * Simpan hash password baru, lalu seluruh token login dicabut sehingga semua perangkat keluar
     * (DELETE personal_access_tokens). Dipanggil di dalam transaction resetPassword.
     */
    public static function ubahPassword(int $idUser, string $passwordBaru): bool
    {
        $user = static::find($idUser);
        if (!$user) {
            return false;
        }

        // UPDATE users SET password = hash(password_baru) — di-hash oleh cast 'hashed'
        $user->forceFill(['password' => $passwordBaru])->save();
        $user->tokens()->delete();

        return true;
    }

    /**
     * Informasi untuk halaman informasi suspend (R17.13): sanksi Suspend aktif (getSanksiAktif)
     * beserta status banding (getBandingBySanksi). boleh_banding = belum pernah mengajukan banding AKUN
     * untuk sanksi ini (Revisi UAT: hanya tabel banding yang dicek, banding turnamen yang ditolak
     * tidak menghalangi banding akun) + daftar turnamen yang dihentikan (getTurnamenDihentikanByPenyelenggara).
     */
    public function infoSuspend(): array
    {
        // SD: getSanksiAktif(id_user) → getBandingBySanksi(id_riwayat_sanksi)
        $sanksi = RiwayatSanksi::getSanksiAktif($this->id_user);
        $banding = $sanksi ? Banding::getBandingBySanksi($sanksi->id_riwayat_sanksi) : null;
        // Revisi PB-18: alasan penolakan banding turnamen tetap ditampilkan (informasi saja)
        $bandingTurnamen = $sanksi?->bandingTurnamen;

        return [
            'id_riwayat_sanksi' => $sanksi?->id_riwayat_sanksi,
            'tingkat_sanksi' => $sanksi?->tingkat_sanksi,
            'alasan' => $sanksi?->alasan,
            'tanggal_mulai' => $sanksi?->tanggal_mulai?->toDateTimeString(),
            'tanggal_berakhir' => $this->suspend_berakhir?->toDateTimeString(),
            'selamanya' => $this->suspend_berakhir === null,
            // null → tampilkan tombol Ajukan Banding; Menunggu / Ditolak → tanpa tombol
            'banding' => $banding?->formatStatus(),
            'banding_turnamen' => $bandingTurnamen?->formatStatus(),
            // Revisi UAT: hanya banding akun yang dicek (Banding::getBandingBySanksi)
            'boleh_banding' => $sanksi !== null && $banding === null,
            // Revisi UAT — SD Ajukan Banding Akun: getTurnamenDihentikanByPenyelenggara(id_user), [] jika tidak ada
            'turnamen_dihentikan' => Turnamen::getTurnamenDihentikanByPenyelenggara($this->id_user),
        ];
    }

    /** Token khusus banding: hanya untuk POST /banding/{id_riwayat_sanksi}, kedaluwarsa otomatis. */
    public const NAMA_TOKEN_BANDING = 'token-banding';
    public const MENIT_TOKEN_BANDING = 30;

    /** Buat token khusus banding (token banding lama milik akun ini dicabut). */
    public function buatTokenBanding(): array
    {
        $this->tokens()->where('name', self::NAMA_TOKEN_BANDING)->delete();
        $berakhir = now()->addMinutes(self::MENIT_TOKEN_BANDING);

        return [
            'token_banding' => $this->createToken(self::NAMA_TOKEN_BANDING, ['banding'], $berakhir)->plainTextToken,
            'token_banding_berakhir' => $berakhir->toDateTimeString(),
        ];
    }

    // ==========================================
    // PB-30 — SD Melihat dan Membuka Notifikasi / Tandai Semua Dibaca
    // R10.01: notifikasi hanya untuk Player (termasuk Leader & Penyelenggara).
    // ==========================================

    /**
     * Notifikasi milik user memakai model App\Models\Notification
     * (menggantikan bawaan DatabaseNotification dari trait Notifiable).
     */
    public function notifications()
    {
        return $this->morphMany(Notification::class, 'notifiable')->latest();
    }

    /** SD: hitungNotifikasiBelumDibaca() : int — untuk titik biru (30 hari terakhir). */
    public function hitungNotifikasiBelumDibaca(): int
    {
        return $this->notifications()->masihBerlaku()->unread()->count();
    }

    /** SD: lihatDaftarNotifikasi() — 30 hari terakhir, terbaru lebih dulu. */
    public function lihatDaftarNotifikasi(int $perHalaman = 20)
    {
        return $this->notifications()
            ->masihBerlaku()
            ->orderByDesc('id') // urutan tetap untuk notifikasi dengan waktu sama
            ->simplePaginate($perHalaman);
    }

    /**
     * SD: tandaiNotifikasiDibaca(id) → Notification.markAsRead().
     * Mengembalikan null kalau notifikasi bukan milik user / sudah lebih dari 30 hari.
     */
    public function tandaiNotifikasiDibaca(string $id): ?Notification
    {
        $notifikasi = $this->notifications()->masihBerlaku()->whereKey($id)->first();

        $notifikasi?->markAsRead();

        return $notifikasi;
    }

    /** SD: tandaiSemuaNotifikasiDibaca() : int — jumlah notifikasi yang ditandai. */
    public function tandaiSemuaNotifikasiDibaca(): int
    {
        return $this->notifications()
            ->masihBerlaku()
            ->unread()
            ->update(['read_at' => now(), 'updated_at' => now()]);
    }
}
?>