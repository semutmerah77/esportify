<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\BandingTurnamen;
use App\Models\RiwayatSanksi;
use App\Models\Turnamen;
use App\Services\MasaBandingService;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Revisi PB-18 — Ajukan Banding Turnamen oleh penyelenggara (US63; R16.08, R17.14–R17.16).
 * SD Ajukan Banding Turnamen (BandingTurnamenController).
 * Alur masuk dari pop up saat login (R17.19) atau notifikasi "Turnamen akan dihentikan" → halaman Kelola Turnamen.
 * Selama masa banding 7 hari akun tetap bisa login; turnamen aktifnya berstatus Dalam Peninjauan.
 * Banding hanya bisa dikirim satu kali dan tidak bisa diubah; setelah dikirim batas 7 hari tidak berlaku lagi.
 */
class BandingTurnamenController extends Controller
{
    public function __construct(private MasaBandingService $masaBanding)
    {
    }

    /**
     * GET /banding-turnamen
     * Class Player: lihatInformasiBandingTurnamen() — R17.15, R17.16, R17.19.
     * Dipanggil FE setelah login (pop up masa banding) dan di halaman Kelola Turnamen (kotak peringatan):
     * tindakan, alasan, sumber, turnamen terdampak, batas banding + hitung mundur, dan status banding
     * ('Belum Diajukan' → pop up + kotak merah dengan tombol Ajukan Banding Turnamen;
     *  'Menunggu' → kotak biru "Banding sedang ditinjau Admin Platform").
     */
    public function lihatInformasiBandingTurnamen(Request $request)
    {
        $idUser = $request->user()->id_user;

        // SD: getSanksiMenungguBanding(id_user) + where(id_riwayat_sanksi)->first()
        $informasi = $this->masaBanding->ringkasanMasaBanding($idUser);

        // Turnamen terdampak: turnamen milik penyelenggara yang sedang Dalam Peninjauan
        $turnamenTerdampak = $informasi['ada_masa_banding']
            ? Turnamen::with('pengajuan:id_pengajuan,nama_turnamen')
                ->where('status', Turnamen::STATUS_DALAM_PENINJAUAN)
                ->milikUser($idUser)
                ->orderBy('id_turnamen')
                ->get()
                ->map(fn (Turnamen $t) => [
                    'id_turnamen' => $t->id_turnamen,
                    'nama_turnamen' => $t->pengajuan?->nama_turnamen,
                    'status' => $t->status,
                    'status_sebelumnya' => $t->status_sebelumnya,
                ])
                ->values()
            : [];

        // SD: informasiBanding(dataSanksi, turnamenTerdampak, batas_banding)
        return response()->json([
            'success' => true,
            'message' => $informasi['ada_masa_banding']
                ? 'Informasi banding turnamen berhasil diambil.'
                : 'Tidak ada turnamen yang sedang dalam masa banding.',
            'data' => $informasi + [
                'tindakan' => $informasi['sanksi']['tingkat_sanksi'] ?? null,
                'alasan' => $informasi['sanksi']['alasan'] ?? null,
                'sumber' => $informasi['sanksi']['sumber'] ?? null,
                'turnamen_terdampak' => $turnamenTerdampak,
                // true → tombol Ajukan Banding Turnamen aktif
                'boleh_banding' => $informasi['status_banding'] === MasaBandingService::STATUS_BELUM_DIAJUKAN
                    && $informasi['sisa_detik'] !== 0,
                // R17.15: Buat Turnamen dinonaktifkan selama masa banding
                'boleh_buat_turnamen' => !$informasi['ada_masa_banding'],
                'maks_keterangan' => BandingTurnamen::MAKS_KETERANGAN,
                'maks_bukti' => BandingTurnamen::MAKS_BUKTI,
            ],
        ]);
    }

