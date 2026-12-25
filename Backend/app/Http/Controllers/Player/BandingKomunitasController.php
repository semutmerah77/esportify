<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\AnggotaKomunitas;
use App\Models\BandingKomunitas;
use App\Models\Komunitas;
use App\Models\RiwayatSanksi;
use App\Models\User;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Revisi PB-19 — Halaman informasi penghentian & Ajukan Banding Komunitas (US61; R16.10, R18.08, R18.09).
 * SD Ajukan Banding Komunitas (BandingKomunitasController).
 * Anggota biasa: informasi & alasan penghentian. Admin Komunitas yang tidak disuspend: juga tombol
 * Ajukan Banding Komunitas atau status bandingnya. Satu banding per penghentian; penolakan final.
 */
class BandingKomunitasController extends Controller
{
    /**
     * GET /komunitas/{id_komunitas}/penghentian
     * Class Player: lihatInformasiPenghentian(id_komunitas) — R18.08.
     */
    public function lihatInformasiPenghentian(Request $request, $idKomunitas)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->gagal('Akun ini bukan Player.', 403);
        }

        // SD: find(id_komunitas)
        // + tujuan & jumlah anggota aktif agar halaman lengkap walau dibuka dari notifikasi
        $komunitas = Komunitas::with('pengajuan:id_pengajuan_komunitas,nama_komunitas,tujuan_komunitas')
            ->withCount(['anggotaAktif as jumlah_anggota'])
            ->find($idKomunitas);
        if (!$komunitas) {
            return $this->gagal('Komunitas tidak ditemukan.', 404);
        }
        $keanggotaan = AnggotaKomunitas::cekKeanggotaan($komunitas->id_komunitas, $player->id_player);
        if (!$keanggotaan || $keanggotaan->status_anggota !== AnggotaKomunitas::STATUS_AKTIF) {
            return $this->gagal('Kamu bukan anggota komunitas ini.', 403);
        }

        // SD: isAdmin(id_komunitas, id_player)
        $admin = AnggotaKomunitas::isAdmin($komunitas->id_komunitas, $player->id_player);
        $dihentikan = $komunitas->status_komunitas === Komunitas::STATUS_DIHENTIKAN;

        // SD: alt [Admin] getBandingByKomunitas(id_komunitas)
        $banding = $dihentikan ? BandingKomunitas::getBandingByKomunitas($komunitas->id_komunitas) : null;

        return response()->json([
            'success' => true,
            'message' => $dihentikan ? 'Informasi penghentian komunitas berhasil diambil.' : 'Komunitas tidak sedang dihentikan.',
            'data' => [
                'id_komunitas' => $komunitas->id_komunitas,
                'nama_komunitas' => $komunitas->pengajuan?->nama_komunitas,
                'tujuan_komunitas' => $komunitas->pengajuan?->tujuan_komunitas,
                'logo_url' => $komunitas->logo_url,
                'jumlah_anggota' => (int) $komunitas->jumlah_anggota,
                'status_komunitas' => $komunitas->status_komunitas,
                'dihentikan' => $dihentikan,
                'alasan_penghentian' => $dihentikan ? $komunitas->alasan_penghentian : null,
                'tanggal_dihentikan' => $dihentikan ? $komunitas->tanggal_dihentikan?->toDateTimeString() : null,
                'peran' => $admin ? 'admin' : 'anggota',
                // Anggota biasa tidak melihat status banding (hanya informasi & alasan)
                'banding' => $admin ? $banding?->formatStatus() : null,
                // true → tampilkan tombol Ajukan Banding Komunitas
                'boleh_banding' => $dihentikan && $admin && $banding === null && $this->bolehMengajukan($request->user()),
                'maks_keterangan' => BandingKomunitas::MAKS_KETERANGAN,
                'maks_bukti' => BandingKomunitas::MAKS_BUKTI,
            ],
        ]);
    }

    /**
     * POST /komunitas/{id_komunitas}/banding   (multipart/form-data)
     * body: keterangan, bukti[]? (maks 3 JPG/PNG, masing-masing maks 2 MB)
     * Class Player: ajukanBandingKomunitas(id_komunitas, keterangan, bukti) — R18.08, R18.09.
     */
    #[BodyParameter('keterangan', description: 'Keterangan banding komunitas (wajib, maks 1.000 karakter).', type: 'string', required: true, example: 'Komunitas kami tidak melanggar aturan, laporan berasal dari akun spam.')]
    #[BodyParameter('bukti', description: 'Bukti pendukung opsional, maks 3 gambar JPG/PNG @2 MB (kirim sebagai bukti[]).', type: 'array', required: false)]
    public function ajukanBandingKomunitas(Request $request, $idKomunitas)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->gagal('Akun ini bukan Player.', 403);
        }

        $komunitas = Komunitas::find($idKomunitas);
        if (!$komunitas) {
            return $this->gagal('Komunitas tidak ditemukan.', 404);
        }
        if ($komunitas->status_komunitas !== Komunitas::STATUS_DIHENTIKAN) {
            return $this->gagal('Komunitas tidak sedang dihentikan.');
        }
        if (!AnggotaKomunitas::isAdmin($komunitas->id_komunitas, $player->id_player)) {
            return $this->gagal('Hanya Admin Komunitas yang dapat mengajukan banding komunitas.', 403);
        }
        if (!$this->bolehMengajukan($request->user())) {
            return $this->gagal('Admin Komunitas yang mendapat sanksi tidak dapat mengajukan banding komunitas.', 403);
        }

        // SD: validasiBanding(keterangan, bukti)
        $validator = $this->validasiBanding($request);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $daftarPath = [];
        try {
            foreach ($request->file('bukti', []) as $file) {
                $daftarPath[] = $file->store('bukti-banding-komunitas', 'public');
            }

            $hasil = DB::transaction(function () use ($request, $komunitas, $player, $daftarPath) {
                // Dikunci: satu penghentian hanya dapat diajukan banding satu kali oleh salah satu Admin
                $terkunci = Komunitas::lockForUpdate()->find($komunitas->id_komunitas);
                if ($terkunci->status_komunitas !== Komunitas::STATUS_DIHENTIKAN) {
                    return 'Komunitas tidak sedang dihentikan.';
                }
                if (BandingKomunitas::getBandingByKomunitas($terkunci->id_komunitas)) {
                    return 'Banding untuk penghentian komunitas ini sudah pernah diajukan.';
                }

                // SD: create(id_komunitas, id_player, keterangan) → status Menunggu
                $banding = BandingKomunitas::create([
                    'id_komunitas' => $terkunci->id_komunitas,
                    'id_player' => $player->id_player,
                    'keterangan' => $request->input('keterangan'),
                    'status_banding' => BandingKomunitas::STATUS_MENUNGGU,
                ]);

                // SD: INSERT INTO bukti_banding_komunitas (id_banding_komunitas, file)
                foreach ($daftarPath as $path) {
                    $banding->bukti()->create(['path_bukti' => $path]);
                }

                return $banding;
            });
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($daftarPath);
            throw $e;
        }

        if (is_string($hasil)) {
            Storage::disk('public')->delete($daftarPath);

            return $this->gagal($hasil);
        }

        // SD: tampilkanStatusBanding(dataBanding) — "Banding Menunggu Peninjauan"
        return response()->json([
            'success' => true,
            'message' => 'Banding komunitas berhasil dikirim.',
            'data' => $hasil->formatStatus() + [
                'id_komunitas' => $hasil->id_komunitas,
                'jumlah_bukti' => count($daftarPath),
            ],
        ], 201);
    }

    /**
     * Admin Komunitas "yang tidak disuspend" (R17.04, R18.08): akun tidak sedang disuspend dan
     * tidak sedang dalam masa banding turnamen (Admin yang dicentang saat penghentian).
     */
    private function bolehMengajukan(User $user): bool
    {
        return !User::cekSuspend($user->id_user)
            && !RiwayatSanksi::where('id_user', $user->id_user)
                ->where('status_sanksi', RiwayatSanksi::STATUS_MENUNGGU_BANDING)
                ->exists();
    }

    /**
     * SD: validasiBanding(keterangan, bukti) — R18.09.
     * Keterangan wajib maks 1.000 karakter; bukti opsional maks 3 gambar JPG/PNG @2 MB.
     */
    private function validasiBanding(Request $request)
    {
        if (is_string($request->input('keterangan'))) {
            $request->merge(['keterangan' => trim($request->input('keterangan'))]);
        }

        return Validator::make($request->all(), [
            'keterangan' => ['required', 'string', 'max:' . BandingKomunitas::MAKS_KETERANGAN],
            'bukti' => ['nullable', 'array', 'max:' . BandingKomunitas::MAKS_BUKTI],
            'bukti.*' => ['file', 'mimes:jpg,jpeg,png', 'max:' . BandingKomunitas::MAKS_BUKTI_KB],
        ], [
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