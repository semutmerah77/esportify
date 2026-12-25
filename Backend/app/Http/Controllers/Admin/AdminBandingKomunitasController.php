<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BandingKomunitas;
use App\Models\BuktiBandingKomunitas;
use App\Models\Komunitas;
use App\Models\Notification;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Revisi PB-19 — Tinjau Banding Komunitas oleh Admin Platform (US62; R16.09, R18.07, R18.10).
 * SD Tinjau Banding Komunitas (AdminBandingKomunitasController). Inbox tab Komunitas.
 * Pulihkan: komunitas aktif kembali beserta anggota, posting, komentar (sanksi Admin & turnamen yang
 * dihentikan TIDAK ikut dipulihkan). Tolak: alasan wajib (maks 500), final. Keduanya dengan notifikasi.
 */
class AdminBandingKomunitasController extends Controller
{
    private const PESAN_ALASAN_WAJIB = 'Alasan penolakan wajib diisi, maksimal 500 karakter';

    /**
     * GET /admin/banding-komunitas?page=
     * Class Admin: lihatDaftarBandingKomunitas() — banding Menunggu, paling lama diajukan di atas.
     */
    public function lihatDaftarBandingKomunitas()
    {
        // SD: where(status_banding = 'Menunggu')->get() ORDER BY created_at ASC
        $daftarBanding = BandingKomunitas::with([
                'player:id_player,id_user',
                'player.user:id_user,username',
                'komunitas:id_komunitas,id_pengajuan_komunitas',
                'komunitas.pengajuan:id_pengajuan_komunitas,nama_komunitas',
            ])
            ->where('status_banding', BandingKomunitas::STATUS_MENUNGGU)
            ->orderBy('created_at')
            ->orderBy('id_banding_komunitas')
            ->paginate(BandingKomunitas::PER_HALAMAN);

        return response()->json([
            'success' => true,
            'message' => $daftarBanding->total() > 0
                ? 'Daftar banding komunitas berhasil diambil.'
                : 'Belum ada banding komunitas yang perlu ditinjau.',
            'data' => collect($daftarBanding->items())->map(fn (BandingKomunitas $b) => [
                'id_banding_komunitas' => $b->id_banding_komunitas,
                'id_komunitas' => $b->id_komunitas,
                'nama_komunitas' => $b->komunitas?->pengajuan?->nama_komunitas,
                'id_user' => $b->player?->id_user,
                'username' => $b->player?->user?->username,
                'tanggal_banding' => $b->created_at?->toDateTimeString(),
            ])->values(),
            'meta' => [
                'halaman' => $daftarBanding->currentPage(),
                'per_halaman' => $daftarBanding->perPage(),
                'total' => $daftarBanding->total(),
                'halaman_terakhir' => $daftarBanding->lastPage(),
            ],
        ]);
    }

    /**
     * GET /admin/banding-komunitas/{id_banding_komunitas}
     * Class Admin: lihatDetailBandingKomunitas(id_banding_komunitas) — email & username pengaju,
     * data penghentian komunitas, isi banding beserta bukti.
     */
    public function lihatDetailBandingKomunitas($idBandingKomunitas)
    {
        // SD: find(id_banding_komunitas)
        $banding = BandingKomunitas::with([
                'player:id_player,id_user',
                'player.user:id_user,username,email',
                'komunitas.pengajuan:id_pengajuan_komunitas,nama_komunitas',
                'bukti',
            ])
            ->find($idBandingKomunitas);
        if (!$banding) {
            return $this->gagal('Banding komunitas tidak ditemukan.', 404);
        }
        $komunitas = $banding->komunitas;

        return response()->json([
            'success' => true,
            'message' => 'Detail banding komunitas berhasil diambil.',
            'data' => [
                'id_banding_komunitas' => $banding->id_banding_komunitas,
                'status_banding' => $banding->status_banding,
                'id_user' => $banding->player?->id_user,
                'username' => $banding->player?->user?->username,
                'email' => $banding->player?->user?->email,
                'keterangan' => $banding->keterangan,
                'bukti' => $banding->bukti->map(fn (BuktiBandingKomunitas $b) => [
                    'id_bukti_banding_komunitas' => $b->id_bukti_banding_komunitas,
                    'url' => $b->url,
                ])->values(),
                'tanggal_banding' => $banding->created_at?->toDateTimeString(),
                'alasan_penolakan' => $banding->alasan_penolakan,
                'tanggal_tinjau' => $banding->tanggal_tinjau?->toDateTimeString(),
                'komunitas' => $komunitas ? [
                    'id_komunitas' => $komunitas->id_komunitas,
                    'nama_komunitas' => $komunitas->pengajuan?->nama_komunitas,
                    'logo_url' => $komunitas->logo_url,
                    'status_komunitas' => $komunitas->status_komunitas,
                    'alasan_penghentian' => $komunitas->alasan_penghentian,
                    'tanggal_dihentikan' => $komunitas->tanggal_dihentikan?->toDateTimeString(),
                ] : null,
            ],
        ]);
    }

