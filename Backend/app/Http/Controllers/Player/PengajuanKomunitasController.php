<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\PengajuanKomunitas;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Fase 3 PB-01 & PB-17 — Pengajuan Komunitas dan Revisi Pengajuan Komunitas
 * (US01–US03, F3-US59; R11.01–R11.11). SD Pengajuan Komunitas & SD Revisi Pengajuan Komunitas.
 */
class PengajuanKomunitasController extends Controller
{
    /** R11.08 */
    private const PESAN_BATAS = 'Kamu sudah memiliki 3 pengajuan komunitas berstatus Menunggu atau Perlu Revisi.';

    /**
     * GET /pengajuan-komunitas/form
     * Class Player: lihatFormPengajuanKomunitas() — R11.08.
     * Dipanggil saat klik Buat Komunitas: form tidak dibuka jika sudah ada 3 pengajuan Menunggu.
     */
    public function lihatFormPengajuanKomunitas(Request $request)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        // SD: batasPengajuanTercapai(id_player)
        $bisaMengajukan = !PengajuanKomunitas::batasPengajuanTercapai($player->id_player);
        $jumlahMenunggu = PengajuanKomunitas::jumlahMenunggu($player->id_player);

        return response()->json([
            'success' => true,
            'message' => $bisaMengajukan ? 'Form pengajuan komunitas dapat dibuka.' : self::PESAN_BATAS,
            'data' => [
                'bisa_mengajukan' => $bisaMengajukan,
                'jumlah_menunggu' => $jumlahMenunggu,
                'maks_menunggu' => PengajuanKomunitas::MAKS_MENUNGGU,
            ],
        ]);
    }

    /**
     * POST /pengajuan-komunitas
     * Class Player: ajukanKomunitas(nama_komunitas, tujuan_komunitas, setuju_ketentuan) — R11.01–R11.03, R11.08.
     */
    #[BodyParameter('nama_komunitas', description: 'Maksimal 150 karakter; tidak boleh sama dengan komunitas aktif atau pengajuan Menunggu/Perlu Revisi.', required: true, type: 'string', example: 'Mabar Mobile Legends Jogja')]
    #[BodyParameter('tujuan_komunitas', description: 'Maksimal 1000 karakter.', required: true, type: 'string', example: 'Wadah mabar dan sparring.')]
    #[BodyParameter('setuju_ketentuan', description: 'Persetujuan Syarat dan Ketentuan, wajib true.', required: true, type: 'boolean', example: true)]
    public function ajukanKomunitas(Request $request)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        // SD: validasiFormPengajuan(data)
        if ($gagal = $this->validasiFormPengajuan($request)) {
            return $gagal;
        }

        // SD: batasPengajuanTercapai(id_player) — cek ulang di server (R11.08)
        if (PengajuanKomunitas::batasPengajuanTercapai($player->id_player)) {
            return response()->json(['success' => false, 'message' => self::PESAN_BATAS], 422);
        }

        $nama = trim((string) $request->input('nama_komunitas'));

        // SD: namaSudahDigunakan(nama_komunitas) — R11.03
        if (PengajuanKomunitas::namaSudahDigunakan($nama)) {
            return response()->json([
                'success' => false,
                'message' => 'Nama komunitas sudah digunakan.',
                'errors' => ['nama_komunitas' => ['Nama komunitas sudah digunakan.']],
            ], 422);
        }

        $pengajuan = PengajuanKomunitas::create([
            'id_player' => $player->id_player,
            'nama_komunitas' => $nama,
            'tujuan_komunitas' => trim((string) $request->input('tujuan_komunitas')),
            'status_pengajuan_komunitas' => PengajuanKomunitas::STATUS_MENUNGGU,
            'tanggal_pengajuan' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan komunitas berhasil dikirim dan menunggu verifikasi Admin.',
            'data' => $this->format($pengajuan),
        ], 201);
    }

    /**
     * GET /pengajuan-komunitas
     * Class Player: lihatStatusPengajuanKomunitas() — R11.05, R11.06. Terbaru di atas.
     */
    public function lihatStatusPengajuanKomunitas(Request $request)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        // R11.11: pengajuan Perlu Revisi yang lewat batas ditolak otomatis dulu (jaring pengaman scheduler)
        PengajuanKomunitas::tolakOtomatisKedaluwarsa($player->id_player);

        $daftarPengajuan = PengajuanKomunitas::with(['komunitas:id_komunitas,id_pengajuan_komunitas,status_komunitas', 'riwayatRevisi'])
            ->where('id_player', $player->id_player)
            ->orderByDesc('tanggal_pengajuan')
            ->orderByDesc('id_pengajuan_komunitas')
            ->get();

        return response()->json([
            'success' => true,
            'message' => $daftarPengajuan->isEmpty()
                ? 'Belum ada pengajuan komunitas.'
                : 'Status pengajuan komunitas berhasil diambil.',
            'data' => $daftarPengajuan->map(fn ($p) => $this->format($p))->values(),
        ]);
    }

    /**
     * GET /pengajuan-komunitas/{id}/revisi
     * Revisi Sprint 3 PB-17 — Class Player: lihatFormRevisiPengajuanKomunitas(id_pengajuan_komunitas) (F3-US59).
     * SD: find → batasRevisiTerlewati() → alt [lewat 30 hari] tolakOtomatis() / [masih dalam batas] tampilkanFormRevisi.
     */
    public function lihatFormRevisiPengajuanKomunitas(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        // SD: find(id_pengajuan_komunitas) — milik Player yang login, beserta riwayat revisi
        $pengajuan = $this->pengajuanMilik($id, $player->id_player);
        if (!$pengajuan) {
            return $this->tidakDitemukan();
        }

        if ($gagal = $this->cekBisaDirevisi($pengajuan)) {
            return $gagal;
        }

        return response()->json([
            'success' => true,
            'message' => 'Form revisi pengajuan komunitas dapat dibuka.',
            'data' => $this->format($pengajuan),
        ]);
    }

    /**
     * PUT /pengajuan-komunitas/{id}/revisi     body: { nama_komunitas, tujuan_komunitas, setuju_ketentuan }
     * Revisi Sprint 3 PB-17 — Class Player: revisiPengajuanKomunitas(id_pengajuan_komunitas, nama_komunitas,
     * tujuan_komunitas, setuju_ketentuan) (F3-US59, R11.03, R11.08, R11.10).
     * Status kembali Menunggu; tidak dihitung sebagai pengajuan baru.
     */
    #[BodyParameter('nama_komunitas', description: 'Maksimal 150 karakter; tidak boleh sama dengan komunitas aktif atau pengajuan Menunggu/Perlu Revisi.', required: true, type: 'string', example: 'Mabar Mobile Legends Jogja')]
    #[BodyParameter('tujuan_komunitas', description: 'Maksimal 1000 karakter.', required: true, type: 'string', example: 'Wadah mabar dan sparring.')]
    #[BodyParameter('setuju_ketentuan', description: 'Persetujuan Syarat dan Ketentuan, wajib true.', required: true, type: 'boolean', example: true)]
    public function revisiPengajuanKomunitas(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        // SD: validasiFormPengajuan(data)
        if ($gagal = $this->validasiFormPengajuan($request)) {
            return $gagal;
        }

        $nama = trim((string) $request->input('nama_komunitas'));
        $tujuan = trim((string) $request->input('tujuan_komunitas'));

        $hasil = DB::transaction(function () use ($id, $player, $nama, $tujuan) {
            $pengajuan = PengajuanKomunitas::where('id_player', $player->id_player)->lockForUpdate()->find($id);
            if (!$pengajuan) {
                return $this->tidakDitemukan();
            }
            if ($gagal = $this->cekBisaDirevisi($pengajuan)) {
                return $gagal;
            }

            // SD: namaSudahDigunakan(nama_komunitas) — pengajuan ini sendiri dikecualikan (R11.03)
            if (PengajuanKomunitas::namaSudahDigunakan($nama, $pengajuan->id_pengajuan_komunitas)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Nama komunitas sudah digunakan.',
                    'errors' => ['nama_komunitas' => ['Nama komunitas sudah digunakan.']],
                ], 422);
            }

            // SD: kirimUlangRevisi(nama_komunitas, tujuan_komunitas)
            $pengajuan->kirimUlangRevisi($nama, $tujuan);

            return $pengajuan;
        });

        if (!$hasil instanceof PengajuanKomunitas) {
            return $hasil;
        }

        // SD: menampilkanPopupBerhasil("Revisi pengajuan berhasil dikirim")
        return response()->json([
            'success' => true,
            'message' => 'Revisi pengajuan berhasil dikirim.',
            'data' => $this->format($hasil->fresh('riwayatRevisi')),
        ]);
    }

    /**
     * Pengajuan harus berstatus Perlu Revisi dan masih dalam batas revisi.
     * SD: batasRevisiTerlewati() → tolakOtomatis() → tampilkanInformasiError("Batas waktu revisi terlewati").
     */
    private function cekBisaDirevisi(PengajuanKomunitas $pengajuan)
    {
        if ($pengajuan->batasRevisiTerlewati()) {
            $pengajuan->tolakOtomatis();

            return response()->json([
                'success' => false,
                'message' => PengajuanKomunitas::ALASAN_TOLAK_OTOMATIS,
                'data' => $this->format($pengajuan->fresh('riwayatRevisi')),
            ], 422);
        }

        if ($pengajuan->status_pengajuan_komunitas !== PengajuanKomunitas::STATUS_PERLU_REVISI) {
            return response()->json([
                'success' => false,
                'message' => 'Pengajuan ini tidak sedang berstatus Perlu Revisi.',
                'data' => $this->format($pengajuan),
            ], 422);
        }

        return null;
    }

    /** SD: validasiFormPengajuan(data) — dipakai saat mengajukan dan saat mengirim ulang revisi (R11.02). */
    private function validasiFormPengajuan(Request $request)
    {
        $validator = Validator::make($request->all(), [
            'nama_komunitas' => ['required', 'string', 'max:150'],
            'tujuan_komunitas' => ['required', 'string', 'max:1000'],
            // R11.02: checkbox Syarat dan Ketentuan wajib dicentang (nilainya tidak disimpan)
            'setuju_ketentuan' => ['accepted'],
        ], [
            'nama_komunitas.required' => 'Nama komunitas wajib diisi.',
            'nama_komunitas.max' => 'Nama komunitas maksimal 150 karakter.',
            'tujuan_komunitas.required' => 'Tujuan komunitas wajib diisi.',
            'tujuan_komunitas.max' => 'Tujuan komunitas maksimal 1000 karakter.',
            'setuju_ketentuan.accepted' => 'Kamu wajib menyetujui Syarat dan Ketentuan.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        return null;
    }

    private function pengajuanMilik($id, int $idPlayer): ?PengajuanKomunitas
    {
        return ctype_digit((string) $id)
            ? PengajuanKomunitas::with('riwayatRevisi')->where('id_player', $idPlayer)->find((int) $id)
            : null;
    }

    private function tidakDitemukan()
    {
        return response()->json(['success' => false, 'message' => 'Pengajuan komunitas tidak ditemukan.'], 404);
    }

    private function format(PengajuanKomunitas $p): array
    {
        return [
            'id_pengajuan_komunitas' => $p->id_pengajuan_komunitas,
            'nama_komunitas' => $p->nama_komunitas,
            'tujuan_komunitas' => $p->tujuan_komunitas,
            'status_pengajuan_komunitas' => $p->status_pengajuan_komunitas,
            'alasan_penolakan' => $p->alasan_penolakan,
            'tanggal_pengajuan' => $p->tanggal_pengajuan?->toDateTimeString(),
            'tanggal_verifikasi' => $p->tanggal_verifikasi?->toDateTimeString(),
            // Disetujui: id komunitas untuk membuka berandanya
            'id_komunitas' => $p->relationLoaded('komunitas') ? $p->komunitas?->id_komunitas : null,
            // R11.06: pengajuan ditolak tidak bisa diubah, Player mengajukan ulang sebagai pengajuan baru
            'bisa_ajukan_ulang' => $p->status_pengajuan_komunitas === PengajuanKomunitas::STATUS_DITOLAK,
            // Revisi Sprint 3 PB-17 (R11.09–R11.11)
            'jumlah_revisi' => (int) $p->jumlah_revisi,
            'bisa_revisi' => $p->status_pengajuan_komunitas === PengajuanKomunitas::STATUS_PERLU_REVISI,
            'alasan_revisi' => $p->status_pengajuan_komunitas === PengajuanKomunitas::STATUS_PERLU_REVISI
                ? $p->riwayatRevisi->last()?->alasan_revisi
                : null,
            'revisi_diminta_pada' => $p->revisi_diminta_pada?->toDateTimeString(),
            'batas_revisi' => $p->status_pengajuan_komunitas === PengajuanKomunitas::STATUS_PERLU_REVISI
                ? $p->batasRevisi()?->toDateTimeString()
                : null,
            'diajukan_ulang_pada' => $p->diajukan_ulang_pada?->toDateTimeString(),
            'riwayat_revisi' => $p->relationLoaded('riwayatRevisi')
                ? $p->riwayatRevisi->map(fn ($r) => [
                    'revisi_ke' => $r->revisi_ke,
                    'alasan_revisi' => $r->alasan_revisi,
                    'tanggal_diminta' => $r->tanggal_diminta?->toDateTimeString(),
                ])->values()->all()
                : [],
        ];
    }

    private function bukanPlayer()
    {
        return response()->json(['success' => false, 'message' => 'Profil player tidak ditemukan.'], 403);
    }
}