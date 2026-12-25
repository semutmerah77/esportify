<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Rules\PasswordKuat;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * SD Registrasi (Revisi Asprak): register(data) → validasiDataRegistrasi(data) → where(username OR email)->exists()
 * → alt tidak valid: tampilkanInformasiError(daftarError) / valid: User::register(data) → tampilkanInformasiBerhasil().
 * Aturan password memakai PasswordKuat (sama dengan Lupa Password).
 */
class RegisterController extends Controller
{
    /** POST /register   body: { username, email, password, password_confirmation, setuju_ketentuan } */
    #[BodyParameter('username', description: 'Maksimal 50 karakter, unik.', required: true, type: 'string', example: 'player_baru')]
    #[BodyParameter('email', description: 'Wajib alamat @gmail.com, maksimal 255 karakter, unik.', required: true, type: 'string', example: 'player@gmail.com')]
    #[BodyParameter('password', description: 'Minimal 8 karakter, mengandung huruf kapital, angka, dan simbol (aturan PasswordKuat).', required: true, type: 'string', example: 'Rahasia1!')]
    #[BodyParameter('password_confirmation', description: 'Harus sama dengan password (alternatif nama field: konfirmasi_password).', required: true, type: 'string', example: 'Rahasia1!')]
    #[BodyParameter('setuju_ketentuan', description: 'Persetujuan Syarat dan Ketentuan (PB-09), wajib true.', required: true, type: 'boolean', example: true)]
    public function register(Request $request)
    {
        $data = $request->only(['username', 'email', 'password', 'password_confirmation', 'konfirmasi_password', 'setuju_ketentuan']);

        $daftarError = $this->validasiDataRegistrasi($data);
        if (!empty($daftarError)) {
            return $this->tampilkanInformasiError($daftarError);
        }

        $user = User::register($data);

        return $this->tampilkanInformasiBerhasil($user);
    }

    /**
     * SD: validasiDataRegistrasi(data) — format data, aturan password kuat, persetujuan S&K (PB-09),
     * lalu cek username/email sudah dipakai: where(username OR email)->exists().
     * Mengembalikan daftar error per field (kosong = valid).
     */
    private function validasiDataRegistrasi(array $data): array
    {
        // Konfirmasi password: password_confirmation (dipakai FE) atau konfirmasi_password
        $konfirmasi = $data['password_confirmation'] ?? $data['konfirmasi_password'] ?? null;

        $validator = Validator::make($data, [
            'username' => ['required', 'string', 'max:50'],
            'email' => ['required', 'string', 'email', 'max:255', 'regex:/^[^@\s]+@gmail\.com$/i'],
            'password' => ['required', 'string', new PasswordKuat(is_string($konfirmasi) ? $konfirmasi : null)],
            // Fase 3 PB-09: persetujuan Syarat dan Ketentuan wajib dicentang
            'setuju_ketentuan' => ['accepted'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'username.max' => 'Username maksimal 50 karakter.',
            'email.required' => 'Email wajib diisi.',
            'email.email' => 'Format email tidak valid.',
            'email.regex' => 'Email harus menggunakan alamat @gmail.com.',
            'password.required' => 'Password wajib diisi.',
            'setuju_ketentuan.accepted' => 'Kamu harus menyetujui Syarat dan Ketentuan.',
        ]);

        $daftarError = $validator->errors()->toArray();

        $username = $data['username'] ?? null;
        $email = $data['email'] ?? null;
        if (is_string($username) && is_string($email) && !isset($daftarError['username']) && !isset($daftarError['email'])) {
            // SD: where(username OR email)->exists()
            $sudahDipakai = User::where('username', $username)->orWhere('email', $email)->exists();

            if ($sudahDipakai) {
                if (User::where('username', $username)->exists()) {
                    $daftarError['username'][] = 'Username sudah digunakan.';
                }
                if (User::where('email', $email)->exists()) {
                    $daftarError['email'][] = 'Email sudah digunakan.';
                }
            }
        }

        return $daftarError;
    }

    /** SD: tampilkanInformasiError(daftarError) */
    private function tampilkanInformasiError(array $daftarError)
    {
        return response()->json([
            'success' => false,
            'message' => 'Registrasi gagal. Periksa kembali data Anda.',
            'errors' => $daftarError,
        ], 422);
    }

    /** SD: tampilkanInformasiBerhasil() — popup "Akun berhasil dibuat. Silakan login." */
    private function tampilkanInformasiBerhasil(User $user)
    {
        return response()->json([
            'success' => true,
            'message' => 'Akun berhasil dibuat. Silakan login.',
            'data' => [
                'id_user' => $user->id_user,
                'username' => $user->username,
                'email' => $user->email,
            ],
        ], 201);
    }
}