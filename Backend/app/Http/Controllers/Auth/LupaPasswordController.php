<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Mail\KodeResetPasswordMail;
use App\Models\KodeResetPassword;
use App\Models\User;
use App\Rules\PasswordKuat;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\RateLimiter;

/**
 * Fase 3 PB-16 — Lupa Password dengan Kode OTP (US58; R19.05–R19.08).
 * SD Lupa Password (LupaPasswordController). Endpoint publik (tanpa login).
 * - Respons permintaan kode selalu sama, terdaftar atau tidak (R19.05).
 * - Kirim ulang dibatasi 60 detik per email yang diminta, terdaftar atau tidak (R19.06).
 * - Verifikasi dan reset tidak membedakan email tidak terdaftar dengan kode salah: "Kode OTP tidak valid".
 * - Proses login tidak berubah (R19.08).
 * - Respons kode tidak valid membawa sisa_percobaan & kode_hangus (permintaan FE). Nilainya dihitung dari
 *   penghitung per email yang dimulai saat kode diminta (terdaftar maupun tidak), sehingga perilakunya sama
 *   untuk email tidak terdaftar dan tidak membocorkan keberadaan akun.
 */
class LupaPasswordController extends Controller
{
    private const PESAN_KODE_TERKIRIM = 'Jika email terdaftar, kode verifikasi telah dikirim';
    private const PESAN_KODE_TIDAK_VALID = 'Kode OTP tidak valid';
    private const PESAN_PASSWORD_TIDAK_VALID = PasswordKuat::PESAN;

    /**
     * POST /lupa-password/kirim-kode     body: { email }
     * Class User: mintaKodeResetPassword(email) : boolean — dipakai juga untuk Kirim Ulang.
     */
    #[BodyParameter('email', description: 'Email akun yang lupa password.', required: true, type: 'string', example: 'player@mail.com')]
    public function mintaKodeResetPassword(Request $request)
    {
        $email = $this->email($request);
        if ($email === null) {
            return response()->json([
                'success' => false,
                'message' => 'Format email tidak valid.',
                'errors' => ['email' => ['Format email tidak valid.']],
            ], 422);
        }

        // Jeda kirim ulang 60 detik per email yang diminta (terdaftar maupun tidak) — catatan SD
        $kunciJeda = 'lupa-password:' . hash('sha256', $email);
        if (RateLimiter::tooManyAttempts($kunciJeda, 1)) {
            $sisaDetik = RateLimiter::availableIn($kunciJeda);

            return response()->json([
                'success' => false,
                'message' => "Tunggu {$sisaDetik} detik sebelum meminta kode baru.",
                'data' => ['sisa_detik' => $sisaDetik],
            ], 429)->header('Retry-After', (string) $sisaDetik);
        }
        RateLimiter::hit($kunciJeda, KodeResetPassword::DETIK_KIRIM_ULANG);

        // Penghitung percobaan per email (terdaftar maupun tidak), berlaku selama masa kode (MENIT_BERLAKU)
        $berakhir = now()->addMinutes(KodeResetPassword::MENIT_BERLAKU);
        Cache::put($this->kunciPercobaan($email), ['percobaan' => 0, 'berakhir' => $berakhir->timestamp], $berakhir);

        // SD: where(email = email)->first()
        $user = User::where('email', $email)->first();

        // SD: opt [Email terdaftar di ESPORTIFY] buatKode(id_user) → kirimKodeOTP(email, kodeOTP)
        if ($user) {
            $kodeOTP = KodeResetPassword::buatKode($user->id_user);
            try {
                Mail::to($user->email)->send(new KodeResetPasswordMail($kodeOTP));
            } catch (\Throwable $e) {
                // Respons tetap sama agar keberadaan akun tidak terungkap; kegagalan dicatat di log
                Log::error('Gagal mengirim email kode reset password.', ['id_user' => $user->id_user, 'error' => $e->getMessage()]);
            }
        }

        // SD: tampilkanFormKodeOTP("Jika email terdaftar, kode verifikasi telah dikirim")
        return response()->json([
            'success' => true,
            'message' => self::PESAN_KODE_TERKIRIM,
            'data' => [
                'jeda_kirim_ulang_detik' => KodeResetPassword::DETIK_KIRIM_ULANG,
                'berlaku_menit' => KodeResetPassword::MENIT_BERLAKU,
            ],
        ]);
    }

