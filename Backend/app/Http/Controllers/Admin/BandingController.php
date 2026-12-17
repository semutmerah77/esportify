<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Banding;
use App\Models\BandingKomunitas;
use App\Models\BandingTurnamen;
use App\Models\BuktiBanding;
use App\Models\RiwayatSanksi;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Fase 3 PB-14 — Tinjau Banding oleh Admin Platform (US51; R18.04–R18.06).
 * SD Tinjau Banding Akun (Admin\BandingController). Inbox: tab Akun (bawaan), Komunitas, Turnamen.
 * Tanpa notifikasi: hasil banding terlihat saat akun pengaju login.
 */
class BandingController extends Controller
{
    private const PESAN_ALASAN_WAJIB = 'Alasan penolakan wajib diisi';

    /**
     * GET /admin/banding/jumlah-menunggu
     * Class Admin: lihatJumlahInboxMenunggu() : int — indikator ikon Inbox di halaman Laporan (R18.07).
     * Menggantikan lihatJumlahBandingMenunggu: COUNT banding akun + banding komunitas + banding turnamen 'Menunggu'.
     * jumlah_banding_menunggu tetap dikirim (= total) supaya FE lama tidak rusak.
     */
    public function lihatJumlahInboxMenunggu()
    {
        $perTab = [
            'akun' => Banding::hitungBandingMenunggu(),
            'komunitas' => BandingKomunitas::where('status_banding', BandingKomunitas::STATUS_MENUNGGU)->count(),
            'turnamen' => BandingTurnamen::where('status_banding', BandingTurnamen::STATUS_MENUNGGU)->count(),
        ];
        $total = array_sum($perTab);

        return response()->json([
            'success' => true,
            'message' => 'Jumlah banding menunggu berhasil diambil.',
            'data' => [
                'jumlah_inbox_menunggu' => $total,
                'jumlah_banding_menunggu' => $total,
                'jumlah_per_tab' => $perTab,
            ],
        ]);
    }

