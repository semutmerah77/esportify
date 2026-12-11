<?php

namespace App\Rules;

use Closure;
use Illuminate\Contracts\Validation\ValidationRule;

/**
 * Revisi Asprak — aturan password kuat untuk Registrasi dan Lupa Password (satu aturan bersama).
 * Minimal 8 karakter, mengandung huruf kapital (posisi bebas), angka, dan simbol,
 * serta konfirmasi password harus sama. Akun lama dengan password lemah tetap bisa login
 * (aturan hanya dipakai saat password dibuat atau diganti).
 */
class PasswordKuat implements ValidationRule
{
    public const PESAN = 'Password minimal 8 karakter, mengandung huruf kapital, angka, dan simbol, serta konfirmasi password harus sama';

    public const MIN_KARAKTER = 8;

    public function __construct(private ?string $konfirmasi)
    {
    }

    /** Dipakai langsung oleh validasiPasswordBaru (Lupa Password) dan lewat Validator (Registrasi). */
    public static function memenuhi(string $password, ?string $konfirmasi): bool
    {
        return mb_strlen($password) >= self::MIN_KARAKTER
            && preg_match('/[A-Z]/', $password) === 1
            && preg_match('/[0-9]/', $password) === 1
            && preg_match('/[^A-Za-z0-9]/', $password) === 1
            && $konfirmasi !== null
            && $password === $konfirmasi;
    }

    public function validate(string $attribute, mixed $value, Closure $fail): void
    {
        if (!is_string($value) || !self::memenuhi($value, $this->konfirmasi)) {
            $fail(self::PESAN);
        }
    }
}