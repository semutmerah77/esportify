<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BandingTurnamen;
use App\Models\BuktiBandingTurnamen;
use App\Models\LaporanObjek;
use App\Models\Notification;
use App\Models\RiwayatSanksi;
use App\Models\Turnamen;
use App\Services\MasaBandingService;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Revisi PB-18 — Tinjau Banding Turnamen oleh Admin Platform (US64; R16.08, R17.17, R18.07).
 * SD Tinjau Banding Turnamen (AdminBandingTurnamenController). Inbox tab Turnamen.
 * Terima: sanksi Dibatalkan, turnamen kembali ke status sebelumnya, laporan terkait Ditolak, notifikasi diterima.
 * Tolak (alasan wajib, maks 500): sanksi langsung berlaku, akun disuspend, turnamen dihentikan,
 * laporan ditindaklanjuti; alasan tampil di halaman informasi suspend (final, tanpa banding akun).
 */
class AdminBandingTurnamenController extends Controller
{
    private const PESAN_ALASAN_WAJIB = 'Alasan penolakan wajib diisi, maksimal 500 karakter';

    public function __construct(private MasaBandingService $masaBanding)
    {
    }

    /**
     * GET /admin/banding-turnamen?page=
     * Class Admin: lihatDaftarBandingTurnamen() — banding Menunggu, paling lama diajukan di atas.
     */
    public function lihatDaftarBandingTurnamen()
    {
        // SD: where(status_banding = 'Menunggu')->get() ORDER BY created_at ASC
        $daftarBanding = BandingTurnamen::with(['user:id_user,username', 'riwayatSanksi:id_riwayat_sanksi,tingkat_sanksi,sumber'])
            ->where('status_banding', BandingTurnamen::STATUS_MENUNGGU)
            ->orderBy('created_at')
            ->orderBy('id_banding_turnamen')
            ->paginate(BandingTurnamen::PER_HALAMAN);

        return response()->json([
            'success' => true,
            'message' => $daftarBanding->total() > 0
                ? 'Daftar banding turnamen berhasil diambil.'
                : 'Belum ada banding turnamen yang perlu ditinjau.',
            'data' => collect($daftarBanding->items())->map(fn (BandingTurnamen $b) => [
                'id_banding_turnamen' => $b->id_banding_turnamen,
                'id_user' => $b->id_user,
                'username' => $b->user?->username,
                'tingkat_sanksi' => $b->riwayatSanksi?->tingkat_sanksi,
                'sumber' => $b->riwayatSanksi?->sumber,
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
     * GET /admin/banding-turnamen/{id_banding_turnamen}
     * Class Admin: lihatDetailBandingTurnamen(id_banding_turnamen) — email & username pengaju,
     * informasi tindakan (sanksi), turnamen terdampak, isi banding beserta bukti.
     */
    public function lihatDetailBandingTurnamen($idBandingTurnamen)
    {
        // SD: find(id_banding_turnamen)
        $banding = BandingTurnamen::with(['user:id_user,username,email', 'riwayatSanksi', 'bukti'])->find($idBandingTurnamen);
        if (!$banding) {
            return $this->gagal('Banding turnamen tidak ditemukan.', 404);
        }

        // Turnamen terdampak: Dalam Peninjauan (masih Menunggu) atau seluruh turnamen akun yang terkait laporan
        $daftarTurnamen = Turnamen::with('pengajuan:id_pengajuan,nama_turnamen')
            ->where('status', Turnamen::STATUS_DALAM_PENINJAUAN)
            ->milikUser($banding->id_user)
            ->orderBy('id_turnamen')
            ->get();

        return response()->json([
            'success' => true,
            'message' => 'Detail banding turnamen berhasil diambil.',
            'data' => [
                'id_banding_turnamen' => $banding->id_banding_turnamen,
                'status_banding' => $banding->status_banding,
                'id_user' => $banding->id_user,
                'username' => $banding->user?->username,
                'email' => $banding->user?->email,
                'keterangan' => $banding->keterangan,
                'bukti' => $banding->bukti->map(fn (BuktiBandingTurnamen $b) => [
                    'id_bukti_banding_turnamen' => $b->id_bukti_banding_turnamen,
                    'url' => $b->url,
                ])->values(),
                'tanggal_banding' => $banding->created_at?->toDateTimeString(),
                'alasan_penolakan' => $banding->alasan_penolakan,
                'tanggal_tinjau' => $banding->tanggal_tinjau?->toDateTimeString(),
                'sanksi' => $banding->riwayatSanksi?->format(),
                'turnamen_terdampak' => $daftarTurnamen->map(fn (Turnamen $t) => [
                    'id_turnamen' => $t->id_turnamen,
                    'nama_turnamen' => $t->pengajuan?->nama_turnamen,
                    'status' => $t->status,
                    'status_sebelumnya' => $t->status_sebelumnya,
                ])->values(),
            ],
        ]);
    }

    /**
     * POST /admin/banding-turnamen/{id_banding_turnamen}/terima
     * Class Admin: terimaBandingTurnamen(id_banding_turnamen) — R17.17.
     * batalkan() → pulihkanStatus(id_user) → tolak(objek terkait sanksi) → terima() → notifikasi diterima.
     * Tidak memulihkan komunitas yang telah dihentikan.
     */
    public function terimaBandingTurnamen($idBandingTurnamen)
    {
        $hasil = DB::transaction(function () use ($idBandingTurnamen) {
            $banding = BandingTurnamen::with('riwayatSanksi')->lockForUpdate()->find($idBandingTurnamen);
            if (!$banding) {
                return [404, 'Banding turnamen tidak ditemukan.'];
            }
            if ($banding->status_banding !== BandingTurnamen::STATUS_MENUNGGU) {
                return [422, 'Banding turnamen sudah ditinjau.'];
            }
            $sanksi = $banding->riwayatSanksi;

            // Objek terkait sanksi diambil sebelum status laporan berubah
            $daftarObjek = LaporanObjek::getObjekMenungguBanding($banding->id_user);

            // SD: batalkan()
            $sanksi?->batalkan();

            // SD: pulihkanStatus(id_user) — turnamen kembali ke status sebelumnya
            $turnamenDipulihkan = Turnamen::pulihkanStatus($banding->id_user);

            // SD: tolak(objek terkait sanksi) — laporan Menunggu Banding → Ditolak
            $jumlahLaporanDitolak = 0;
            foreach ($daftarObjek as $objek) {
                $jumlahLaporanDitolak += LaporanObjek::tolak(
                    $objek['jenis_objek'],
                    $objek['id_objek'],
                    LaporanObjek::STATUS_MENUNGGU_BANDING
                );
            }

            // SD: terima()
            $banding->terima();

            // SD: buatNotifikasiBandingTurnamenDiterima(id_user)
            Notification::buatNotifikasiBandingTurnamenDiterima($banding->id_user, $banding->id_banding_turnamen);

            return [
                'id_banding_turnamen' => $banding->id_banding_turnamen,
                'status_banding' => $banding->status_banding,
                'id_user' => $banding->id_user,
                'status_sanksi' => $sanksi?->status_sanksi,
                'turnamen_dipulihkan' => collect($turnamenDipulihkan)->map(fn (Turnamen $t) => [
                    'id_turnamen' => $t->id_turnamen,
                    'nama_turnamen' => $t->pengajuan?->nama_turnamen,
                    'status' => $t->status,
                ])->values()->all(),
                'jumlah_laporan_ditolak' => $jumlahLaporanDitolak,
            ];
        });

        if (isset($hasil[0])) {
            return $this->gagal($hasil[1], $hasil[0]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Banding diterima',
            'data' => $hasil,
        ]);
    }

    /**
     * POST /admin/banding-turnamen/{id_banding_turnamen}/tolak     body: { alasan_penolakan }
     * Class Admin: tolakBandingTurnamen(id_banding_turnamen, alasan_penolakan) — R17.17.
     * tolak(alasan) → berlakukanTindakan(id_user, sanksi): berlakukan, suspend, hentikan turnamen,
     * tindak lanjuti laporan, notifikasi pelapor & peserta.
     */
    #[BodyParameter('alasan_penolakan', description: 'Alasan penolakan banding turnamen (wajib, maks 500 karakter).', type: 'string', required: true, example: 'Bukti tidak cukup kuat.')]
    public function tolakBandingTurnamen(Request $request, $idBandingTurnamen)
    {
        $alasanPenolakan = trim((string) $request->input('alasan_penolakan', ''));
        if ($alasanPenolakan === '' || mb_strlen($alasanPenolakan) > BandingTurnamen::MAKS_ALASAN_PENOLAKAN) {
            return response()->json([
                'success' => false,
                'message' => self::PESAN_ALASAN_WAJIB,
                'errors' => ['alasan_penolakan' => [self::PESAN_ALASAN_WAJIB]],
            ], 422);
        }

        $hasil = DB::transaction(function () use ($idBandingTurnamen, $alasanPenolakan) {
            $banding = BandingTurnamen::lockForUpdate()->find($idBandingTurnamen);
            if (!$banding) {
                return [404, 'Banding turnamen tidak ditemukan.'];
            }
            if ($banding->status_banding !== BandingTurnamen::STATUS_MENUNGGU) {
                return [422, 'Banding turnamen sudah ditinjau.'];
            }
            $sanksi = RiwayatSanksi::lockForUpdate()->find($banding->id_riwayat_sanksi);

            // SD: tolak(alasan_penolakan)
            $banding->tolak($alasanPenolakan);

            // SD: berlakukan() → suspend → hentikanTurnamenAktif → tindakLanjuti → notifikasi
            $tindakan = $sanksi && $sanksi->status_sanksi === RiwayatSanksi::STATUS_MENUNGGU_BANDING
                ? $this->masaBanding->berlakukanTindakan($banding->id_user, $sanksi)
                : ['turnamen_dihentikan' => [], 'jumlah_laporan_ditindaklanjuti' => 0];

            return [
                'id_banding_turnamen' => $banding->id_banding_turnamen,
                'status_banding' => $banding->status_banding,
                'alasan_penolakan' => $banding->alasan_penolakan,
                'id_user' => $banding->id_user,
                'sanksi' => $sanksi?->fresh()->format(),
            ] + $tindakan;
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