    /**
     * POST /lupa-password/verifikasi-kode     body: { email, kode }
     * Class User: verifikasiKodeReset(email, kode) : boolean — dipanggil otomatis setelah 6 digit terisi.
     */
    #[BodyParameter('email', description: 'Email akun yang lupa password.', required: true, type: 'string', example: 'player@mail.com')]
    #[BodyParameter('kode', description: 'Kode OTP 6 digit dari email.', required: true, type: 'string', example: '123456')]
    public function verifikasiKodeReset(Request $request)
    {
        $email = $this->email($request);
        $kode = (string) $request->input('kode', '');

        // SD: getKodeAktif(email) → validasiKode(kodeAktif, kode)
        $kodeAktif = $email !== null ? KodeResetPassword::getKodeAktif($email) : null;
        if (!$this->validasiKode($kodeAktif, $kode)) {
            return $this->kodeTidakValid($kodeAktif, $email);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kode OTP valid.',
        ]);
    }

    /**
     * POST /lupa-password/reset     body: { email, kode, password_baru, konfirmasi_password }
     * Class User: resetPassword(email, kode, password_baru, konfirmasi_password) : boolean.
     * Kode diperiksa ulang sebelum password disimpan; ubahPassword (termasuk mencabut semua token login)
     * dan tandaiDigunakan dalam satu transaction. Password lama tetap berlaku sampai tersimpan (R19.07).
     */
    #[BodyParameter('email', description: 'Email akun yang lupa password.', required: true, type: 'string', example: 'player@mail.com')]
    #[BodyParameter('kode', description: 'Kode OTP 6 digit dari email.', required: true, type: 'string', example: '123456')]
    #[BodyParameter('password_baru', description: 'Minimal 8 karakter, mengandung huruf kapital, angka, dan simbol (aturan PasswordKuat).', required: true, type: 'string', example: 'Rahasia1!')]
    #[BodyParameter('konfirmasi_password', description: 'Harus sama dengan password_baru.', required: true, type: 'string', example: 'Rahasia1!')]
    public function resetPassword(Request $request)
    {
        $passwordBaru = (string) $request->input('password_baru', '');
        $konfirmasiPassword = (string) $request->input('konfirmasi_password', '');

        // SD: validasiPasswordBaru(password_baru, konfirmasi_password)
        if (!$this->validasiPasswordBaru($passwordBaru, $konfirmasiPassword)) {
            return response()->json([
                'success' => false,
                'message' => self::PESAN_PASSWORD_TIDAK_VALID,
                'errors' => ['password_baru' => [self::PESAN_PASSWORD_TIDAK_VALID]],
            ], 422);
        }

        $email = $this->email($request);
        $kode = (string) $request->input('kode', '');

        $hasil = DB::transaction(function () use ($email, $kode, $passwordBaru) {
            // Kode diperiksa ulang (masih Aktif dan belum kedaluwarsa)
            $kodeAktif = $email !== null ? KodeResetPassword::getKodeAktif($email) : null;
            if ($kodeAktif) {
                $kodeAktif = KodeResetPassword::lockForUpdate()->find($kodeAktif->id_kode_reset);
            }
            if (!$this->validasiKode($kodeAktif, $kode)) {
                return $kodeAktif;
            }

            // SD: ubahPassword(id_user, password_baru) → tandaiDigunakan()
            User::ubahPassword($kodeAktif->id_user, $passwordBaru);
            $kodeAktif->tandaiDigunakan();

            return true;
        });

        if ($hasil !== true) {
            return $this->kodeTidakValid($hasil, $email);
        }

        // SD: tampilkanFormLogin("Password berhasil diubah")
        return response()->json([
            'success' => true,
            'message' => 'Password berhasil diubah',
        ]);
    }

    /**
     * SD: validasiKode(kodeAktif, kode) — kode Aktif ada, belum kedaluwarsa, dan cocok (Hash::check).
     */
    private function validasiKode(?KodeResetPassword $kodeAktif, string $kode): bool
    {
        return $kodeAktif !== null
            && $kodeAktif->status === KodeResetPassword::STATUS_AKTIF
            && !$kodeAktif->sudahKedaluwarsa()
            && preg_match('/^\d{' . KodeResetPassword::PANJANG_KODE . '}$/', $kode) === 1
            && Hash::check($kode, $kodeAktif->kode_hash);
    }

    /**
     * SD: validasiPasswordBaru(password_baru, konfirmasi_password) — aturan bersama dengan Registrasi (Revisi Asprak):
     * min 8 karakter, huruf kapital, angka, simbol, dan konfirmasi sama.
     */
    private function validasiPasswordBaru(string $passwordBaru, string $konfirmasiPassword): bool
    {
        return PasswordKuat::memenuhi($passwordBaru, $konfirmasiPassword);
    }

    /**
     * SD: alt [Kode tidak ada, salah, atau sudah kedaluwarsa] → opt [Kode aktif ada tetapi salah] tambahPercobaan().
     * Respons selalu "Kode OTP tidak valid" (tidak membedakan email tidak terdaftar), ditambah
     * sisa_percobaan dan kode_hangus untuk tampilan "Kode salah. Sisa percobaan N kali." (permintaan FE).
     */
    private function kodeTidakValid(?KodeResetPassword $kodeAktif, ?string $email)
    {
        $kodeMasihBerlaku = $kodeAktif
            && $kodeAktif->status === KodeResetPassword::STATUS_AKTIF
            && !$kodeAktif->sudahKedaluwarsa();

        // Penghitung per email: dimulai saat kode diminta; hilang setelah MENIT_BERLAKU (= kode kedaluwarsa)
        $kunci = $email !== null ? $this->kunciPercobaan($email) : null;
        $penghitung = $kunci !== null ? Cache::get($kunci) : null;
        $percobaan = $penghitung['percobaan'] ?? null;

        if ($kodeMasihBerlaku) {
            // SD: tambahPercobaan() — kode asli milik akun terdaftar
            $percobaan = $kodeAktif->tambahPercobaan();
        } elseif ($percobaan !== null) {
            // Email tidak terdaftar / kode tidak ada: penghitung berjalan dengan cara yang sama
            $percobaan++;
        }

        // Simpan tanpa memperpanjang batas MENIT_BERLAKU
        if ($penghitung !== null && $percobaan !== null) {
            Cache::put($kunci, ['percobaan' => $percobaan, 'berakhir' => $penghitung['berakhir']],
                \Illuminate\Support\Carbon::createFromTimestamp($penghitung['berakhir']));
        }

        $kodeHangus = $percobaan === null || $percobaan >= KodeResetPassword::MAKS_PERCOBAAN;

        return response()->json([
            'success' => false,
            'message' => self::PESAN_KODE_TIDAK_VALID,
            'errors' => ['kode' => [self::PESAN_KODE_TIDAK_VALID]],
            'data' => [
                'sisa_percobaan' => $kodeHangus ? 0 : KodeResetPassword::MAKS_PERCOBAAN - $percobaan,
                'kode_hangus' => $kodeHangus,
            ],
        ], 422);
    }

    /** Kunci cache penghitung percobaan per email (email di-hash, tidak disimpan apa adanya). */
    private function kunciPercobaan(string $email): string
    {
        return 'lupa-password-percobaan:' . hash('sha256', $email);
    }

    /** Email dari body (dirapikan, huruf kecil); format tidak valid → null. */
    private function email(Request $request): ?string
    {
        $email = mb_strtolower(trim((string) $request->input('email', '')));

        return filter_var($email, FILTER_VALIDATE_EMAIL) ? $email : null;
    }
}