    /**
     * POST /banding-turnamen/{id_riwayat_sanksi}   (multipart/form-data)
     * body: keterangan, bukti[]? (maks 3 JPG/PNG, masing-masing maks 2 MB)
     * Class Player: ajukanBandingTurnamen(id_riwayat_sanksi, keterangan, bukti) — R17.16.
     */
    #[BodyParameter('keterangan', description: 'Keterangan banding turnamen (wajib, maks 1.000 karakter).', type: 'string', required: true, example: 'Turnamen saya berjalan sesuai aturan, laporan tersebut tidak benar.')]
    #[BodyParameter('bukti', description: 'Bukti pendukung opsional, maks 3 gambar JPG/PNG @2 MB (kirim sebagai bukti[]).', type: 'array', required: false)]
    public function ajukanBandingTurnamen(Request $request, $idRiwayatSanksi)
    {
        $user = $request->user();

        // id_riwayat_sanksi harus milik akun yang login dan masih dalam masa banding
        $sanksi = RiwayatSanksi::where('id_riwayat_sanksi', $idRiwayatSanksi)->where('id_user', $user->id_user)->first();
        if (!$sanksi) {
            return $this->gagal('Sanksi tidak ditemukan.', 404);
        }

        // SD: validasiBandingTurnamen(keterangan, bukti)
        $validator = $this->validasiBandingTurnamen($request);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        if ($sanksi->bandingTurnamen()->exists()) {
            return $this->gagal('Banding turnamen sudah pernah diajukan.');
        }
        if ($sanksi->status_sanksi !== RiwayatSanksi::STATUS_MENUNGGU_BANDING) {
            return $this->gagal('Sanksi ini tidak sedang dalam masa banding turnamen.');
        }
        if ($sanksi->batas_banding && now()->gte($sanksi->batas_banding)) {
            return $this->gagal('Batas waktu pengajuan banding turnamen sudah terlewati.');
        }

        $daftarPath = [];
        try {
            foreach ($request->file('bukti', []) as $file) {
                $daftarPath[] = $file->store('bukti-banding-turnamen', 'public');
            }

            $banding = DB::transaction(function () use ($request, $user, $sanksi, $daftarPath) {
                // dikunci supaya tidak bentrok dengan scheduler berlakukanSanksiKedaluwarsa
                $sanksiTerkunci = RiwayatSanksi::lockForUpdate()->find($sanksi->id_riwayat_sanksi);
                if ($sanksiTerkunci->status_sanksi !== RiwayatSanksi::STATUS_MENUNGGU_BANDING) {
                    return null;
                }

                // SD: create(id_riwayat_sanksi, id_user, keterangan) → status Menunggu
                $banding = BandingTurnamen::create([
                    'id_riwayat_sanksi' => $sanksi->id_riwayat_sanksi,
                    'id_user' => $user->id_user,
                    'keterangan' => $request->input('keterangan'),
                    'status_banding' => BandingTurnamen::STATUS_MENUNGGU,
                ]);

                // SD: INSERT INTO bukti_banding_turnamen (id_banding_turnamen, file)
                foreach ($daftarPath as $path) {
                    $banding->bukti()->create(['path_bukti' => $path]);
                }

                return $banding;
            });
        } catch (UniqueConstraintViolationException) {
            Storage::disk('public')->delete($daftarPath);

            return $this->gagal('Banding turnamen sudah pernah diajukan.');
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($daftarPath);
            throw $e;
        }

        if (!$banding) {
            Storage::disk('public')->delete($daftarPath);

            return $this->gagal('Sanksi ini tidak sedang dalam masa banding turnamen.');
        }

        // SD: tampilkanStatusBanding(dataBanding) — "Menunggu Peninjauan", timer & tombol hilang
        return response()->json([
            'success' => true,
            'message' => 'Banding turnamen berhasil dikirim.',
            'data' => $banding->formatStatus() + [
                'id_riwayat_sanksi' => $sanksi->id_riwayat_sanksi,
                'jumlah_bukti' => count($daftarPath),
            ],
        ], 201);
    }

    /**
     * SD: validasiBandingTurnamen(keterangan, bukti) — R17.16.
     * Keterangan wajib maks 1.000 karakter; bukti opsional maks 3 gambar JPG/PNG @2 MB.
     */
    private function validasiBandingTurnamen(Request $request)
    {
        if (is_string($request->input('keterangan'))) {
            $request->merge(['keterangan' => trim($request->input('keterangan'))]);
        }

        return Validator::make($request->all(), [
            'keterangan' => ['required', 'string', 'max:' . BandingTurnamen::MAKS_KETERANGAN],
            'bukti' => ['nullable', 'array', 'max:' . BandingTurnamen::MAKS_BUKTI],
            'bukti.*' => ['file', 'mimes:jpg,jpeg,png', 'max:' . BandingTurnamen::MAKS_BUKTI_KB],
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