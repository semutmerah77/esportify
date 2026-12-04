<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\PengajuanKomunitas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Fase 3 PB-01 — Pengajuan Komunitas (US01–US03, R11.01–R11.06, R11.08).
 * SD Pengajuan Komunitas (PengajuanKomunitasController).
 */
class PengajuanKomunitasController extends Controller
{
    /** R11.08 */
    private const PESAN_BATAS = 'Kamu sudah memiliki 3 pengajuan komunitas yang menunggu verifikasi.';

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
    public function ajukanKomunitas(Request $request)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        // SD: validasiForm(nama_komunitas, tujuan_komunitas, setuju_ketentuan)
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

        $daftarPengajuan = PengajuanKomunitas::with('komunitas:id_komunitas,id_pengajuan_komunitas,status_komunitas')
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
        ];
    }

    private function bukanPlayer()
    {
        return response()->json(['success' => false, 'message' => 'Profil player tidak ditemukan.'], 403);
    }
}