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
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Fase 3 PB-11 — Tinjauan Laporan oleh Admin Platform (US37–US40, US42; R15.07, R17.01–R17.05).
 * Fase 3 PB-12 — Sanksi dan Suspend Akun dari laporan (US41, US44–US48; R16.05, R17.06–R17.13).
 * SD Tinjau Laporan Komunitas, SD Tinjau Laporan Turnamen, SD Tinjau Laporan Akun (TinjauLaporanController).
 * Tanpa batas minimum laporan; daftar diurutkan dari jumlah pelapor terbanyak.
 * Sanksi hanya dijatuhkan dari laporan (sanksi manual lewat Kelola User dihapus).
 * Revisi (US v6 R17.03, R17.07): alasan penghentian & sanksi = kategori laporan terbanyak;
 * jika kategori terbanyak Lainnya, Admin Platform wajib mengisi keterangan_pelanggaran (maks 500).
 * Revisi SD 25/26: turnamen aktif milik akun yang di-suspend ikut dihentikan (tanpa konfirmasi tambahan).
 */
class TinjauLaporanController extends Controller
{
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
        } elseif ($jenisObjek === LaporanObjek::JENIS_TURNAMEN) {
            $idPenyelenggara = $objek['penyelenggara']['id_user'] ?? null;
            $data['turnamen_aktif_ikut_dihentikan'] = $this->turnamenAktifMilik($idPenyelenggara ? [$idPenyelenggara] : [], $idObjek);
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
     * POST /admin/laporan-objek/komunitas/{id_komunitas}/hentikan     body: { keterangan_pelanggaran? }
     * Class Admin: hentikanKomunitas(id_komunitas, keterangan_pelanggaran) — R17.03, R17.04.
     * Alasan = kategori terbanyak; jika Lainnya, keterangan_pelanggaran wajib (maks 500).
     * Final: komunitas Dihentikan, seluruh Admin Komunitas aktif mendapat Suspend Selamanya,
     * turnamen aktif yang mereka selenggarakan ikut dihentikan + notifikasi peserta (SD 25),
     * laporan ditindaklanjuti dan pelapor diberi notifikasi.
     */
    public function hentikanKomunitas(Request $request, $idKomunitas)
    {
        $keteranganPelanggaran = $this->keteranganPelanggaran($request);

        $hasil = DB::transaction(function () use ($idKomunitas, $keteranganPelanggaran) {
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

            // SD: validasiKeteranganPelanggaran(kategoriTerbanyak, keterangan_pelanggaran)
            if (!$this->validasiKeteranganPelanggaran($kategoriTerbanyak, $keteranganPelanggaran)) {
                return [422, self::PESAN_KETERANGAN_WAJIB, ['keterangan_pelanggaran' => [self::PESAN_KETERANGAN_WAJIB]]];
            }
            $alasan = $this->alasanSanksi($kategoriTerbanyak, $keteranganPelanggaran);

            // SD: hentikan()
            $komunitas->hentikan();

            // SD: getAdminKomunitas(id_komunitas) → loop: create riwayat_sanksi, suspend(id_user, Suspend Selamanya)
            $adminDisuspend = [];
            $turnamenDihentikan = [];
            foreach (AnggotaKomunitas::getAdminKomunitas($komunitas->id_komunitas) as $admin) {
                $idUser = $admin->player?->id_user;
                if (!$idUser) {
                    continue;
                }
                $this->catatSanksi($idUser, RiwayatSanksi::SUSPEND_SELAMANYA, $alasan);
                User::suspend($idUser, RiwayatSanksi::SUSPEND_SELAMANYA);
                $adminDisuspend[] = ['id_user' => (int) $idUser, 'username' => $admin->player?->user?->username];

                // SD: hentikanTurnamenAktif(id_user) → loop buatNotifikasiTurnamenDihentikan(turnamen, daftarPeserta)
                $turnamenDihentikan = array_merge($turnamenDihentikan, $this->hentikanTurnamenAktifAkun($idUser));
            }

            // SD: tindakLanjuti('komunitas', id_objek) → buatNotifikasiLaporanDitindaklanjuti(daftarPelapor)
            $daftarPelapor = LaporanObjek::tindakLanjuti(LaporanObjek::JENIS_KOMUNITAS, $komunitas->id_komunitas);
            Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);

            return [
                'id_komunitas' => $komunitas->id_komunitas,
                'status_komunitas' => $komunitas->status_komunitas,
                'alasan' => $alasan,
                'admin_disuspend' => $adminDisuspend,
                'turnamen_dihentikan' => $turnamenDihentikan,
                'jumlah_laporan_ditindaklanjuti' => $daftarPelapor->count(),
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
     * Class Admin: hentikanTurnamen(id_turnamen, keterangan_pelanggaran) — R17.03, R17.05.
     * Alasan = kategori terbanyak; jika Lainnya, keterangan_pelanggaran wajib (maks 500).
     * Final: turnamen dihentikan tanpa pengembalian dana melalui sistem, penyelenggara Suspend Selamanya,
     * turnamen aktif lain milik penyelenggara ikut dihentikan (SD 26), pelapor diberi notifikasi,
     * seluruh peserta mendapat notifikasi berisi kontak penanggung jawab.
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
                return [422, 'Turnamen sudah dibatalkan atau dihentikan.'];
            }

            // SD: getKategoriTerbanyak('turnamen', id_turnamen) — dihitung ulang di server
            $kategoriTerbanyak = LaporanObjek::getKategoriTerbanyak(LaporanObjek::JENIS_TURNAMEN, $turnamen->id_turnamen);
            if ($kategoriTerbanyak === null) {
                return [422, 'Laporan untuk turnamen ini sudah ditinjau.'];
            }

            // SD: validasiKeteranganPelanggaran(kategoriTerbanyak, keterangan_pelanggaran)
            if (!$this->validasiKeteranganPelanggaran($kategoriTerbanyak, $keteranganPelanggaran)) {
                return [422, self::PESAN_KETERANGAN_WAJIB, ['keterangan_pelanggaran' => [self::PESAN_KETERANGAN_WAJIB]]];
            }
            $alasan = $this->alasanSanksi($kategoriTerbanyak, $keteranganPelanggaran);

            // SD: hentikan()
            $turnamen->hentikan();

            // SD: create riwayat_sanksi + suspend(id_user penyelenggara, Suspend Selamanya)
            $penyelenggara = $turnamen->penyelenggara?->player?->user;
            $turnamenLainDihentikan = [];
            if ($penyelenggara) {
                $this->catatSanksi($penyelenggara->id_user, RiwayatSanksi::SUSPEND_SELAMANYA, $alasan);
                User::suspend($penyelenggara->id_user, RiwayatSanksi::SUSPEND_SELAMANYA);

                // SD: hentikanTurnamenAktif(id_user) — turnamen aktif lain milik penyelenggara ikut dihentikan
                $turnamenLainDihentikan = $this->hentikanTurnamenAktifAkun($penyelenggara->id_user);
            }

            // SD: tindakLanjuti('turnamen', id_objek) → buatNotifikasiLaporanDitindaklanjuti(daftarPelapor)
            $daftarPelapor = LaporanObjek::tindakLanjuti(LaporanObjek::JENIS_TURNAMEN, $turnamen->id_turnamen);
            Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);

            // SD: where(id_turnamen, status_pendaftaran = 'Diterima') → buatNotifikasiTurnamenDihentikan(turnamen, daftarPeserta)
            $daftarPeserta = $this->daftarPeserta($turnamen->id_turnamen);
            Notification::buatNotifikasiTurnamenDihentikan($turnamen, $daftarPeserta);

            return [
                'id_turnamen' => $turnamen->id_turnamen,
                'status' => $turnamen->status,
                'alasan' => $alasan,
                'penyelenggara_disuspend' => $penyelenggara ? [
                    'id_user' => (int) $penyelenggara->id_user,
                    'username' => $penyelenggara->username,
                ] : null,
                'turnamen_lain_dihentikan' => $turnamenLainDihentikan,
                'jumlah_laporan_ditindaklanjuti' => $daftarPelapor->count(),
                'jumlah_peserta_diberi_tahu' => $daftarPeserta->count(),
            ];
        });

        if (isset($hasil[0])) {
            return $this->gagalTindakan($hasil);
        }

        return response()->json([
            'success' => true,
            'message' => 'Turnamen berhasil dihentikan',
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
     * GET /admin/laporan-objek/akun/{id_user}/form-sanksi
     * Class Admin: lihatFormSanksi(id_user) — 4 tingkat sanksi tanpa batasan jumlah pelapor (R17.07),
     * beserta jumlah turnamen aktif yang akan ikut dihentikan bila memilih Suspend (R17.11).
     */
    public function lihatFormSanksi(Request $request, $idUser)
    {
        $akun = User::whereKey($idUser)->whereHas('player')->first();
        if (!$akun) {
            return $this->tidakDitemukan('Akun tidak ditemukan.');
        }

        // SD: where(id_penyelenggara = id_user, status IN ('pendaftaran','berlangsung'))->count()
        $daftarTurnamenAktif = $this->queryTurnamenAktif($akun->id_user)
            ->with('pengajuan:id_pengajuan,nama_turnamen')
            ->get();

        // Alasan sanksi = kategori terbanyak (R17.07)
        $kategoriTerbanyak = LaporanObjek::getKategoriTerbanyak(LaporanObjek::JENIS_AKUN, $akun->id_user);

        return response()->json([
            'success' => true,
            'message' => 'Form sanksi berhasil diambil.',
            'data' => [
                'id_user' => $akun->id_user,
                'username' => $akun->username,
                'status_akun' => $akun->status_akun,
                'suspend_berakhir' => $akun->suspend_berakhir?->toDateTimeString(),
                'tingkat_sanksi' => RiwayatSanksi::TINGKAT_SANKSI,
                'kategori_terbanyak' => $kategoriTerbanyak,
                'wajib_keterangan' => $kategoriTerbanyak === LaporanObjek::KATEGORI_LAINNYA,
                'maks_keterangan' => LaporanObjek::MAKS_KETERANGAN,
                'jumlah_turnamen_aktif' => $daftarTurnamenAktif->count(),
                'turnamen_aktif' => $daftarTurnamenAktif->map(fn (Turnamen $t) => [
                    'id_turnamen' => $t->id_turnamen,
                    'nama_turnamen' => $t->pengajuan?->nama_turnamen,
                    'status' => $t->status,
                ])->values(),
                'peringatan_turnamen' => $daftarTurnamenAktif->isNotEmpty()
                    ? 'Turnamen yang diselenggarakan akan ikut Dihentikan'
                    : null,
            ],
        ]);
    }

    /**
     * POST /admin/laporan-objek/akun/{id_user}/sanksi
     * body: { tingkat_sanksi, keterangan_pelanggaran?, konfirmasi_hentikan_turnamen? }
     * Class Admin: jatuhkanSanksiLaporan(id_user, tingkat_sanksi, keterangan_pelanggaran) — R16.05, R17.06–R17.11.
     * Alasan = kategori terbanyak; jika Lainnya, keterangan_pelanggaran wajib (maks 500).
     * Peringatan: notifikasi alasan saja. Suspend: akun tidak dapat login selama masa suspend,
     * turnamen aktif yang diselenggarakan dihentikan + notifikasi peserta. Jabatan Admin Komunitas tidak dicabut.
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

            // SD: validasiSanksi(tingkat_sanksi, kategoriTerbanyak, keterangan_pelanggaran)
            if ($gagal = $this->validasiSanksi($tingkatSanksi, $kategoriTerbanyak, $keteranganPelanggaran)) {
                return $gagal;
            }
            $alasan = $this->alasanSanksi($kategoriTerbanyak, $keteranganPelanggaran);
            $suspend = RiwayatSanksi::isSuspend($tingkatSanksi);

            $jumlahTurnamenAktif = $suspend ? $this->queryTurnamenAktif($akun->id_user)->count() : 0;
            // Konfirmasi tambahan "Turnamen yang diselenggarakan akan ikut Dihentikan" wajib dikirim FE
            if ($jumlahTurnamenAktif > 0 && !$konfirmasiTurnamen) {
                return [409, 'Turnamen yang diselenggarakan akan ikut Dihentikan. Konfirmasi terlebih dahulu.',
                    null, ['jumlah_turnamen_aktif' => $jumlahTurnamenAktif]];
            }

            $turnamenDihentikan = [];
            if (!$suspend) {
                // SD: alt [Peringatan] buatNotifikasiPeringatan(id_user, alasan)
                Notification::buatNotifikasiPeringatan($akun->id_user, $alasan);
            } else {
                // SD: suspend(id_user, tingkat_sanksi)
                $akun = User::suspend($akun->id_user, $tingkatSanksi);

                // SD: opt [akun memiliki turnamen aktif] hentikanTurnamenAktif(id_user) → loop notifikasi peserta
                if ($jumlahTurnamenAktif > 0) {
                    $turnamenDihentikan = $this->hentikanTurnamenAktifAkun($akun->id_user);
                }
            }

            // SD: tindakLanjuti('akun', id_objek) → buatNotifikasiLaporanDitindaklanjuti(daftarPelapor)
            $daftarPelapor = LaporanObjek::tindakLanjuti(LaporanObjek::JENIS_AKUN, $akun->id_user);
            Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);

            // SD: create(id_user, tingkat_sanksi, alasan) → riwayat_sanksi
            $sanksi = $this->catatSanksi($akun->id_user, $tingkatSanksi, $alasan, $suspend ? $akun->suspend_berakhir : null);

            return [
                'id_user' => $akun->id_user,
                'username' => $akun->username,
                'status_akun' => $akun->status_akun,
                'suspend_berakhir' => $akun->suspend_berakhir?->toDateTimeString(),
                'sanksi' => $sanksi->format(),
                'turnamen_dihentikan' => $turnamenDihentikan,
                'jumlah_laporan_ditindaklanjuti' => $daftarPelapor->count(),
            ];
        });

        if (isset($hasil[0])) {
            return $this->gagalTindakan($hasil);
        }

        return response()->json([
            'success' => true,
            'message' => 'Sanksi berhasil dijatuhkan',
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

            return Komunitas::denganRingkasan()
                ->whereIn('komunitas.id_komunitas', $daftarId)
                ->get()
                ->mapWithKeys(fn (Komunitas $k) => [$k->id_komunitas => [
                    'id_komunitas' => $k->id_komunitas,
                    'nama_komunitas' => $k->nama_komunitas,
                    'tujuan_komunitas' => $k->tujuan_komunitas,
                    'logo_url' => $k->logo_url,
                    'deskripsi' => $k->deskripsi,
                    'status_komunitas' => $k->status_komunitas,
                    'jumlah_anggota' => (int) $k->jumlah_anggota,
                    'tanggal_dibuat' => $k->tanggal_publikasi?->toDateTimeString(),
                    'admin_komunitas' => ($daftarAdmin[$k->id_komunitas] ?? collect())->map(fn ($a) => [
                        'id_user' => $a->player?->id_user,
                        'username' => $a->player?->user?->username,
                    ])->values(),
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

    /** Turnamen aktif (pendaftaran/berlangsung) yang diselenggarakan user (R17.11). */
    private function queryTurnamenAktif(int $idUser)
    {
        return Turnamen::whereIn('status', Turnamen::STATUS_AKTIF)
            ->whereHas('penyelenggara.player', fn ($q) => $q->where('id_user', $idUser));
    }

    /**
     * SD: hentikanTurnamenAktif(id_user) → loop buatNotifikasiTurnamenDihentikan(turnamen, daftarPeserta).
     * Dipakai bersama oleh hentikan komunitas, hentikan turnamen, dan sanksi Suspend (R17.04, R17.05, R17.11).
     * Tanpa pengembalian dana melalui sistem.
     */
    private function hentikanTurnamenAktifAkun(int $idUser): array
    {
        $hasil = [];
        foreach (Turnamen::hentikanTurnamenAktif($idUser) as $turnamen) {
            Notification::buatNotifikasiTurnamenDihentikan($turnamen, $this->daftarPeserta($turnamen->id_turnamen));
            $hasil[] = [
                'id_turnamen' => $turnamen->id_turnamen,
                'nama_turnamen' => $turnamen->pengajuan?->nama_turnamen,
            ];
        }

        return $hasil;
    }

    /** Turnamen aktif milik beberapa akun (info popup Hentikan), tanpa turnamen yang sedang ditinjau. */
    private function turnamenAktifMilik(array $daftarIdUser, ?int $kecualiIdTurnamen = null): array
    {
        if (!$daftarIdUser) {
            return [];
        }

        return Turnamen::with('pengajuan:id_pengajuan,nama_turnamen')
            ->whereIn('status', Turnamen::STATUS_AKTIF)
            ->whereHas('penyelenggara.player', fn ($q) => $q->whereIn('id_user', $daftarIdUser))
            ->when($kecualiIdTurnamen, fn ($q) => $q->where('id_turnamen', '!=', $kecualiIdTurnamen))
            ->get()
            ->map(fn (Turnamen $t) => [
                'id_turnamen' => $t->id_turnamen,
                'nama_turnamen' => $t->pengajuan?->nama_turnamen,
                'status' => $t->status,
            ])
            ->values()
            ->all();
    }

    /** id_user anggota roster Squad peserta yang pendaftarannya diterima. */
    private function daftarPeserta(int $idTurnamen)
    {
        return PendaftaranTurnamen::where('id_turnamen', $idTurnamen)
            ->where('status_pendaftaran', 'diterima')
            ->with('anggota.player:id_player,id_user')
            ->get()
            ->flatMap(fn ($p) => $p->anggota->pluck('player.id_user'))
            ->filter()
            ->unique()
            ->values();
    }

    /** SD: create(id_user, tingkat_sanksi, alasan) → INSERT riwayat_sanksi. */
    private function catatSanksi(int $idUser, string $tingkatSanksi, string $alasan, $tanggalBerakhir = null): RiwayatSanksi
    {
        return RiwayatSanksi::create([
            'id_user' => $idUser,
            'tingkat_sanksi' => $tingkatSanksi,
            'alasan' => $alasan,
            'tanggal_mulai' => now(),
            'tanggal_berakhir' => $tanggalBerakhir,
        ]);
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

    private function tidakDitemukan(string $pesan)
    {
        return response()->json(['success' => false, 'message' => $pesan], 404);
    }

    private function gagal(string $pesan)
    {
        return response()->json(['success' => false, 'message' => $pesan], 422);
    }
}