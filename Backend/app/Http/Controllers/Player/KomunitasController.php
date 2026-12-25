<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\AnggotaKomunitas;
use App\Models\Komunitas;
use App\Models\LaporanObjek;
use App\Models\Player;
use App\Models\PostingKomunitas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Fase 3 PB-03 — Jelajah Komunitas (US04–US07, R12.01–R12.04, R12.09, R12.11, R12.12).
 * Fase 3 PB-04 — Keanggotaan Komunitas (R12.05–R12.08, R12.10, R13.04, R13.06).
 * Fase 3 PB-01 — Komunitas Saya: lihatKomunitasDiikuti (dipindah dari PengajuanKomunitasController sesuai SD revisi).
 * Fase 3 PB-05 — Beranda Komunitas (R12.02, R14.01); PB-07 — tag anggota di beranda (R14.08); PB-08 — sorot.
 * SD Jelajahi Komunitas, SD Bergabung Komunitas, SD Keluar Komunitas, SD Posting Komunitas (KomunitasController).
 * Daftar, cari, dan profil bersifat publik (Guest & Player). Jika request membawa token Player,
 * status keanggotaannya ikut dikirim. Gabung, keluar, dan daftar anggota wajib login.
 */
class KomunitasController extends Controller
{
    private const PER_HALAMAN = 20;

    /**
     * GET /komunitas-saya
     * Class Player: lihatKomunitasDiikuti() — tab "Komunitas diikuti" (komunitas Aktif yang diikuti).
     * F3-US56: tiap komunitas membawa jumlah_posting_baru untuk badge (R12.10).
     */
    public function lihatKomunitasDiikuti(Request $request)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $daftarKomunitasDiikuti = Player::lihatKomunitasDiikuti($player->id_player, null);

        // SD: hitungPostingBaru(daftar_id_komunitas, id_player) — F3-US56, R12.10 (1 query)
        $daftarJumlahPostingBaru = PostingKomunitas::hitungPostingBaru(
            $daftarKomunitasDiikuti['data']->pluck('id_komunitas')->all(),
            $player->id_player
        );
        $daftarKomunitasDiikuti['data']->each(
            fn ($k) => $k->setAttribute('jumlah_posting_baru', $daftarJumlahPostingBaru[$k->id_komunitas] ?? 0)
        );

