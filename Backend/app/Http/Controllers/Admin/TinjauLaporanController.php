<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Controllers\Player\PostingController;
use App\Models\AnggotaKomunitas;
use App\Models\Komunitas;
use App\Models\LaporanObjek;
use App\Models\Notification;
use App\Models\PendaftaranTurnamen;
use App\Models\PengajuanTurnamen;
use App\Models\Player;
use App\Models\PostingKomunitas;
use App\Models\RiwayatSanksi;
use App\Models\Squad;
use App\Models\Turnamen;
use App\Models\User;
use App\Services\MasaBandingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Fase 3 PB-11 — Tinjauan Laporan oleh Admin Platform (US37–US40, US42; R15.07, R17.01–R17.05).
 * Fase 3 PB-12 — Sanksi dan Suspend Akun dari laporan (US41, US44–US48; R16.05, R17.06–R17.13).
 * SD Tinjau Laporan Komunitas, SD Tinjau Laporan Turnamen, SD Tinjau Laporan Akun (TinjauLaporanController).
 * Tanpa batas minimum laporan; daftar diurutkan dari jumlah pelapor terbanyak.
 * Sanksi hanya dijatuhkan dari laporan (sanksi manual lewat Kelola User dihapus).
 * Revisi (US v6 R17.03, R17.07): alasan penghentian & sanksi = kategori laporan terbanyak;
 * jika kategori terbanyak Lainnya, Admin Platform wajib mengisi keterangan_pelanggaran (maks 500).
 * Revisi SD 25/26: turnamen aktif milik akun yang di-suspend ikut dihentikan (tanpa konfirmasi tambahan).
 * Revisi PB-18/PB-19 (R17.04, R17.14–R17.18): Suspend bagi akun yang menyelenggarakan turnamen aktif mengikuti
 * masa banding turnamen 7 hari (MasaBandingService); hentikan komunitas memilih Admin yang disuspend.
 * SD Tinjau Laporan Turnamen/Komunitas/Akun memakai nama TinjauLaporanController.
 */
class TinjauLaporanController extends Controller
{
    public function __construct(private MasaBandingService $masaBanding)
    {
    }

    private const STATUS_TURNAMEN_DAPAT_DIHENTIKAN = ['pendaftaran', 'berlangsung', 'selesai'];

    private const PESAN_KETERANGAN_WAJIB = 'Keterangan pelanggaran wajib diisi';

    /**
     * GET /admin/laporan-objek/{jenis_objek}?page=
     * Class Admin: lihatDaftarLaporanObjek(jenis_objek) — tab Turnamen, Komunitas, Akun (R17.01).
     * Urut jumlah pelapor terbanyak, lalu laporan terakhir terbaru; tiap baris membawa kategori_terbanyak.
     */
    public function lihatDaftarLaporanObjek(Request $request, $jenisObjek)
    {
        // SD: getDaftarObjekTerlapor(jenis_objek)
        $daftarObjekTerlapor = LaporanObjek::getDaftarObjekTerlapor($jenisObjek);
        $item = collect($daftarObjekTerlapor->items());
        $ringkasan = $this->ringkasanObjek($jenisObjek, $item->pluck('id_objek')->map(fn ($id) => (int) $id)->all());

        return response()->json([
            'success' => true,
            'message' => $daftarObjekTerlapor->total() > 0
                ? 'Daftar laporan berhasil diambil.'
                : 'Belum ada laporan yang perlu ditinjau.',
            'data' => $item->map(fn ($l) => [
                'jenis_objek' => $jenisObjek,
                'id_objek' => (int) $l->id_objek,
                'jumlah_pelapor' => (int) $l->jumlah_pelapor,
                // Kolom "Kategori Terbanyak" pada daftar laporan
                'kategori_terbanyak' => $l->kategori_terbanyak,
                'laporan_pertama' => $l->laporan_pertama ? (string) $l->laporan_pertama : null,
                'laporan_terakhir' => $l->laporan_terakhir ? (string) $l->laporan_terakhir : null,
                'objek' => $ringkasan[(int) $l->id_objek] ?? null,
            ])->values(),
            'meta' => [
                'halaman' => $daftarObjekTerlapor->currentPage(),
                'per_halaman' => $daftarObjekTerlapor->perPage(),
                'total' => $daftarObjekTerlapor->total(),
                'halaman_terakhir' => $daftarObjekTerlapor->lastPage(),
                // Jumlah objek yang menunggu ditinjau per tab
                'jumlah_per_jenis' => $this->jumlahObjekMenungguPerJenis(),
            ],
        ]);
    }

