<?php

namespace App\Models;

use DateTimeInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Hash;

/**
 * Fase 3 PB-16 — Kode Reset Password / Lupa Password dengan Kode OTP (US58; R19.05–R19.08).
 * SD Lupa Password (KodeResetPasswordModel).
 * Hanya satu kode Aktif per user; kode disimpan dalam bentuk hash (dibandingkan dengan Hash::check).
 */
class KodeResetPassword extends Model
{
    protected $table = 'kode_reset_password';

    protected $primaryKey = 'id_kode_reset';

    public const STATUS_AKTIF = 'Aktif';
    public const STATUS_HANGUS = 'Hangus';
    public const STATUS_DIGUNAKAN = 'Digunakan';

    /** R19.05, R19.06 */
    public const PANJANG_KODE = 6;
    public const MENIT_BERLAKU = 3;
    public const MAKS_PERCOBAAN = 5;
    public const DETIK_KIRIM_ULANG = 60;

    protected $fillable = [
        'id_user',
        'kode_hash',
        'kedaluwarsa',
        'jumlah_percobaan',
        'status',
    ];

    protected $hidden = [
        'kode_hash',
    ];

    protected $casts = [
        'kedaluwarsa' => 'datetime',
        'jumlah_percobaan' => 'integer',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class, 'id_user', 'id_user');
    }

    /**
     * SD Lupa Password: buatKode(id_user) : string.
     * Kode Aktif sebelumnya menjadi Hangus, lalu dibuat kode 6 angka acak yang disimpan dalam bentuk hash
     * dengan kedaluwarsa sekarang + MENIT_BERLAKU. Mengembalikan kode asli untuk dikirim ke email.
     */
    public static function buatKode(int $idUser): string
    {
        // UPDATE kode_reset_password SET status = 'Hangus' WHERE id_user = id_user AND status = 'Aktif'
        static::where('id_user', $idUser)
            ->where('status', self::STATUS_AKTIF)
            ->update(['status' => self::STATUS_HANGUS]);

        $kode = str_pad((string) random_int(0, 999999), self::PANJANG_KODE, '0', STR_PAD_LEFT);

        static::create([
            'id_user' => $idUser,
            'kode_hash' => Hash::make($kode),
            'kedaluwarsa' => now()->addMinutes(self::MENIT_BERLAKU),
            'jumlah_percobaan' => 0,
            'status' => self::STATUS_AKTIF,
        ]);

        return $kode;
    }

    /**
     * SD Lupa Password: getKodeAktif(email) : KodeResetPassword.
     * Kode terbaru berstatus Aktif milik user dengan email tersebut, atau null.
     */
    public static function getKodeAktif(string $email): ?self
    {
        return static::select('kode_reset_password.*')
            ->join('users', 'users.id_user', '=', 'kode_reset_password.id_user')
            ->where('users.email', $email)
            ->where('kode_reset_password.status', self::STATUS_AKTIF)
            ->orderByDesc('kode_reset_password.created_at')
            ->orderByDesc('kode_reset_password.id_kode_reset')
            ->first();
    }

    /**
     * SD Lupa Password: tambahPercobaan() : int.
     * jumlah_percobaan + 1; jika mencapai 5, kode menjadi Hangus (R19.06).
     */
    public function tambahPercobaan(): int
    {
        $jumlah = $this->jumlah_percobaan + 1;

        $this->update([
            'jumlah_percobaan' => $jumlah,
            'status' => $jumlah >= self::MAKS_PERCOBAAN ? self::STATUS_HANGUS : $this->status,
        ]);

        return $jumlah;
    }

    /** SD Lupa Password: tandaiDigunakan() : boolean — kode sekali pakai (R19.06). */
    public function tandaiDigunakan(): bool
    {
        return $this->update(['status' => self::STATUS_DIGUNAKAN]);
    }

    /** Kode sudah lewat masa berlaku (MENIT_BERLAKU). */
    public function sudahKedaluwarsa(): bool
    {
        return now()->gte($this->kedaluwarsa);
    }

    protected function serializeDate(DateTimeInterface $date): string
    {
        return $date->format('Y-m-d H:i:s');
    }
}