    /**
     * GET /admin/banding?page=
     * Class Admin: lihatDaftarBanding() : array — Inbox: banding Menunggu, paling lama di atas.
     */
    public function lihatDaftarBanding()
    {
        // SD: getDaftarBanding('Menunggu')
        $daftarBanding = Banding::getDaftarBanding(Banding::STATUS_MENUNGGU);

        return response()->json([
            'success' => true,
            'message' => $daftarBanding->total() > 0
                ? 'Daftar banding berhasil diambil.'
                : 'Belum ada banding yang perlu ditinjau.',
            'data' => collect($daftarBanding->items())->map(fn (Banding $b) => [
                'id_banding' => $b->id_banding,
                'id_user' => $b->id_user,
                'username' => $b->user?->username,
                'tingkat_sanksi' => $b->riwayatSanksi?->tingkat_sanksi,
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
     * GET /admin/banding/{id_banding}
     * Class Admin: lihatDetailBanding(id_banding) : Banding — email pengirim, form banding, bukti, sanksi yang dibanding.
     */
    public function lihatDetailBanding($idBanding)
    {
        // SD: getDetailBanding(id_banding)
        $banding = Banding::getDetailBanding((int) $idBanding);
        if (!$banding) {
            return $this->gagal('Banding tidak ditemukan.', 404);
        }

        $sanksi = $banding->riwayatSanksi;

        return response()->json([
            'success' => true,
            'message' => 'Detail banding berhasil diambil.',
            'data' => [
                'id_banding' => $banding->id_banding,
                'status_banding' => $banding->status_banding,
                'id_user' => $banding->id_user,
                'username' => $banding->user?->username,
                'email' => $banding->user?->email,
                'nama_lengkap' => $banding->nama_lengkap,
                'keterangan' => $banding->keterangan,
                'bukti' => $banding->bukti->map(fn (BuktiBanding $b) => [
                    'id_bukti_banding' => $b->id_bukti_banding,
                    'url' => $b->url,
                ])->values(),
                'tanggal_banding' => $banding->created_at?->toDateTimeString(),
                'alasan_penolakan' => $banding->alasan_penolakan,
                'tanggal_tinjau' => $banding->tanggal_tinjau?->toDateTimeString(),
                'sanksi' => $sanksi?->format(),
            ],
        ]);
    }

    /**
     * POST /admin/banding/{id_banding}/terima
     * Class Admin: terimaBanding(id_banding) : boolean — R18.05, R18.06.
     * Satu transaksi: unsuspend → batalkan sanksi → terima banding.
     * unsuspend hanya jika sanksi yang dibanding adalah sanksi Suspend aktif terbaru (getSanksiAktif);
     * jika ada sanksi Suspend yang lebih baru, akun tetap disuspend sesuai sanksi itu.
     * Komunitas/turnamen yang sudah dihentikan tidak dipulihkan.
     */
    public function terimaBanding($idBanding)
    {
        $hasil = DB::transaction(function () use ($idBanding) {
            $banding = Banding::with('riwayatSanksi')->lockForUpdate()->find($idBanding);
            if (!$banding) {
                return [404, 'Banding tidak ditemukan.'];
            }
            if ($banding->status_banding !== Banding::STATUS_MENUNGGU) {
                return [422, 'Banding sudah ditinjau.'];
            }

            // SD: alt [sanksi yang dibanding = sanksi aktif terbaru] unsuspend(id_user)
            $sanksiAktif = RiwayatSanksi::getSanksiAktif($banding->id_user);
            $akunDiaktifkan = $sanksiAktif?->id_riwayat_sanksi === $banding->id_riwayat_sanksi;
            if ($akunDiaktifkan) {
                User::unsuspend($banding->id_user);
            }

            // SD: batalkan() → terima()
            $banding->riwayatSanksi?->batalkan();
            $banding->terima();

            return [
                'id_banding' => $banding->id_banding,
                'status_banding' => $banding->status_banding,
                'id_user' => $banding->id_user,
                'akun_diaktifkan' => $akunDiaktifkan,
                'status_akun' => User::whereKey($banding->id_user)->value('status_akun'),
            ];
        });

        if (isset($hasil[0])) {
            return $this->gagal($hasil[1], $hasil[0]);
        }

        return response()->json([
            'success' => true,
            'message' => $hasil['akun_diaktifkan']
                ? 'Banding diterima, akun telah diaktifkan kembali'
                : 'Banding diterima. Akun tetap disuspend karena ada sanksi Suspend lain yang masih berlaku',
            'data' => $hasil,
        ]);
    }

    /**
     * POST /admin/banding/{id_banding}/tolak     body: { alasan_penolakan }
     * Class Admin: tolakBanding(id_banding, alasan_penolakan) : boolean — R18.04.
     * Sanksi tetap berlaku; alasan ditampilkan di halaman informasi suspend saat login (tanpa notifikasi).
     */
    public function tolakBanding(Request $request, $idBanding)
    {
        $alasanPenolakan = trim((string) $request->input('alasan_penolakan', ''));

        // SD: validasiAlasanPenolakan(alasan_penolakan) — wajib, maks 500 karakter
        if (!$this->validasiAlasanPenolakan($alasanPenolakan)) {
            return response()->json([
                'success' => false,
                'message' => self::PESAN_ALASAN_WAJIB,
                'errors' => ['alasan_penolakan' => [self::PESAN_ALASAN_WAJIB]],
            ], 422);
        }

        $hasil = DB::transaction(function () use ($idBanding, $alasanPenolakan) {
            $banding = Banding::lockForUpdate()->find($idBanding);
            if (!$banding) {
                return [404, 'Banding tidak ditemukan.'];
            }
            if ($banding->status_banding !== Banding::STATUS_MENUNGGU) {
                return [422, 'Banding sudah ditinjau.'];
            }

            // SD: tolak(alasan_penolakan)
            $banding->tolak($alasanPenolakan);

            return [
                'id_banding' => $banding->id_banding,
                'status_banding' => $banding->status_banding,
                'alasan_penolakan' => $banding->alasan_penolakan,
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

    /** SD: validasiAlasanPenolakan(alasan_penolakan) — wajib, maks 500 karakter. */
    private function validasiAlasanPenolakan(string $alasanPenolakan): bool
    {
        return $alasanPenolakan !== '' && mb_strlen($alasanPenolakan) <= Banding::MAKS_ALASAN_PENOLAKAN;
    }

    private function gagal(string $pesan, int $status = 422)
    {
        return response()->json(['success' => false, 'message' => $pesan], $status);
    }
}