    /**
     * GET /admin/laporan-objek/{jenis_objek}/{id_objek}?page=
     * Class Admin: lihatDetailLaporanObjek(jenis_objek, id_objek) — kartu objek + daftar laporan beserta bukti.
     * Akun: ditambah riwayat sanksi dan laporan sebelumnya yang sudah ditindaklanjuti (R17.09, tidak di-reset).
     */
    public function lihatDetailLaporanObjek(Request $request, $jenisObjek, $idObjek)
    {
        $idObjek = (int) $idObjek;

        // SD: getLaporanPerObjek(jenis_objek, id_objek)
        $daftarLaporan = LaporanObjek::getLaporanPerObjek($jenisObjek, $idObjek);
        if ($daftarLaporan->total() === 0) {
            return $this->tidakDitemukan('Tidak ada laporan yang menunggu untuk objek ini.');
        }

        // SD: find(id_objek)
        $objek = $this->kartuObjek($jenisObjek, $idObjek);

        // SD: getKategoriTerbanyak(jenis_objek, id_objek) — alasan tindakan (R17.03, R17.07)
        $kategoriTerbanyak = LaporanObjek::getKategoriTerbanyak($jenisObjek, $idObjek);

        $data = [
            'jenis_objek' => $jenisObjek,
            'id_objek' => $idObjek,
            'objek' => $objek,
            'kategori_terbanyak' => $kategoriTerbanyak,
            // true → tampilkan kolom keterangan pelanggaran (wajib, maks 500) di pop up Hentikan / form sanksi
            'wajib_keterangan' => $kategoriTerbanyak === LaporanObjek::KATEGORI_LAINNYA,
            'maks_keterangan' => LaporanObjek::MAKS_KETERANGAN,
            'jumlah_pelapor' => LaporanObjek::where('jenis_objek', $jenisObjek)
                ->where('id_objek', $idObjek)
                ->where('status_laporan', LaporanObjek::STATUS_MENUNGGU)
                ->distinct()
                ->count('id_pelapor'),
            // Kartu objek: tanggal laporan terakhir (R17.01)
            'laporan_terakhir' => LaporanObjek::where('jenis_objek', $jenisObjek)
                ->where('id_objek', $idObjek)
                ->where('status_laporan', LaporanObjek::STATUS_MENUNGGU)
                ->max('created_at'),
            'ringkasan_kategori' => LaporanObjek::getRingkasanKategori($jenisObjek, $idObjek)->values(),
            'laporan' => collect($daftarLaporan->items())->map(fn (LaporanObjek $l) => $l->format())->values(),
        ];

        // Info popup Hentikan: "Turnamen aktif yang diselenggarakan … ikut dihentikan" (SD 25, SD 26)
        if ($jenisObjek === LaporanObjek::JENIS_KOMUNITAS) {
            $data['turnamen_aktif_ikut_dihentikan'] = $this->turnamenAktifMilik(
                collect($objek['admin_komunitas'] ?? [])->pluck('id_user')->filter()->all()
            );
            // SD: getAdminKomunitas(id_komunitas) — dialog Hentikan: kotak centang, bawaan tercentang semua (R17.04)
            $data['daftar_admin'] = collect($objek['admin_komunitas'] ?? [])
                ->filter(fn ($a) => $a['id_user'])
                ->map(function ($a) {
                    $turnamenAktif = $this->turnamenAktifMilik([(int) $a['id_user']]);

                    return $a + [
                        'tercentang' => true,
                        'jumlah_turnamen_aktif' => count($turnamenAktif),
                        // true → disuspend lewat masa banding turnamen 7 hari
                        'masa_banding' => count($turnamenAktif) > 0,
                        // true → sudah dalam masa banding lain, tidak diberi sanksi kedua
                        'sedang_masa_banding' => $this->masaBanding->sedangMasaBanding((int) $a['id_user']),
                    ];
                })
                ->values();
        } elseif ($jenisObjek === LaporanObjek::JENIS_TURNAMEN) {
            $idPenyelenggara = $objek['penyelenggara']['id_user'] ?? null;
            $data['turnamen_aktif_ikut_dihentikan'] = $this->turnamenAktifMilik($idPenyelenggara ? [$idPenyelenggara] : [], $idObjek);
            // true → penyelenggara masih menyelenggarakan turnamen aktif → masa banding turnamen 7 hari
            $data['masa_banding'] = $idPenyelenggara
                ? Turnamen::getTurnamenAktifByPenyelenggara((int) $idPenyelenggara)->isNotEmpty()
                : false;
            $data['sedang_masa_banding'] = $idPenyelenggara
                ? $this->masaBanding->sedangMasaBanding((int) $idPenyelenggara)
                : false;
        }

        if ($jenisObjek === LaporanObjek::JENIS_AKUN) {
            // SD: getRiwayatSanksi(id_user)
            $riwayatSanksi = RiwayatSanksi::getRiwayatSanksi($idObjek);
            $pernahDitindak = $riwayatSanksi->isNotEmpty();

            $data['pernah_ditindak'] = $pernahDitindak;
            $data['riwayat_sanksi'] = $riwayatSanksi->map(fn (RiwayatSanksi $r) => $r->format())->values();
            // SD: alt [akun pernah ditindak] getLaporanSebelumnya('akun', id_user)
            $data['laporan_sebelumnya'] = $pernahDitindak
                ? LaporanObjek::getLaporanSebelumnya($jenisObjek, $idObjek)->map(fn (LaporanObjek $l) => $l->format())->values()
                : [];
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail laporan berhasil diambil.',
            'data' => $data,
            'meta' => [
                'halaman' => $daftarLaporan->currentPage(),
                'per_halaman' => $daftarLaporan->perPage(),
                'total' => $daftarLaporan->total(),
                'halaman_terakhir' => $daftarLaporan->lastPage(),
            ],
        ]);
    }

    /**
     * GET /admin/laporan-objek/{jenis_objek}/{id_objek}/objek?page=
     * Class Admin: lihatObjekTerlapor(jenis_objek, id_objek) — mode lihat saja, tombol aksi disembunyikan (R17.02).
     * Komunitas: beranda komunitas. Turnamen: detail pengajuan turnamen yang disetujui. Akun: profil Player.
     */
    public function lihatObjekTerlapor(Request $request, $jenisObjek, $idObjek)
    {
        $idObjek = (int) $idObjek;

        return match ($jenisObjek) {
            LaporanObjek::JENIS_KOMUNITAS => $this->lihatKomunitasTerlapor($idObjek),
            LaporanObjek::JENIS_TURNAMEN => $this->lihatTurnamenTerlapor($idObjek),
            default => $this->lihatAkunTerlapor($idObjek),
        };
    }

    /**
     * POST /admin/laporan-objek/komunitas/{id_komunitas}/hentikan
     * body: { keterangan_pelanggaran?, daftar_id_admin_disuspend?: int[] (id_user) }
     * Class Admin: hentikanKomunitas(id_komunitas, keterangan_pelanggaran, daftar_id_admin_disuspend) — R17.03, R17.04.
     * Alasan = kategori terbanyak; jika Lainnya, keterangan_pelanggaran wajib (maks 500).
     * Komunitas langsung Dihentikan (alasan & tanggal disimpan). Hanya Admin Komunitas yang dicentang
     * yang mendapat Suspend Selamanya (sumber Penghentian Komunitas):
     *   - menyelenggarakan turnamen aktif → masa banding turnamen 7 hari (Menunggu Banding, R17.14)
     *   - tidak → sanksi langsung berlaku + suspend.
     * daftar_id_admin_disuspend tidak dikirim → semua Admin Komunitas dicentang (bawaan); [] → tidak ada.
     * Laporan ditindaklanjuti, pelapor & seluruh anggota diberi notifikasi.
     */
    public function hentikanKomunitas(Request $request, $idKomunitas)
    {
        $keteranganPelanggaran = $this->keteranganPelanggaran($request);
        $daftarIdAdminDisuspend = $request->has('daftar_id_admin_disuspend')
            ? $request->input('daftar_id_admin_disuspend')
            : null;
        if ($daftarIdAdminDisuspend !== null
            && (!is_array($daftarIdAdminDisuspend) || collect($daftarIdAdminDisuspend)->contains(fn ($id) => !is_numeric($id)))) {
            return $this->gagalTindakan([422, 'Daftar Admin Komunitas tidak valid.',
                ['daftar_id_admin_disuspend' => ['Daftar Admin Komunitas tidak valid.']]]);
        }

        $hasil = DB::transaction(function () use ($idKomunitas, $keteranganPelanggaran, $daftarIdAdminDisuspend) {
            $komunitas = Komunitas::with('pengajuan:id_pengajuan_komunitas,nama_komunitas')
                ->lockForUpdate()
                ->find($idKomunitas);
            if (!$komunitas) {
                return [404, 'Komunitas tidak ditemukan.'];
            }
            if ($komunitas->status_komunitas !== Komunitas::STATUS_AKTIF) {
                return [422, 'Komunitas sudah tidak aktif dan tidak dapat dihentikan.'];
            }

            // SD: getKategoriTerbanyak('komunitas', id_komunitas) — dihitung ulang di server
            $kategoriTerbanyak = LaporanObjek::getKategoriTerbanyak(LaporanObjek::JENIS_KOMUNITAS, $komunitas->id_komunitas);
            if ($kategoriTerbanyak === null) {
                return [422, 'Laporan untuk komunitas ini sudah ditinjau.'];
            }

            // SD: validasiKeterangan(kategoriTerbanyak, keterangan_pelanggaran)
            if (!$this->validasiKeteranganPelanggaran($kategoriTerbanyak, $keteranganPelanggaran)) {
                return [422, self::PESAN_KETERANGAN_WAJIB, ['keterangan_pelanggaran' => [self::PESAN_KETERANGAN_WAJIB]]];
            }
            $alasan = $this->alasanSanksi($kategoriTerbanyak, $keteranganPelanggaran);

            // Admin Komunitas yang dicentang (harus Admin aktif komunitas ini)
            $daftarAdmin = AnggotaKomunitas::getAdminKomunitas($komunitas->id_komunitas)
                ->filter(fn ($a) => $a->player?->id_user);
            $idAdminValid = $daftarAdmin->pluck('player.id_user')->map(fn ($id) => (int) $id);
            $idDipilih = $daftarIdAdminDisuspend === null
                ? $idAdminValid
                : collect($daftarIdAdminDisuspend)->map(fn ($id) => (int) $id)->unique()->values();
            if ($idDipilih->diff($idAdminValid)->isNotEmpty()) {
                return [422, 'Hanya Admin Komunitas dari komunitas ini yang dapat dipilih.',
                    ['daftar_id_admin_disuspend' => ['Hanya Admin Komunitas dari komunitas ini yang dapat dipilih.']]];
            }

            // SD: hentikan() — status Dihentikan, alasan_penghentian, tanggal_dihentikan
            $komunitas->hentikan($alasan);

            // SD: loop [Untuk setiap Admin Komunitas yang dipilih] — Suspend Selamanya, sumber Penghentian Komunitas
            $adminDisuspend = [];
            $adminMasaBanding = [];
            $adminDilewati = [];
            $turnamenDihentikan = [];
            foreach ($daftarAdmin as $admin) {
                $idUser = (int) $admin->player->id_user;
                if (!$idDipilih->contains($idUser)) {
                    continue;
                }
                $ringkas = ['id_user' => $idUser, 'username' => $admin->player->user?->username];

                // Akun yang sudah dalam masa banding turnamen tidak diberi sanksi kedua
                if ($this->masaBanding->sedangMasaBanding($idUser)) {
                    $adminDilewati[] = $ringkas;
                    continue;
                }

                $tindakan = $this->masaBanding->jatuhkanSuspend(
                    $idUser,
                    RiwayatSanksi::SUSPEND_SELAMANYA,
                    $alasan,
                    RiwayatSanksi::SUMBER_PENGHENTIAN_KOMUNITAS
                );
                if ($tindakan['masa_banding']) {
                    $adminMasaBanding[] = $ringkas + [
                        'batas_banding' => $tindakan['sanksi']['batas_banding'],
                        'turnamen_dalam_peninjauan' => $tindakan['turnamen_dalam_peninjauan'],
                    ];
                } else {
                    $adminDisuspend[] = $ringkas;
                    $turnamenDihentikan = array_merge($turnamenDihentikan, $tindakan['turnamen_dihentikan']);
                }
            }

            // SD: tindakLanjuti('komunitas', id_objek) → buatNotifikasiLaporanDitindaklanjuti(daftarPelapor)
            $daftarPelapor = LaporanObjek::tindakLanjuti(LaporanObjek::JENIS_KOMUNITAS, $komunitas->id_komunitas);
            Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);

            // SD: buatNotifikasiKomunitasDihentikan(komunitas, daftarAnggota) — seluruh anggota (R16.10)
            $daftarAnggota = AnggotaKomunitas::with('player:id_player,id_user')
                ->where('id_komunitas', $komunitas->id_komunitas)
                ->where('status_anggota', AnggotaKomunitas::STATUS_AKTIF)
                ->get()
                ->pluck('player.id_user')
                ->filter();
            Notification::buatNotifikasiKomunitasDihentikan($komunitas, $daftarAnggota);

            return [
                'id_komunitas' => $komunitas->id_komunitas,
                'status_komunitas' => $komunitas->status_komunitas,
                'alasan' => $alasan,
                'tanggal_dihentikan' => $komunitas->tanggal_dihentikan?->toDateTimeString(),
                'admin_disuspend' => $adminDisuspend,
                'admin_masa_banding' => $adminMasaBanding,
                'admin_dilewati' => $adminDilewati,
                'turnamen_dihentikan' => $turnamenDihentikan,
                'jumlah_laporan_ditindaklanjuti' => $daftarPelapor->count(),
                'jumlah_anggota_diberi_tahu' => $daftarAnggota->count(),
            ];
        });

        if (isset($hasil[0])) {
            return $this->gagalTindakan($hasil);
        }

        return response()->json([
            'success' => true,
            'message' => 'Komunitas berhasil dihentikan',
            'data' => $hasil,
        ]);
    }

    /**
     * POST /admin/laporan-objek/turnamen/{id_turnamen}/hentikan     body: { keterangan_pelanggaran? }
     * Class Admin: hentikanTurnamen(id_turnamen, keterangan_pelanggaran) — R17.03, R17.05, R17.14.
     * Alasan = kategori terbanyak; jika Lainnya, keterangan_pelanggaran wajib (maks 500).
     * Penyelenggara mendapat Suspend Selamanya (sumber Laporan Turnamen):
     *   - masih menyelenggarakan turnamen aktif → masa banding turnamen 7 hari: sanksi Menunggu Banding,
     *     turnamen aktif Dalam Peninjauan, laporan Menunggu Banding, notifikasi form banding (popup
     *     "Turnamen masuk masa banding 7 hari");
     *   - tidak (turnamen yang dilaporkan sudah selesai) → langsung berlaku tanpa masa banding (R17.14):
     *     suspend, laporan ditindaklanjuti, notifikasi pelapor. Turnamen yang dilaporkan tetap 'selesai'
     *     (tidak diubah menjadi 'dihentikan', R17.05).
     */
    public function hentikanTurnamen(Request $request, $idTurnamen)
    {
        $keteranganPelanggaran = $this->keteranganPelanggaran($request);

        $hasil = DB::transaction(function () use ($idTurnamen, $keteranganPelanggaran) {
            $turnamen = Turnamen::with([
                    'pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara,nomor_telepon_penyelenggara',
                    'penyelenggara.player.user:id_user,username',
                ])
                ->lockForUpdate()
                ->find($idTurnamen);
            if (!$turnamen) {
                return [404, 'Turnamen tidak ditemukan.'];
            }
            if (!in_array($turnamen->status, self::STATUS_TURNAMEN_DAPAT_DIHENTIKAN, true)) {
                return [422, $turnamen->dalamPeninjauan()
                    ? 'Turnamen sedang dalam masa banding turnamen.'
                    : 'Turnamen sudah dibatalkan atau dihentikan.'];
            }

            // SD: getKategoriTerbanyak('turnamen', id_turnamen) — dihitung ulang di server
            $kategoriTerbanyak = LaporanObjek::getKategoriTerbanyak(LaporanObjek::JENIS_TURNAMEN, $turnamen->id_turnamen);
            if ($kategoriTerbanyak === null) {
                return [422, 'Laporan untuk turnamen ini sudah ditinjau.'];
            }

            // SD: validasiKeterangan(kategoriTerbanyak, keterangan_pelanggaran)
            if (!$this->validasiKeteranganPelanggaran($kategoriTerbanyak, $keteranganPelanggaran)) {
                return [422, self::PESAN_KETERANGAN_WAJIB, ['keterangan_pelanggaran' => [self::PESAN_KETERANGAN_WAJIB]]];
            }
            $alasan = $this->alasanSanksi($kategoriTerbanyak, $keteranganPelanggaran);

            $penyelenggara = $turnamen->penyelenggara?->player?->user;
            if (!$penyelenggara) {
                return [422, 'Penyelenggara turnamen tidak ditemukan.'];
            }
            if ($this->masaBanding->sedangMasaBanding($penyelenggara->id_user)) {
                return [422, MasaBandingService::PESAN_SEDANG_MASA_BANDING];
            }

            // SD: create(id_user, 'Suspend Selamanya', alasan, sumber = 'Laporan Turnamen') → masa banding / berlaku
            $tindakan = $this->masaBanding->jatuhkanSuspend(
                $penyelenggara->id_user,
                RiwayatSanksi::SUSPEND_SELAMANYA,
                $alasan,
                RiwayatSanksi::SUMBER_LAPORAN_TURNAMEN,
                [['jenis_objek' => LaporanObjek::JENIS_TURNAMEN, 'id_objek' => $turnamen->id_turnamen]]
            );

            return [
                'id_turnamen' => $turnamen->id_turnamen,
                'status' => $turnamen->fresh()->status,
                'alasan' => $alasan,
                'masa_banding' => $tindakan['masa_banding'],
                'penyelenggara' => [
                    'id_user' => (int) $penyelenggara->id_user,
                    'username' => $penyelenggara->username,
                ],
                'sanksi' => $tindakan['sanksi'],
                'turnamen_dalam_peninjauan' => $tindakan['turnamen_dalam_peninjauan'],
                'turnamen_dihentikan' => $tindakan['turnamen_dihentikan'],
                'jumlah_laporan_ditindaklanjuti' => $tindakan['jumlah_laporan_ditindaklanjuti'],
            ];
        });

        if (isset($hasil[0])) {
            return $this->gagalTindakan($hasil);
        }

        return response()->json([
            'success' => true,
            // Tanpa masa banding = turnamen yang dilaporkan sudah selesai: turnamen tetap selesai, akun langsung disuspend
            'message' => $hasil['masa_banding'] ? 'Turnamen masuk masa banding 7 hari' : 'Akun penyelenggara berhasil disuspend',
            'data' => $hasil,
        ]);
    }

    /**
     * POST /admin/laporan-objek/{jenis_objek}/{id_objek}/tolak
     * Class Admin: tolakLaporanObjek(jenis_objek, id_objek) — R15.07: tanpa notifikasi.
     */
    public function tolakLaporanObjek(Request $request, $jenisObjek, $idObjek)
    {
        $idObjek = (int) $idObjek;

        // SD: tolak(jenis_objek, id_objek)
        $jumlah = DB::transaction(fn () => LaporanObjek::tolak($jenisObjek, $idObjek));
        if ($jumlah === 0) {
            return $this->gagal('Laporan untuk objek ini sudah ditinjau.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Laporan ditolak.',
            'data' => [
                'jenis_objek' => $jenisObjek,
                'id_objek' => $idObjek,
                'jumlah_laporan_ditolak' => $jumlah,
            ],
        ]);
    }

    /**
     * GET /admin/laporan-objek/akun/{id_user}/turnamen-aktif   (alias lama: /form-sanksi)
     * Class Admin: cekTurnamenAktifAkun(id_user) — R17.07, R17.11, R17.14.
     * Menggantikan lihatFormSanksi: 4 tingkat sanksi + daftar turnamen aktif yang diselenggarakan akun.
     * Jika ada turnamen aktif dan Admin memilih Suspend, FE menampilkan konfirmasi kedua
     * (turnamen ikut dihentikan setelah masa banding turnamen 7 hari).
     */
    public function cekTurnamenAktifAkun(Request $request, $idUser)
    {
        $akun = User::whereKey($idUser)->whereHas('player')->first();
        if (!$akun) {
            return $this->tidakDitemukan('Akun tidak ditemukan.');
        }

        // SD: getTurnamenAktifByPenyelenggara(id_user)
        $daftarTurnamenAktif = Turnamen::getTurnamenAktifByPenyelenggara($akun->id_user);

        // Alasan sanksi = kategori terbanyak (R17.07)
        $kategoriTerbanyak = LaporanObjek::getKategoriTerbanyak(LaporanObjek::JENIS_AKUN, $akun->id_user);

        return response()->json([
            'success' => true,
            'message' => 'Turnamen aktif akun berhasil diambil.',
            'data' => [
                'id_user' => $akun->id_user,
                'username' => $akun->username,
                'status_akun' => $akun->status_akun,
                'suspend_berakhir' => $akun->suspend_berakhir?->toDateTimeString(),
                'tingkat_sanksi' => RiwayatSanksi::TINGKAT_SANKSI,
                'kategori_terbanyak' => $kategoriTerbanyak,
                'wajib_keterangan' => $kategoriTerbanyak === LaporanObjek::KATEGORI_LAINNYA,
                'maks_keterangan' => LaporanObjek::MAKS_KETERANGAN,
                // true → Suspend tidak dapat dijatuhkan sampai banding turnamen diputuskan
                'sedang_masa_banding' => $this->masaBanding->sedangMasaBanding($akun->id_user),
                'jumlah_turnamen_aktif' => $daftarTurnamenAktif->count(),
                'turnamen_aktif' => $daftarTurnamenAktif->map(fn (Turnamen $t) => [
                    'id_turnamen' => $t->id_turnamen,
                    'nama_turnamen' => $t->pengajuan?->nama_turnamen,
                    'status' => $t->status,
                ])->values(),
                'peringatan_turnamen' => $daftarTurnamenAktif->isNotEmpty()
                    ? 'Turnamen yang diselenggarakan akan ikut dihentikan setelah masa banding turnamen 7 hari'
                    : null,
            ],
        ]);
    }

    /**
     * POST /admin/laporan-objek/akun/{id_user}/sanksi
     * body: { tingkat_sanksi, keterangan_pelanggaran?, konfirmasi_hentikan_turnamen? }
     * Class Admin: jatuhkanSanksiLaporan(id_user, tingkat_sanksi, keterangan_pelanggaran) — R16.05, R17.06–R17.14.
     * Alasan = kategori terbanyak; jika Lainnya, keterangan_pelanggaran wajib (maks 500).
     * Peringatan: sanksi Berlaku + notifikasi alasan.
     * Suspend + turnamen aktif (konfirmasi kedua wajib): masa banding turnamen 7 hari — sanksi Menunggu Banding,
     *   turnamen Dalam Peninjauan, laporan Menunggu Banding, notifikasi form banding; akun tetap bisa login.
     * Suspend tanpa turnamen aktif: sanksi Berlaku, akun disuspend, laporan ditindaklanjuti.
     * Jabatan Admin Komunitas tidak dicabut.
     */
    public function jatuhkanSanksiLaporan(Request $request, $idUser)
    {
        $tingkatSanksi = $request->input('tingkat_sanksi');
        $keteranganPelanggaran = $this->keteranganPelanggaran($request);
        $konfirmasiTurnamen = $request->boolean('konfirmasi_hentikan_turnamen');

        $hasil = DB::transaction(function () use ($idUser, $tingkatSanksi, $keteranganPelanggaran, $konfirmasiTurnamen) {
            $akun = User::whereKey($idUser)->whereHas('player')->lockForUpdate()->first();
            if (!$akun) {
                return [404, 'Akun tidak ditemukan.'];
            }

            // SD: getKategoriTerbanyak('akun', id_user) — dihitung ulang di server
            $kategoriTerbanyak = LaporanObjek::getKategoriTerbanyak(LaporanObjek::JENIS_AKUN, $akun->id_user);
            if ($kategoriTerbanyak === null) {
                return [422, 'Laporan untuk akun ini sudah ditinjau.'];
            }

            // SD: validasiKeterangan(kategoriTerbanyak, keterangan_pelanggaran) + tingkat sanksi valid
            if ($gagal = $this->validasiSanksi($tingkatSanksi, $kategoriTerbanyak, $keteranganPelanggaran)) {
                return $gagal;
            }
            $alasan = $this->alasanSanksi($kategoriTerbanyak, $keteranganPelanggaran);

            if (!RiwayatSanksi::isSuspend($tingkatSanksi)) {
                // SD: alt [Peringatan] create(id_user, 'Peringatan', alasan) → status Berlaku
                $sanksi = RiwayatSanksi::create([
                    'id_user' => $akun->id_user,
                    'tingkat_sanksi' => $tingkatSanksi,
                    'alasan' => $alasan,
                    'tanggal_mulai' => now(),
                    'status_sanksi' => RiwayatSanksi::STATUS_BERLAKU,
                    'sumber' => RiwayatSanksi::SUMBER_LAPORAN_AKUN,
                ]);

                // SD: tindakLanjuti('akun', id_user) → buatNotifikasiPeringatan, buatNotifikasiLaporanDitindaklanjuti
                $daftarPelapor = LaporanObjek::tindakLanjuti(LaporanObjek::JENIS_AKUN, $akun->id_user);
                Notification::buatNotifikasiPeringatan($akun->id_user, $alasan);
                Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);

                return [
                    'id_user' => $akun->id_user,
                    'username' => $akun->username,
                    'status_akun' => $akun->status_akun,
                    'suspend_berakhir' => $akun->suspend_berakhir?->toDateTimeString(),
                    'masa_banding' => false,
                    'sanksi' => $sanksi->format(),
                    'turnamen_dalam_peninjauan' => [],
                    'turnamen_dihentikan' => [],
                    'jumlah_laporan_ditindaklanjuti' => $daftarPelapor->count(),
                ];
            }

            if ($this->masaBanding->sedangMasaBanding($akun->id_user)) {
                return [422, MasaBandingService::PESAN_SEDANG_MASA_BANDING];
            }

            // SD: cekTurnamenAktifAkun(id_user) — konfirmasi kedua wajib dikirim FE bila ada turnamen aktif
            $jumlahTurnamenAktif = Turnamen::getTurnamenAktifByPenyelenggara($akun->id_user)->count();
            if ($jumlahTurnamenAktif > 0 && !$konfirmasiTurnamen) {
                return [409, 'Turnamen yang diselenggarakan akan ikut dihentikan setelah masa banding turnamen. Konfirmasi terlebih dahulu.',
                    null, ['jumlah_turnamen_aktif' => $jumlahTurnamenAktif]];
            }

            // SD: create(id_user, tingkat_sanksi, alasan, sumber = 'Laporan Akun') → masa banding / berlaku
            $tindakan = $this->masaBanding->jatuhkanSuspend(
                $akun->id_user,
                $tingkatSanksi,
                $alasan,
                RiwayatSanksi::SUMBER_LAPORAN_AKUN,
                [['jenis_objek' => LaporanObjek::JENIS_AKUN, 'id_objek' => $akun->id_user]]
            );
            $akun->refresh();

            return [
                'id_user' => $akun->id_user,
                'username' => $akun->username,
                'status_akun' => $akun->status_akun,
                'suspend_berakhir' => $akun->suspend_berakhir?->toDateTimeString(),
                'masa_banding' => $tindakan['masa_banding'],
                'sanksi' => $tindakan['sanksi'],
                'turnamen_dalam_peninjauan' => $tindakan['turnamen_dalam_peninjauan'],
                'turnamen_dihentikan' => $tindakan['turnamen_dihentikan'],
                'jumlah_laporan_ditindaklanjuti' => $tindakan['jumlah_laporan_ditindaklanjuti'],
            ];
        });

        if (isset($hasil[0])) {
            return $this->gagalTindakan($hasil);
        }

        return response()->json([
            'success' => true,
            'message' => $hasil['masa_banding'] ? 'Akun masuk masa banding 7 hari' : 'Sanksi berhasil dijatuhkan',
            'data' => $hasil,
        ]);
    }

    // ==========================================================
    // Mode lihat saja (R17.02)
    // ==========================================================

    private function lihatKomunitasTerlapor(int $idKomunitas)
    {
        $komunitas = $this->kartuObjek(LaporanObjek::JENIS_KOMUNITAS, $idKomunitas);
        if (!$komunitas) {
            return $this->tidakDitemukan('Komunitas tidak ditemukan.');
        }

        // SD: getBerandaKomunitas(id_komunitas, null, null)
        $daftarPosting = PostingKomunitas::getBerandaKomunitas($idKomunitas, null, null);
        $petaTag = PostingController::petaTagAnggota($idKomunitas, collect($daftarPosting->items())->pluck('isi_posting'));

        return response()->json([
            'success' => true,
            'message' => 'Komunitas berhasil ditampilkan dalam mode lihat saja.',
            'data' => [
                'mode_lihat_saja' => true,
                'komunitas' => $komunitas,
                'posting' => collect($daftarPosting->items())
                    ->map(fn ($p) => PostingController::formatPosting($p, $petaTag, null))
                    ->values(),
            ],
            'meta' => [
                'halaman' => $daftarPosting->currentPage(),
                'per_halaman' => $daftarPosting->perPage(),
                'total' => $daftarPosting->total(),
                'halaman_terakhir' => $daftarPosting->lastPage(),
            ],
        ]);
    }

    /**
     * GET /admin/laporan-objek/komunitas/{id_komunitas}/anggota?keyword=&page=
     * Class Admin: lihatDaftarAnggotaKomunitas(id_komunitas, keyword) — PB-11 mode lihat saja (tab Anggota).
     * Read-only; format sama dengan GET /komunitas/{id}/anggota (versi Player) supaya komponen FE dipakai ulang.
     * Bisa dibuka untuk komunitas Aktif maupun Dihentikan. meta.role_saya selalu null (Admin Platform bukan anggota).
     */
    public function lihatDaftarAnggotaKomunitas(Request $request, $idKomunitas)
    {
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

        $komunitas = Komunitas::find((int) $idKomunitas);
        if (!$komunitas) {
            return $this->tidakDitemukan('Komunitas tidak ditemukan.');
        }

        $keyword = trim((string) $request->query('keyword', ''));

        // SD: getDaftarAnggota(id_komunitas, keyword) — Admin diurutkan di atas, 20 per halaman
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
                'mode_lihat_saja' => true,
                'halaman' => $daftarAnggota->currentPage(),
                'per_halaman' => $daftarAnggota->perPage(),
                'total' => $daftarAnggota->total(),
                'halaman_terakhir' => $daftarAnggota->lastPage(),
                'role_saya' => null,
                'jumlah_admin' => AnggotaKomunitas::jumlahAdmin($komunitas->id_komunitas),
                'maks_admin' => AnggotaKomunitas::MAKS_ADMIN,
                'keyword' => $keyword !== '' ? $keyword : null,
            ],
        ]);
    }

    private function lihatTurnamenTerlapor(int $idTurnamen)
    {
        $turnamen = Turnamen::find($idTurnamen);

        // SD: where(id_turnamen, status_pengajuan = 'Disetujui')
        $pengajuan = $turnamen
            ? PengajuanTurnamen::where('id_pengajuan', $turnamen->id_pengajuan)->where('status', 'Disetujui')->first()
            : null;
        if (!$pengajuan) {
            return $this->tidakDitemukan('Turnamen tidak ditemukan.');
        }

        // Sama dengan detail pengajuan di Admin (Kelola Pengajuan Turnamen), tanpa path KTP
        $pengajuan->load([
            'player.user',
            'game',
            'kota.provinsi',
            'sumberPendanaan',
            'pendanaan',
            'pembayaran',
            'sponsor',
            'rincian',
            'hadiahLainnya',
        ]);
        $pengajuan->makeHidden(['ktp']);

        return response()->json([
            'success' => true,
            'message' => 'Turnamen berhasil ditampilkan dalam mode lihat saja.',
            'data' => [
                'mode_lihat_saja' => true,
                'id_turnamen' => $turnamen->id_turnamen,
                'status_turnamen' => $turnamen->status,
                'pengajuan' => $pengajuan,
            ],
        ]);
    }

    private function lihatAkunTerlapor(int $idUser)
    {
        // SD: getProfilePlayer(id_player)
        $player = Player::with('user')->where('id_user', $idUser)->first();
        if (!$player) {
            return $this->tidakDitemukan('Akun tidak ditemukan.');
        }

        return response()->json([
            'success' => true,
            'message' => 'Profil Player berhasil ditampilkan dalam mode lihat saja.',
            'data' => [
                'mode_lihat_saja' => true,
                'id_user' => $player->id_user,
                'id_player' => $player->id_player,
                'username' => $player->user?->username,
                'avatar_url' => $player->avatar ? asset('storage/' . $player->avatar) : null,
                'bio' => $player->bio,
                'jenis_kelamin' => $player->jenis_kelamin,
                'status_akun' => $player->user?->status_akun,
                'suspend_berakhir' => $player->user?->suspend_berakhir?->toDateTimeString(),
                'squad' => Squad::getSquadByPlayer($player->id_player)->map(fn (Squad $squad) => [
                    'id_squad' => $squad->id_squad,
                    'kode_squad' => $squad->kode_squad,
                    'nama_squad' => $squad->nama_squad,
                    'logo_url' => $squad->logo_squad ? asset('storage/' . $squad->logo_squad) : null,
                ])->values(),
                'piala' => PendaftaranTurnamen::getPrestasiByPlayer($player->id_player),
            ],
        ]);
    }

    // ==========================================================
    // Helper
    // ==========================================================

    /** Kartu objek pada detail laporan. */
    private function kartuObjek(string $jenisObjek, int $idObjek): ?array
    {
        return $this->ringkasanObjek($jenisObjek, [$idObjek])[$idObjek] ?? null;
    }

    /** Ringkasan objek untuk banyak id sekaligus (tanpa N+1). Kunci: id_objek. */
    private function ringkasanObjek(string $jenisObjek, array $daftarId): array
    {
        if (!$daftarId) {
            return [];
        }

        if ($jenisObjek === LaporanObjek::JENIS_KOMUNITAS) {
            $daftarAdmin = AnggotaKomunitas::with('player.user:id_user,username')
                ->whereIn('id_komunitas', $daftarId)
                ->where('role_komunitas', AnggotaKomunitas::ROLE_ADMIN)
                ->where('status_anggota', AnggotaKomunitas::STATUS_AKTIF)
                ->orderBy('tanggal_bergabung')
                ->get()
                ->groupBy('id_komunitas');

            $daftarKomunitas = Komunitas::denganRingkasan()
                ->whereIn('komunitas.id_komunitas', $daftarId)
                ->get();
            // Pembuat komunitas (tab Tentang: "Dibuat oleh @username") — satu query untuk semua komunitas
            $daftarPembuat = Player::with('user:id_user,username')
                ->whereIn('id_player', $daftarKomunitas->pluck('id_player_pembuat')->filter()->unique())
                ->get()
                ->keyBy('id_player');

            return $daftarKomunitas
                ->mapWithKeys(fn (Komunitas $k) => [$k->id_komunitas => [
                    'id_komunitas' => $k->id_komunitas,
                    'nama_komunitas' => $k->nama_komunitas,
                    'tujuan_komunitas' => $k->tujuan_komunitas,
                    'logo_url' => $k->logo_url,
                    'deskripsi' => $k->deskripsi,
                    'status_komunitas' => $k->status_komunitas,
                    'jumlah_anggota' => (int) $k->jumlah_anggota,
                    'tanggal_dibuat' => $k->tanggal_publikasi?->toDateTimeString(),
                    'pembuat' => $this->ringkasPlayer($daftarPembuat[$k->id_player_pembuat] ?? null),
                    'admin_komunitas' => ($daftarAdmin[$k->id_komunitas] ?? collect())->map(fn ($a) => [
                        'id_user' => $a->player?->id_user,
                        'id_player' => $a->id_player,
                        'username' => $a->player?->user?->username,
                        'avatar_url' => $a->player?->avatar ? asset('storage/' . $a->player->avatar) : null,
                    ])->values(),
                    'jumlah_admin' => ($daftarAdmin[$k->id_komunitas] ?? collect())->count(),
                    'maks_admin' => AnggotaKomunitas::MAKS_ADMIN,
                ]])
                ->all();
        }

        if ($jenisObjek === LaporanObjek::JENIS_TURNAMEN) {
            return Turnamen::with([
                    'pengajuan:id_pengajuan,id_game,nama_turnamen,poster,nama_penyelenggara,nomor_telepon_penyelenggara,jadwal_main',
                    'pengajuan.game:id_game,nama_game',
                    'penyelenggara.player.user:id_user,username',
                ])
                ->withCount(['pendaftaran as jumlah_peserta' => fn ($q) => $q->where('status_pendaftaran', 'diterima')])
                ->whereIn('id_turnamen', $daftarId)
                ->get()
                ->mapWithKeys(fn (Turnamen $t) => [$t->id_turnamen => [
                    'id_turnamen' => $t->id_turnamen,
                    'id_pengajuan' => $t->id_pengajuan,
                    'nama_turnamen' => $t->pengajuan?->nama_turnamen,
                    'poster_url' => $t->pengajuan?->poster ? asset('storage/' . $t->pengajuan->poster) : null,
                    'nama_game' => $t->pengajuan?->game?->nama_game,
                    'status' => $t->status,
                    'jadwal_main' => $t->jadwalMainAktif()?->toDateTimeString(),
                    'jumlah_peserta' => (int) $t->jumlah_peserta,
                    'penyelenggara' => [
                        'id_user' => $t->penyelenggara?->player?->id_user,
                        'username' => $t->penyelenggara?->player?->user?->username,
                        'nama_penanggung_jawab' => $t->pengajuan?->nama_penyelenggara,
                        'nomor_telepon' => $t->pengajuan?->nomor_telepon_penyelenggara,
                    ],
                ]])
                ->all();
        }

        return User::with('player:id_player,id_user,avatar')
            ->whereIn('id_user', $daftarId)
            ->get(['id_user', 'username', 'status', 'status_akun', 'suspend_berakhir'])
            ->mapWithKeys(fn (User $u) => [$u->id_user => [
                'id_user' => $u->id_user,
                'id_player' => $u->player?->id_player,
                'username' => $u->username,
                'avatar_url' => $u->player?->avatar ? asset('storage/' . $u->player->avatar) : null,
                'status' => $u->status,
                'status_akun' => $u->status_akun,
                'suspend_berakhir' => $u->suspend_berakhir?->toDateTimeString(),
            ]])
            ->all();
    }

    /** Jumlah objek berbeda yang memiliki laporan Menunggu, per jenis (badge tab). */
    private function jumlahObjekMenungguPerJenis(): array
    {
        $jumlah = DB::table('laporan_objek')
            ->where('status_laporan', LaporanObjek::STATUS_MENUNGGU)
            ->groupBy('jenis_objek')
            ->select('jenis_objek', DB::raw('COUNT(DISTINCT id_objek) as jumlah'))
            ->pluck('jumlah', 'jenis_objek');

        return collect(LaporanObjek::JENIS_OBJEK)
            ->mapWithKeys(fn ($j) => [$j => (int) ($jumlah[$j] ?? 0)])
            ->all();
    }

    /** Turnamen aktif milik beberapa akun (info popup Hentikan), tanpa turnamen yang sedang ditinjau. */
    private function turnamenAktifMilik(array $daftarIdUser, ?int $kecualiIdTurnamen = null): array
    {
        if (!$daftarIdUser) {
            return [];
        }

        return Turnamen::with(['pengajuan:id_pengajuan,nama_turnamen', 'penyelenggara.player.user:id_user,username'])
            ->whereIn('status', Turnamen::STATUS_AKTIF)
            ->whereHas('penyelenggara.player', fn ($q) => $q->whereIn('id_user', $daftarIdUser))
            ->when($kecualiIdTurnamen, fn ($q) => $q->where('id_turnamen', '!=', $kecualiIdTurnamen))
            ->orderBy('id_turnamen')
            ->get()
            ->map(fn (Turnamen $t) => [
                'id_turnamen' => $t->id_turnamen,
                'nama_turnamen' => $t->pengajuan?->nama_turnamen,
                'status' => $t->status,
                // FE: dialog Hentikan Komunitas hanya menampilkan turnamen milik Admin yang dicentang
                'penyelenggara' => [
                    'id_user' => $t->penyelenggara?->player?->id_user !== null ? (int) $t->penyelenggara->player->id_user : null,
                    'username' => $t->penyelenggara?->player?->user?->username,
                ],
            ])
            ->values()
            ->all();
    }

    /** keterangan_pelanggaran dari body (dirapikan); kosong → null. */
    private function keteranganPelanggaran(Request $request): ?string
    {
        $keterangan = trim((string) $request->input('keterangan_pelanggaran', ''));

        return $keterangan === '' ? null : $keterangan;
    }

    /**
     * SD Tinjau Laporan Komunitas/Turnamen: validasiKeteranganPelanggaran(kategoriTerbanyak, keterangan_pelanggaran).
     * Kategori Lainnya → keterangan wajib, maks 500 karakter. Kategori lain → selalu valid (keterangan diabaikan).
     */
    private function validasiKeteranganPelanggaran(string $kategoriTerbanyak, ?string $keteranganPelanggaran): bool
    {
        if ($kategoriTerbanyak !== LaporanObjek::KATEGORI_LAINNYA) {
            return true;
        }

        return $keteranganPelanggaran !== null && mb_strlen($keteranganPelanggaran) <= LaporanObjek::MAKS_KETERANGAN;
    }

    /**
     * SD Tinjau Laporan Akun: validasiSanksi(tingkat_sanksi, kategoriTerbanyak, keterangan_pelanggaran).
     * Mengembalikan [status, pesan, errors] jika tidak valid, atau null.
     */
    private function validasiSanksi($tingkatSanksi, string $kategoriTerbanyak, ?string $keteranganPelanggaran): ?array
    {
        if ($tingkatSanksi === null || $tingkatSanksi === '') {
            return [422, 'Tingkat sanksi wajib dipilih.', ['tingkat_sanksi' => ['Tingkat sanksi wajib dipilih.']]];
        }
        if (!in_array($tingkatSanksi, RiwayatSanksi::TINGKAT_SANKSI, true)) {
            return [422, 'Tingkat sanksi tidak valid.', ['tingkat_sanksi' => ['Tingkat sanksi tidak valid.']]];
        }
        if (!$this->validasiKeteranganPelanggaran($kategoriTerbanyak, $keteranganPelanggaran)) {
            return [422, self::PESAN_KETERANGAN_WAJIB, ['keterangan_pelanggaran' => [self::PESAN_KETERANGAN_WAJIB]]];
        }

        return null;
    }

    /** alasan = kategori terbanyak, atau keterangan_pelanggaran jika kategori terbanyak Lainnya (R17.03, R17.07). */
    private function alasanSanksi(string $kategoriTerbanyak, ?string $keteranganPelanggaran): string
    {
        return $kategoriTerbanyak === LaporanObjek::KATEGORI_LAINNYA ? (string) $keteranganPelanggaran : $kategoriTerbanyak;
    }

    /** [status, pesan, errors?, data?] dari transaksi tindakan → respons gagal. */
    private function gagalTindakan(array $hasil)
    {
        $respons = ['success' => false, 'message' => $hasil[1]];
        if (!empty($hasil[2])) {
            $respons['errors'] = $hasil[2];
        }
        if (!empty($hasil[3])) {
            $respons['data'] = $hasil[3];
        }

        return response()->json($respons, $hasil[0]);
    }

    /** Ringkasan Player untuk tab Tentang (sama dengan versi Player + id_user). */
    private function ringkasPlayer(?Player $player): ?array
    {
        if (!$player) {
            return null;
        }

        return [
            'id_user' => $player->id_user,
            'id_player' => $player->id_player,
            'username' => $player->user?->username,
            'avatar_url' => $player->avatar ? asset('storage/' . $player->avatar) : null,
        ];
    }

    private function tidakDitemukan(string $pesan)
    {
        return response()->json(['success' => false, 'message' => $pesan], 404);
    }

    private function gagal(string $pesan)
    {
        return response()->json(['success' => false, 'message' => $pesan], 422);
    }
}