    /**
     * POST /admin/banding-komunitas/{id_banding_komunitas}/terima   (tombol Pulihkan)
     * Class Admin: terimaBandingKomunitas(id_banding_komunitas) — R18.10.
     * pulihkan() → terima() → buatNotifikasiHasilBandingKomunitas(banding).
     */
    public function terimaBandingKomunitas($idBandingKomunitas)
    {
        $hasil = DB::transaction(function () use ($idBandingKomunitas) {
            $banding = BandingKomunitas::lockForUpdate()->find($idBandingKomunitas);
            if (!$banding) {
                return [404, 'Banding komunitas tidak ditemukan.'];
            }
            if ($banding->status_banding !== BandingKomunitas::STATUS_MENUNGGU) {
                return [422, 'Banding komunitas sudah ditinjau.'];
            }

            $komunitas = Komunitas::lockForUpdate()->find($banding->id_komunitas);
            if (!$komunitas || $komunitas->status_komunitas !== Komunitas::STATUS_DIHENTIKAN) {
                return [422, 'Komunitas tidak sedang dihentikan.'];
            }

            // SD: pulihkan() → terima()
            $komunitas->pulihkan();
            $banding->terima();

            // SD: buatNotifikasiHasilBandingKomunitas(banding)
            Notification::buatNotifikasiHasilBandingKomunitas($banding);

            return [
                'id_banding_komunitas' => $banding->id_banding_komunitas,
                'status_banding' => $banding->status_banding,
                'id_komunitas' => $komunitas->id_komunitas,
                'status_komunitas' => $komunitas->status_komunitas,
            ];
        });

        if (isset($hasil[0])) {
            return $this->gagal($hasil[1], $hasil[0]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Komunitas berhasil dipulihkan',
            'data' => $hasil,
        ]);
    }

    /**
     * POST /admin/banding-komunitas/{id_banding_komunitas}/tolak     body: { alasan_penolakan }
     * Class Admin: tolakBandingKomunitas(id_banding_komunitas, alasan_penolakan) — R18.10.
     * tolak(alasan) → buatNotifikasiHasilBandingKomunitas(banding). Final.
     */
    #[BodyParameter('alasan_penolakan', description: 'Alasan penolakan banding komunitas (wajib, maks 500 karakter).', type: 'string', required: true, example: 'Pelanggaran terbukti dari laporan anggota.')]
    public function tolakBandingKomunitas(Request $request, $idBandingKomunitas)
    {
        $alasanPenolakan = trim((string) $request->input('alasan_penolakan', ''));
        if ($alasanPenolakan === '' || mb_strlen($alasanPenolakan) > BandingKomunitas::MAKS_ALASAN_PENOLAKAN) {
            return response()->json([
                'success' => false,
                'message' => self::PESAN_ALASAN_WAJIB,
                'errors' => ['alasan_penolakan' => [self::PESAN_ALASAN_WAJIB]],
            ], 422);
        }

        $hasil = DB::transaction(function () use ($idBandingKomunitas, $alasanPenolakan) {
            $banding = BandingKomunitas::lockForUpdate()->find($idBandingKomunitas);
            if (!$banding) {
                return [404, 'Banding komunitas tidak ditemukan.'];
            }
            if ($banding->status_banding !== BandingKomunitas::STATUS_MENUNGGU) {
                return [422, 'Banding komunitas sudah ditinjau.'];
            }

            // SD: tolak(alasan_penolakan)
            $banding->tolak($alasanPenolakan);

            // SD: buatNotifikasiHasilBandingKomunitas(banding)
            Notification::buatNotifikasiHasilBandingKomunitas($banding);

            return [
                'id_banding_komunitas' => $banding->id_banding_komunitas,
                'status_banding' => $banding->status_banding,
                'alasan_penolakan' => $banding->alasan_penolakan,
                'id_komunitas' => $banding->id_komunitas,
            ];
        });

        if (isset($hasil[0])) {
            return $this->gagal($hasil[1], $hasil[0]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Banding ditolak',
            'data' => $hasil,
        ]);
    }

    private function gagal(string $pesan, int $status = 422)
    {
        return response()->json(['success' => false, 'message' => $pesan], $status);
    }
}