<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\AnggotaKomunitas;
use App\Models\Komunitas;
use App\Models\Player;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;

/**
 * Fase 3 PB-03 — Jelajah Komunitas (US04–US07, R12.01–R12.04, R12.09).
 * SD Jelajahi Komunitas (KomunitasController).
 * Endpoint di sini publik: Guest dan Player sama-sama bisa melihat daftar & profil (R12.01).
 * Jika request membawa token Player, status keanggotaannya ikut dikirim.
 */
class KomunitasController extends Controller
{
    private const PER_HALAMAN = 20;

    /**
     * GET /komunitas?page=
     * Class Player: lihatDaftarKomunitas() — daftar komunitas Aktif + Komunitas Populer (halaman pertama).
     */
    public function lihatDaftarKomunitas(Request $request)
    {
        $daftarKomunitas = Komunitas::aktif()
            ->denganRingkasan()
            ->orderByDesc('komunitas.tanggal_publikasi')
            ->orderByDesc('komunitas.id_komunitas')
            ->paginate(self::PER_HALAMAN);

        // SD: komunitasPopuler() — cukup dikirim di halaman pertama
        $daftarKomunitasPopuler = $daftarKomunitas->currentPage() === 1
            ? Komunitas::komunitasPopuler()->values()
            : null;

        return response()->json([
            'success' => true,
            'message' => $daftarKomunitas->total() > 0
                ? 'Daftar komunitas berhasil diambil.'
                : 'Belum ada komunitas.',
            'data' => [
                'komunitas_populer' => $daftarKomunitasPopuler,
                'komunitas' => $daftarKomunitas->items(),
            ],
            'meta' => $this->metaHalaman($daftarKomunitas),
        ]);
    }

    /**
     * GET /komunitas/cari?keyword=&page=
     * Class Player: cariKomunitas(keyword) — berdasarkan nama ATAU tujuan, hanya Aktif (R12.03, R12.09).
     */
    public function cariKomunitas(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'keyword' => ['required', 'string', 'max:100'],
        ], [
            'keyword.required' => 'Kata kunci pencarian wajib diisi.',
            'keyword.max' => 'Kata kunci pencarian maksimal 100 karakter.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $keyword = '%' . addcslashes(trim((string) $request->query('keyword')), '%_\\') . '%';

        $hasilPencarian = Komunitas::aktif()
            ->denganRingkasan()
            ->where(fn ($q) => $q->where('pk.nama_komunitas', 'like', $keyword)
                ->orWhere('pk.tujuan_komunitas', 'like', $keyword))
            ->orderBy('pk.nama_komunitas')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        return response()->json([
            'success' => true,
            'message' => $hasilPencarian->total() > 0
                ? 'Hasil pencarian komunitas berhasil diambil.'
                : 'Komunitas tidak ditemukan.',
            'data' => $hasilPencarian->items(),
            'meta' => $this->metaHalaman($hasilPencarian),
        ]);
    }

    /**
     * GET /komunitas/{id}
     * Class Player: lihatProfilKomunitas(id_komunitas) — R12.01, R12.02.
     * Profil: nama, tujuan, logo & deskripsi, jumlah anggota, tanggal dibuat, pembuat, daftar Admin Komunitas.
     * Anggota aktif diarahkan ke beranda (arahkan_ke_beranda = true).
     */
    public function lihatProfilKomunitas(Request $request, $id)
    {
        // SD: find(id_komunitas)
        $komunitas = Komunitas::aktif()
            ->denganRingkasan()
            ->where('komunitas.id_komunitas', $id)
            ->first();

        if (!$komunitas) {
            return response()->json(['success' => false, 'message' => 'Komunitas tidak ditemukan.'], 404);
        }

        $pembuat = Player::with('user:id_user,username')->find($komunitas->id_player_pembuat);

        // SD: getAdminKomunitas(id_komunitas)
        $daftarAdminKomunitas = AnggotaKomunitas::getAdminKomunitas($komunitas->id_komunitas);

        // SD: cekKeanggotaan(id_komunitas, id_player) — hanya jika request membawa token Player
        $player = auth('sanctum')->user()?->player;
        $dataKeanggotaan = $player
            ? AnggotaKomunitas::cekKeanggotaan($komunitas->id_komunitas, $player->id_player)
            : null;
        $statusKeanggotaan = $this->statusKeanggotaan($player, $dataKeanggotaan);

        return response()->json([
            'success' => true,
            'message' => 'Profil komunitas berhasil diambil.',
            'data' => [
                'id_komunitas' => $komunitas->id_komunitas,
                'nama_komunitas' => $komunitas->nama_komunitas,
                'tujuan_komunitas' => $komunitas->tujuan_komunitas,
                'logo_url' => $komunitas->logo_url,
                'deskripsi' => $komunitas->deskripsi,
                'jumlah_anggota' => (int) $komunitas->jumlah_anggota,
                'tanggal_dibuat' => $komunitas->tanggal_publikasi?->toDateTimeString(),
                'pembuat' => $this->ringkasPlayer($pembuat),
                'admin_komunitas' => $daftarAdminKomunitas
                    ->map(fn ($a) => $this->ringkasPlayer($a->player))
                    ->values(),
                'jumlah_admin' => $daftarAdminKomunitas->count(),
                'maks_admin' => AnggotaKomunitas::MAKS_ADMIN,
                'keanggotaan' => [
                    // tamu | bukan_anggota | anggota | dikeluarkan
                    'status' => $statusKeanggotaan,
                    'role_komunitas' => $statusKeanggotaan === 'anggota' ? $dataKeanggotaan->role_komunitas : null,
                    'arahkan_ke_beranda' => $statusKeanggotaan === 'anggota',
                    'bisa_bergabung' => $statusKeanggotaan === 'bukan_anggota',
                    'pesan' => match ($statusKeanggotaan) {
                        'tamu' => 'Login untuk bergabung dan melihat beranda komunitas.',
                        'dikeluarkan' => 'Kamu telah dikeluarkan dan tidak dapat bergabung kembali ke komunitas ini.',
                        default => null,
                    },
                ],
            ],
        ]);
    }

    private function statusKeanggotaan(?Player $player, ?AnggotaKomunitas $anggota): string
    {
        if (!$player) {
            return 'tamu';
        }

        return match ($anggota?->status_anggota) {
            AnggotaKomunitas::STATUS_AKTIF => 'anggota',
            AnggotaKomunitas::STATUS_DIKELUARKAN => 'dikeluarkan',
            default => 'bukan_anggota', // belum pernah bergabung atau sudah Keluar (boleh bergabung lagi)
        };
    }

    private function ringkasPlayer(?Player $player): ?array
    {
        if (!$player) {
            return null;
        }

        return [
            'id_player' => $player->id_player,
            'username' => $player->user?->username,
            'avatar_url' => $player->avatar ? asset('storage/' . $player->avatar) : null,
        ];
    }

    private function metaHalaman($halaman): array
    {
        return [
            'halaman' => $halaman->currentPage(),
            'per_halaman' => $halaman->perPage(),
            'total' => $halaman->total(),
            'halaman_terakhir' => $halaman->lastPage(),
        ];
    }
}