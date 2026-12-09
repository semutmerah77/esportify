<?php

namespace App\Models;

use App\Models\Player;
use App\Models\Admin;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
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

        $lamaHari = RiwayatSanksi::LAMA_SUSPEND_HARI[$tingkatSanksi];

        $user->forceFill([
            'status_akun' => self::STATUS_AKUN_SUSPEND,
            'suspend_berakhir' => $lamaHari === null ? null : now()->addDays($lamaHari),
        ])->save();

        $user->tokens()->delete();

        return $user;
    }

    /**
     * Cek masa suspend saat login dan di middleware auth (TSK-129, tanpa scheduler).
     * Suspend 7/30 hari yang sudah lewat → akun otomatis Aktif kembali.
     * Mengembalikan true jika akun masih dalam masa suspend.
     */
    public function cekMasaSuspend(): bool
    {
        if ($this->status_akun !== self::STATUS_AKUN_SUSPEND) {
            return false;
        }

        if ($this->suspend_berakhir !== null && now()->gte($this->suspend_berakhir)) {
            $this->forceFill([
                'status_akun' => self::STATUS_AKUN_AKTIF,
                'suspend_berakhir' => null,
            ])->save();

            return false;
        }

        return true;
    }

    /**
     * Informasi untuk halaman informasi suspend (TSK-133): sanksi suspend terakhir.
     */
    public function infoSuspend(): array
    {
        $sanksi = $this->riwayatSanksi()
            ->whereIn('tingkat_sanksi', array_keys(RiwayatSanksi::LAMA_SUSPEND_HARI))
            ->orderByDesc('tanggal_mulai')
            ->orderByDesc('id_riwayat_sanksi')
            ->first();

        return [
            'id_riwayat_sanksi' => $sanksi?->id_riwayat_sanksi,
            'tingkat_sanksi' => $sanksi?->tingkat_sanksi,
            'alasan' => $sanksi?->alasan,
            'tanggal_mulai' => $sanksi?->tanggal_mulai?->toDateTimeString(),
            'tanggal_berakhir' => $this->suspend_berakhir?->toDateTimeString(),
            'selamanya' => $this->suspend_berakhir === null,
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