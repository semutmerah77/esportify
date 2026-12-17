<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\Banding;
use App\Models\RiwayatSanksi;
use App\Models\User;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Fase 3 PB-14 — Ajukan Banding oleh Player yang disuspend (US49, US50; R17.13, R18.01–R18.03).
 * SD Ajukan Banding (BandingController).
 * Hanya dapat diakses dengan token khusus banding yang diberikan saat login akun yang disuspend.
 * Tanpa notifikasi; banding Menunggu otomatis masuk Inbox Admin Platform.
 */
class BandingController extends Controller
{
    /**
     * POST /banding/{id_riwayat_sanksi}   (multipart/form-data, Bearer token_banding)
     * body: nama_lengkap, keterangan, bukti[]? (maks 3 JPG/PNG, masing-masing maks 2 MB)
     * Class Player: ajukanBanding(id_riwayat_sanksi, nama_lengkap, keterangan, bukti) : Banding
     */
    public function ajukanBanding(Request $request, $idRiwayatSanksi)
    {
        $user = $request->user();

        // Token khusus banding saja (token login biasa tidak berlaku untuk endpoint ini)
        if ($user->currentAccessToken()?->name !== User::NAMA_TOKEN_BANDING) {
            return $this->gagal('Banding hanya dapat diajukan dari halaman informasi suspend.', 403);
        }

        // id_riwayat_sanksi harus milik pemilik token
        $sanksi = RiwayatSanksi::where('id_riwayat_sanksi', $idRiwayatSanksi)->where('id_user', $user->id_user)->first();
        if (!$sanksi) {
            return $this->gagal('Sanksi tidak ditemukan.', 404);
        }

        // SD: validasiBanding(nama_lengkap, keterangan, bukti) — R18.02
        $validator = $this->validasiBanding($request);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        // SD: sudahMengajukan(id_riwayat_sanksi) — satu banding per sanksi, penolakan final (R18.03)
        if (Banding::sudahMengajukan($sanksi->id_riwayat_sanksi)) {
            return $this->gagal('Banding untuk sanksi ini sudah pernah diajukan.');
        }

        // Revisi PB-18 (R17.17, R18.01): sanksi yang berlaku karena banding turnamen ditolak tidak dapat dibanding
        if ($sanksi->bandingTurnamen()->exists()) {
            return $this->gagal('Sanksi ini tidak dapat diajukan banding.');
        }

        // Hanya sanksi Suspend yang masih Berlaku dan sedang dijalani (R18.01)
        $sanksiAktif = RiwayatSanksi::getSanksiAktif($user->id_user);
        if (!User::cekSuspend($user->id_user) || $sanksiAktif?->id_riwayat_sanksi !== $sanksi->id_riwayat_sanksi) {
            return $this->gagal('Sanksi ini tidak dapat diajukan banding.');
        }

        $daftarPath = [];
        try {
            foreach ($request->file('bukti', []) as $file) {
                $daftarPath[] = $file->store('bukti-banding', 'public');
            }

            DB::transaction(function () use ($request, $user, $sanksi, $daftarPath) {
                // SD: create(id_riwayat_sanksi, id_user, nama_lengkap, keterangan) → status Menunggu
                $banding = Banding::create([
                    'id_riwayat_sanksi' => $sanksi->id_riwayat_sanksi,
                    'id_user' => $user->id_user,
                    'nama_lengkap' => $request->input('nama_lengkap'),
                    'keterangan' => $request->input('keterangan'),
                    'status_banding' => Banding::STATUS_MENUNGGU,
                ]);

                // SD: opt [Bukti dilampirkan] INSERT bukti_banding
                foreach ($daftarPath as $path) {
                    $banding->bukti()->create(['path_bukti' => $path]);
                }
            });
        } catch (UniqueConstraintViolationException) {
            Storage::disk('public')->delete($daftarPath);

            return $this->gagal('Banding untuk sanksi ini sudah pernah diajukan.');
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($daftarPath);
            throw $e;
        }

        // Token khusus banding sekali pakai
        $user->currentAccessToken()->delete();

        // SD: tampilkanInformasiSuspend(sanksiAktif, statusBanding = 'Menunggu')
        return response()->json([
            'success' => true,
            'message' => 'Banding berhasil diajukan.',
            'data' => User::find($user->id_user)->infoSuspend(),
        ], 201);
    }

    /**
     * SD: validasiBanding(nama_lengkap, keterangan, bukti).
     * Nama lengkap wajib; keterangan wajib maks 1.000 karakter; bukti opsional maks 3 gambar JPG/PNG @2 MB.
     */
    private function validasiBanding(Request $request)
    {
        foreach (['nama_lengkap', 'keterangan'] as $field) {
            if (is_string($request->input($field))) {
                $request->merge([$field => trim($request->input($field))]);
            }
        }

        return Validator::make($request->all(), [
            'nama_lengkap' => ['required', 'string', 'max:' . Banding::MAKS_NAMA_LENGKAP],
            'keterangan' => ['required', 'string', 'max:' . Banding::MAKS_KETERANGAN],
            'bukti' => ['nullable', 'array', 'max:' . Banding::MAKS_BUKTI],
            'bukti.*' => ['file', 'mimes:jpg,jpeg,png', 'max:' . Banding::MAKS_BUKTI_KB],
        ], [
            'nama_lengkap.required' => 'Nama lengkap wajib diisi.',
            'nama_lengkap.max' => 'Nama lengkap maksimal 100 karakter.',
            'keterangan.required' => 'Keterangan banding wajib diisi.',
            'keterangan.max' => 'Keterangan banding maksimal 1.000 karakter.',
            'bukti.array' => 'Bukti banding tidak valid.',
            'bukti.max' => 'Bukti banding maksimal 3 gambar.',
            'bukti.*.file' => 'Bukti banding harus berupa file gambar.',
            'bukti.*.mimes' => 'Bukti banding harus berformat JPG atau PNG.',
            'bukti.*.max' => 'Ukuran setiap bukti banding maksimal 2 MB.',
        ]);
    }

    private function gagal(string $pesan, int $status = 422)
    {
        return response()->json(['success' => false, 'message' => $pesan], $status);
    }
}