        return response()->json([
            'success' => true,
            'message' => $daftarKomunitasDiikuti['total'] > 0
                ? 'Daftar komunitas diikuti berhasil diambil.'
                : 'Kamu belum mengikuti komunitas.',
            'data' => $daftarKomunitasDiikuti['data']->values(),
            'meta' => ['total' => $daftarKomunitasDiikuti['total']],
        ]);
    }

    /**
     * GET /komunitas?urutan=populer|terbaru|terlama|anggota_terbanyak&page=
     * Class Player: lihatDaftarKomunitas(urutan) — daftar komunitas Aktif (R12.11, bawaan Populer)
     * + Komunitas Populer (halaman pertama). Setiap kartu membawa flag baru (R12.12).
     */
    public function lihatDaftarKomunitas(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'urutan' => ['nullable', 'string', Rule::in(Komunitas::DAFTAR_URUTAN)],
        ], [
            'urutan.in' => 'Urutan tidak valid.',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }
        $urutan = $request->query('urutan') ?: Komunitas::URUTAN_POPULER;

        // SD: where(status_komunitas = 'Aktif')->orderBy(urutan)
        $daftarKomunitas = Komunitas::aktif()
            ->denganRingkasan()
            ->urutkan($urutan)
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        // SD: komunitasPopuler() — cukup dikirim di halaman pertama
        $daftarKomunitasPopuler = $daftarKomunitas->currentPage() === 1
            ? Komunitas::komunitasPopuler()->values()
            : null;

        // Revisi Sprint 3 (R12.13): penanda sudah_bergabung untuk Player yang login
        $daftarKomunitasDiikuti = $this->daftarKomunitasDiikuti();
        $this->tandaiSudahBergabung($daftarKomunitas->getCollection(), $daftarKomunitasDiikuti);
        if ($daftarKomunitasPopuler) {
            $this->tandaiSudahBergabung($daftarKomunitasPopuler, $daftarKomunitasDiikuti);
        }

        return response()->json([
            'success' => true,
            'message' => $daftarKomunitas->total() > 0
                ? 'Daftar komunitas berhasil diambil.'
                : 'Belum ada komunitas.',
            'data' => [
                'komunitas_populer' => $daftarKomunitasPopuler,
                'komunitas' => $daftarKomunitas->items(),
            ],
            'meta' => $this->metaHalaman($daftarKomunitas) + ['urutan' => $urutan],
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

        // Revisi Sprint 3 (R12.13): penanda sudah_bergabung untuk Player yang login
        $this->tandaiSudahBergabung($hasilPencarian->getCollection(), $this->daftarKomunitasDiikuti());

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
                // Fase 3 PB-10: menu ⋯ Laporkan Komunitas (anggota bukan Admin Komunitas) + keterangan R15.06
                'laporan' => LaporanObjekController::infoLaporan(
                    LaporanObjek::JENIS_KOMUNITAS,
                    $komunitas->id_komunitas,
                    $player?->id_player,
                    $statusKeanggotaan === 'anggota' && $dataKeanggotaan->role_komunitas !== AnggotaKomunitas::ROLE_ADMIN
                ),
            ],
        ]);
    }

    /**
     * POST /komunitas/{id}/gabung
     * Class Player: gabungKomunitas(id_komunitas) — langsung jadi anggota tanpa persetujuan (R12.05, R12.06).
     */
    public function gabungKomunitas(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $hasil = DB::transaction(function () use ($id, $player) {
            // Kunci baris komunitas agar klik ganda / request bersamaan tidak membuat data dobel
            $komunitas = Komunitas::aktif()->lockForUpdate()->find($id);
            if (!$komunitas) {
                return null;
            }

            // SD: pernahDikeluarkan(id_komunitas, id_player) — R13.06
            if (AnggotaKomunitas::pernahDikeluarkan($komunitas->id_komunitas, $player->id_player)) {
                return 'Kamu telah dikeluarkan dan tidak dapat bergabung kembali ke komunitas ini.';
            }

            // SD: cekKeanggotaan(id_komunitas, id_player)
            $anggota = AnggotaKomunitas::cekKeanggotaan($komunitas->id_komunitas, $player->id_player);
            if ($anggota?->status_anggota === AnggotaKomunitas::STATUS_AKTIF) {
                return 'Kamu sudah menjadi anggota komunitas ini.';
            }

            // SD: gabung(id_komunitas, id_player) — R12.05
            return AnggotaKomunitas::gabung($komunitas->id_komunitas, $player->id_player);
        });

        if ($hasil === null) {
            return $this->komunitasTidakDitemukan();
        }
        if (is_string($hasil)) {
            return response()->json(['success' => false, 'message' => $hasil], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Kamu berhasil bergabung ke komunitas.',
            'data' => [
                'id_komunitas' => $hasil->id_komunitas,
                'role_komunitas' => $hasil->role_komunitas,
                'status_anggota' => $hasil->status_anggota,
                'tanggal_bergabung' => $hasil->tanggal_bergabung?->toDateTimeString(),
                'jumlah_anggota' => Komunitas::find($hasil->id_komunitas)->anggotaAktif()->count(),
                'arahkan_ke_beranda' => true,
            ],
        ]);
    }

    /**
     * POST /komunitas/{id}/keluar
     * Class Player: keluarKomunitas(id_komunitas) — R12.07, R13.04.
     * Satu transaksi:
     *   1. adminTerakhir() → jika masih ada anggota lain, angkatAdminPengganti()
     *   2. keluar()
     *   3. jika ia satu-satunya anggota → komunitas arsipkan()
     */
    public function keluarKomunitas(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $hasil = DB::transaction(function () use ($id, $player) {
            $komunitas = Komunitas::aktif()->lockForUpdate()->find($id);
            if (!$komunitas) {
                return null;
            }

            // SD: cekKeanggotaan(id_komunitas, id_player)
            $anggota = AnggotaKomunitas::cekKeanggotaan($komunitas->id_komunitas, $player->id_player);
            if ($anggota?->status_anggota !== AnggotaKomunitas::STATUS_AKTIF) {
                return 'Kamu bukan anggota komunitas ini.';
            }

            $adminPengganti = null;

            // SD: adminTerakhir(id_komunitas, id_player) — R13.04
            if (AnggotaKomunitas::adminTerakhir($komunitas->id_komunitas, $player->id_player)) {
                // SD: angkatAdminPengganti(id_komunitas, id_player) — null jika tidak ada anggota lain
                $adminPengganti = AnggotaKomunitas::angkatAdminPengganti($komunitas->id_komunitas, $player->id_player);
            }

            // SD: keluar()
            $anggota->keluar();

            // SD: arsipkan() — ia satu-satunya anggota
            $diarsipkan = !$komunitas->anggotaAktif()->exists();
            if ($diarsipkan) {
                $komunitas->arsipkan();
            }

            return [
                'id_komunitas' => $komunitas->id_komunitas,
                'status_komunitas' => $komunitas->status_komunitas,
                'diarsipkan' => $diarsipkan,
                'admin_pengganti' => $adminPengganti ? [
                    'id_player' => $adminPengganti->id_player,
                    'username' => $adminPengganti->player?->user?->username,
                ] : null,
            ];
        });

        if ($hasil === null) {
            return $this->komunitasTidakDitemukan();
        }
        if (is_string($hasil)) {
            return response()->json(['success' => false, 'message' => $hasil], 422);
        }

        $pesan = match (true) {
            $hasil['diarsipkan'] => 'Kamu telah keluar. Komunitas diarsipkan karena tidak ada anggota lain.',
            $hasil['admin_pengganti'] !== null => 'Kamu telah keluar. ' . $hasil['admin_pengganti']['username']
                . ' otomatis diangkat menjadi Admin Komunitas.',
            default => 'Kamu telah keluar dari komunitas.',
        };

        return response()->json([
            'success' => true,
            'message' => $pesan,
            'data' => $hasil,
        ]);
    }

    /**
     * GET /komunitas/{id}/anggota?keyword=&page=
     * Class Player: lihatDaftarAnggota(id_komunitas, keyword) — hanya anggota aktif yang boleh melihat (R12.02, R12.08).
     */
    public function lihatDaftarAnggota(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $validator = Validator::make($request->query(), [
            'keyword' => ['nullable', 'string', 'max:50'],
        ], [
            'keyword.max' => 'Kata kunci pencarian maksimal 50 karakter.',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $komunitas = Komunitas::aktif()->find($id);
        if (!$komunitas) {
            return $this->komunitasTidakDitemukan();
        }

        // SD: cekKeanggotaan(id_komunitas, id_player) — R12.02
        $anggotaSaya = AnggotaKomunitas::cekKeanggotaan($komunitas->id_komunitas, $player->id_player);
        if ($anggotaSaya?->status_anggota !== AnggotaKomunitas::STATUS_AKTIF) {
            return response()->json([
                'success' => false,
                'message' => 'Hanya anggota komunitas yang dapat melihat daftar anggota.',
            ], 403);
        }

        $keyword = trim((string) $request->query('keyword', ''));

        // SD: getDaftarAnggota(id_komunitas, keyword)
        $daftarAnggota = AnggotaKomunitas::getDaftarAnggota($komunitas->id_komunitas, $keyword)->withQueryString();

        return response()->json([
            'success' => true,
            'message' => $daftarAnggota->total() > 0
                ? 'Daftar anggota berhasil diambil.'
                : ($keyword !== '' ? 'Anggota tidak ditemukan.' : 'Belum ada anggota.'),
            'data' => collect($daftarAnggota->items())->map(fn ($a) => [
                'id_anggota_komunitas' => $a->id_anggota_komunitas,
                'id_player' => $a->id_player,
                'username' => $a->username,
                'avatar_url' => $a->avatar ? asset('storage/' . $a->avatar) : null,
                'role_komunitas' => $a->role_komunitas,
                'tanggal_bergabung' => $a->tanggal_bergabung?->toDateTimeString(),
            ])->values(),
            'meta' => [
                'halaman' => $daftarAnggota->currentPage(),
                'per_halaman' => $daftarAnggota->perPage(),
                'total' => $daftarAnggota->total(),
                'halaman_terakhir' => $daftarAnggota->lastPage(),
                'role_saya' => $anggotaSaya->role_komunitas,
                'jumlah_admin' => AnggotaKomunitas::jumlahAdmin($komunitas->id_komunitas),
                'maks_admin' => AnggotaKomunitas::MAKS_ADMIN,
            ],
        ]);
    }

    /**
     * GET /komunitas/{id}/beranda?page=&sorot=
     * Class Player: lihatBerandaKomunitas(id_komunitas, sorot) — SD Posting Komunitas (R12.02, R14.01).
     * Hanya anggota aktif. Posting terbaru di atas, 10 per halaman, tanpa pencarian.
     * Data ringkas komunitas (header beranda) hanya dikirim di halaman 1.
     * Halaman 1: perbaruiTerakhirDilihat → badge posting baru di Komunitas Saya hilang (R12.10).
     * sorot = id_posting dari Lihat Konten (Tinjau Laporan): hanya untuk Admin Komunitas, tidak disimpan.
     */
    public function lihatBerandaKomunitas(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $komunitas = Komunitas::aktif()->find($id);
        if (!$komunitas) {
            return $this->komunitasTidakDitemukan();
        }

        // SD: cekKeanggotaan(id_komunitas, id_player) — R12.02
        $dataKeanggotaan = AnggotaKomunitas::cekKeanggotaan($komunitas->id_komunitas, $player->id_player);
        if ($dataKeanggotaan?->status_anggota !== AnggotaKomunitas::STATUS_AKTIF) {
            return $this->bukanAnggota();
        }

        $halaman = max(1, (int) $request->query('page', 1));

        // SD: perbaruiTerakhirDilihat(id_komunitas, id_player) — hanya saat membuka beranda, bukan "Muat lebih banyak"
        if ($halaman === 1) {
            AnggotaKomunitas::perbaruiTerakhirDilihat($komunitas->id_komunitas, $player->id_player);
        }

        // sorot hanya diproses untuk Admin Komunitas (isAdmin); selain itu diabaikan
        $sorot = $dataKeanggotaan->role_komunitas === AnggotaKomunitas::ROLE_ADMIN
            ? (filter_var($request->query('sorot'), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) ?: null)
            : null;

        // SD: getBerandaKomunitas(id_komunitas, id_player, sorot)
        $daftarPosting = PostingKomunitas::getBerandaKomunitas($komunitas->id_komunitas, $player->id_player, $sorot);
        $postingDisorot = $sorot && $halaman === 1
            && collect($daftarPosting->items())->first()?->id_posting === $sorot;

        // R14.08: tag anggota untuk semua posting di halaman ini (1 query)
        $petaTag = PostingController::petaTagAnggota(
            $komunitas->id_komunitas,
            collect($daftarPosting->items())->pluck('isi_posting')
        );

        // Data penampil (R15.01, R15.05); khusus Admin Komunitas + jumlah laporan Menunggu per posting (1 query)
        $penampil = PostingController::penampil(
            $player->id_player,
            $dataKeanggotaan->role_komunitas,
            $dataKeanggotaan->role_komunitas === AnggotaKomunitas::ROLE_ADMIN
                ? PostingController::petaLaporanMenunggu(collect($daftarPosting->items())->pluck('id_posting')->all())
                : []
        );

        $halamanPertama = $daftarPosting->currentPage() === 1;
        $ringkasanKomunitas = $halamanPertama
            ? Komunitas::aktif()->denganRingkasan()->where('komunitas.id_komunitas', $komunitas->id_komunitas)->first()
            : null;

        return response()->json([
            'success' => true,
            'message' => $daftarPosting->total() > 0
                ? 'Beranda komunitas berhasil diambil.'
                : 'Belum ada posting di komunitas ini.',
            'data' => [
                'komunitas' => $ringkasanKomunitas ? [
                    'id_komunitas' => $ringkasanKomunitas->id_komunitas,
                    'nama_komunitas' => $ringkasanKomunitas->nama_komunitas,
                    'tujuan_komunitas' => $ringkasanKomunitas->tujuan_komunitas,
                    'logo_url' => $ringkasanKomunitas->logo_url,
                    'deskripsi' => $ringkasanKomunitas->deskripsi,
                    'jumlah_anggota' => (int) $ringkasanKomunitas->jumlah_anggota,
                ] : null,
                'keanggotaan' => [
                    'role_komunitas' => $dataKeanggotaan->role_komunitas,
                    'tanggal_bergabung' => $dataKeanggotaan->tanggal_bergabung?->toDateTimeString(),
                ],
                 // Fase 3 PB-10: menu ⋯ Laporkan Komunitas di header beranda + keterangan R15.06 (halaman 1)
                    'laporan' => $halamanPertama ? LaporanObjekController::infoLaporan(
                        LaporanObjek::JENIS_KOMUNITAS,
                        $komunitas->id_komunitas,
                        $player->id_player,
                        $dataKeanggotaan->role_komunitas !== AnggotaKomunitas::ROLE_ADMIN
                    ) : null,
                'posting' => collect($daftarPosting->items())
                    ->map(fn ($p) => PostingController::formatPosting($p, $petaTag, $penampil))
                    ->values(),
                // id_posting yang disematkan & disorot di urutan pertama (null bila tidak ada / sudah dihapus)
                'id_posting_disorot' => $postingDisorot ? $sorot : null,
            ],
            'meta' => $this->metaHalaman($daftarPosting),
        ]);
    }

    private function bukanAnggota()
    {
        return response()->json([
            'success' => false,
            'message' => 'Hanya anggota komunitas yang dapat melihat beranda komunitas.',
        ], 403);
    }

    private function bukanPlayer()
    {
        return response()->json(['success' => false, 'message' => 'Profil player tidak ditemukan.'], 403);
    }

    private function komunitasTidakDitemukan()
    {
        return response()->json(['success' => false, 'message' => 'Komunitas tidak ditemukan.'], 404);
    }

    /**
     * Revisi Sprint 3 (R12.13) — SD Jelajahi Komunitas: cekKeanggotaan(id_komunitas, id_player) → daftarKomunitasDiikuti.
     * Satu query: id komunitas tempat Player yang login menjadi anggota Aktif (tamu → kosong).
     */
    private function daftarKomunitasDiikuti(): array
    {
        $player = auth('sanctum')->user()?->player;
        if (!$player) {
            return [];
        }

        return AnggotaKomunitas::where('id_player', $player->id_player)
            ->where('status_anggota', AnggotaKomunitas::STATUS_AKTIF)
            ->pluck('id_komunitas')
            ->map(fn ($id) => (int) $id)
            ->flip()
            ->all();
    }

    /** Kartu komunitas: sudah_bergabung = true → FE menampilkan badge "✓ Bergabung" dan tombol Buka Komunitas. */
    private function tandaiSudahBergabung($daftarKomunitas, array $daftarKomunitasDiikuti): void
    {
        foreach ($daftarKomunitas as $komunitas) {
            $komunitas->setAttribute('sudah_bergabung', isset($daftarKomunitasDiikuti[(int) $komunitas->id_komunitas]));
        }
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