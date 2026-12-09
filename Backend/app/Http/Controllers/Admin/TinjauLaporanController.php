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
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Fase 3 PB-11 — Tinjauan Laporan oleh Admin Platform (US37–US40, US42; R15.07, R17.01–R17.05).
 * Fase 3 PB-12 — Sanksi dan Suspend Akun dari laporan (US41, US44–US48; R16.05, R17.06–R17.13).
 * SD Tinjau Laporan Komunitas, SD Tinjau Laporan Turnamen, SD Tinjau Laporan Akun (TinjauLaporanController).
 * Tanpa batas minimum laporan; daftar diurutkan dari jumlah pelapor terbanyak.
 * Sanksi hanya dijatuhkan dari laporan (sanksi manual lewat Kelola User dihapus).
 */
class TinjauLaporanController extends Controller
{
    private const STATUS_TURNAMEN_DAPAT_DIHENTIKAN = ['pendaftaran', 'berlangsung', 'selesai'];

    /**
     * GET /admin/laporan-objek/{jenis_objek}?page=
     * Class Admin: lihatDaftarLaporanObjek(jenis_objek) — tab Turnamen, Komunitas, Akun (R17.01).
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

        $data = [
            'jenis_objek' => $jenisObjek,
            'id_objek' => $idObjek,
            'objek' => $objek,
            'jumlah_pelapor' => LaporanObjek::where('jenis_objek', $jenisObjek)
                ->where('id_objek', $idObjek)
                ->where('status_laporan', LaporanObjek::STATUS_MENUNGGU)
                ->distinct()
                ->count('id_pelapor'),
            'ringkasan_kategori' => LaporanObjek::getRingkasanKategori($jenisObjek, $idObjek)->values(),
            'laporan' => collect($daftarLaporan->items())->map(fn (LaporanObjek $l) => $l->format())->values(),
        ];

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
     * POST /admin/laporan-objek/komunitas/{id_komunitas}/hentikan     body: { alasan? }
     * Class Admin: hentikanKomunitas(id_komunitas) — R17.03, R17.04.
     * Final: komunitas Dihentikan, seluruh Admin Komunitas aktif mendapat Suspend Selamanya,
     * laporan ditindaklanjuti dan pelapor diberi notifikasi.
     */
    public function hentikanKomunitas(Request $request, $idKomunitas)
    {
        $alasanAdmin = $this->alasanOpsional($request);
        if (is_array($alasanAdmin)) {
            return $this->gagal($alasanAdmin[0]);
        }

        $hasil = DB::transaction(function () use ($idKomunitas, $alasanAdmin) {
            $komunitas = Komunitas::with('pengajuan:id_pengajuan_komunitas,nama_komunitas')
                ->lockForUpdate()
                ->find($idKomunitas);
            if (!$komunitas) {
                return [404, 'Komunitas tidak ditemukan.'];
            }
            if ($komunitas->status_komunitas !== Komunitas::STATUS_AKTIF) {
                return [422, 'Komunitas sudah tidak aktif dan tidak dapat dihentikan.'];
            }
            if (LaporanObjek::jumlahMenunggu(LaporanObjek::JENIS_KOMUNITAS, $komunitas->id_komunitas) === 0) {
                return [422, 'Laporan untuk komunitas ini sudah ditinjau.'];
            }

            $alasan = $alasanAdmin ?? $this->alasanBawaan(
                LaporanObjek::JENIS_KOMUNITAS,
                $komunitas->id_komunitas,
                "Komunitas \"{$komunitas->pengajuan?->nama_komunitas}\" yang kamu kelola dihentikan oleh Admin Platform"
            );

            // SD: hentikan()
            $komunitas->hentikan();

            // SD: getAdminKomunitas(id_komunitas) → loop: create riwayat_sanksi, suspend(id_user, Suspend Selamanya)
            $adminDisuspend = [];
            foreach (AnggotaKomunitas::getAdminKomunitas($komunitas->id_komunitas) as $admin) {
                $idUser = $admin->player?->id_user;
                if (!$idUser) {
                    continue;
                }
                $this->catatSanksi($idUser, RiwayatSanksi::SUSPEND_SELAMANYA, $alasan);
                User::suspend($idUser, RiwayatSanksi::SUSPEND_SELAMANYA);
                $adminDisuspend[] = ['id_user' => (int) $idUser, 'username' => $admin->player?->user?->username];
            }

            // SD: tindakLanjuti('komunitas', id_objek) → buatNotifikasiLaporanDitindaklanjuti(daftarPelapor)
            $daftarPelapor = LaporanObjek::tindakLanjuti(LaporanObjek::JENIS_KOMUNITAS, $komunitas->id_komunitas);
            Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);

            return [
                'id_komunitas' => $komunitas->id_komunitas,
                'status_komunitas' => $komunitas->status_komunitas,
                'admin_disuspend' => $adminDisuspend,
                'jumlah_laporan_ditindaklanjuti' => $daftarPelapor->count(),
            ];
        });

        if (isset($hasil[0])) {
            return response()->json(['success' => false, 'message' => $hasil[1]], $hasil[0]);
        }

        return response()->json([
            'success' => true,
            'message' => 'Komunitas berhasil dihentikan',
            'data' => $hasil,
        ]);
    }

    /**
     * POST /admin/laporan-objek/turnamen/{id_turnamen}/hentikan     body: { alasan? }
     * Class Admin: hentikanTurnamen(id_turnamen) — R17.03, R17.05.
     * Final: turnamen dihentikan tanpa pengembalian dana melalui sistem, penyelenggara Suspend Selamanya,
     * pelapor diberi notifikasi, seluruh peserta mendapat notifikasi berisi kontak penanggung jawab.
     */
    public function hentikanTurnamen(Request $request, $idTurnamen)
    {
        $alasanAdmin = $this->alasanOpsional($request);
        if (is_array($alasanAdmin)) {
            return $this->gagal($alasanAdmin[0]);
        }

        $hasil = DB::transaction(function () use ($idTurnamen, $alasanAdmin) {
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
            if (LaporanObjek::jumlahMenunggu(LaporanObjek::JENIS_TURNAMEN, $turnamen->id_turnamen) === 0) {
                return [422, 'Laporan untuk turnamen ini sudah ditinjau.'];
            }

            $alasan = $alasanAdmin ?? $this->alasanBawaan(
                LaporanObjek::JENIS_TURNAMEN,
                $turnamen->id_turnamen,
                "Turnamen \"{$turnamen->pengajuan?->nama_turnamen}\" yang kamu selenggarakan dihentikan oleh Admin Platform"
            );

            // SD: hentikan()
            $turnamen->hentikan();

            // SD: create riwayat_sanksi + suspend(id_user penyelenggara, Suspend Selamanya)
            $penyelenggara = $turnamen->penyelenggara?->player?->user;
            if ($penyelenggara) {
                $this->catatSanksi($penyelenggara->id_user, RiwayatSanksi::SUSPEND_SELAMANYA, $alasan);
                User::suspend($penyelenggara->id_user, RiwayatSanksi::SUSPEND_SELAMANYA);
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
                'penyelenggara_disuspend' => $penyelenggara ? [
                    'id_user' => (int) $penyelenggara->id_user,
                    'username' => $penyelenggara->username,
                ] : null,
                'jumlah_laporan_ditindaklanjuti' => $daftarPelapor->count(),
                'jumlah_peserta_diberi_tahu' => $daftarPeserta->count(),
            ];
        });

        if (isset($hasil[0])) {
            return response()->json(['success' => false, 'message' => $hasil[1]], $hasil[0]);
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

        return response()->json([
            'success' => true,
            'message' => 'Form sanksi berhasil diambil.',
            'data' => [
                'id_user' => $akun->id_user,
                'username' => $akun->username,
                'status_akun' => $akun->status_akun,
                'suspend_berakhir' => $akun->suspend_berakhir?->toDateTimeString(),
                'tingkat_sanksi' => RiwayatSanksi::TINGKAT_SANKSI,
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
     * body: { tingkat_sanksi, alasan, konfirmasi_hentikan_turnamen? }
     * Class Admin: jatuhkanSanksiLaporan(id_user, tingkat_sanksi, alasan) — R16.05, R17.06–R17.11.
     * Peringatan: notifikasi alasan saja. Suspend: akun tidak dapat login selama masa suspend,
     * turnamen aktif yang diselenggarakan dihentikan + notifikasi peserta. Jabatan Admin Komunitas tidak dicabut.
     */
    public function jatuhkanSanksiLaporan(Request $request, $idUser)
    {
        // SD: validasiSanksi(tingkat_sanksi, alasan)
        $validator = $this->validasiSanksi($request);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $tingkatSanksi = $request->input('tingkat_sanksi');
        $alasan = trim((string) $request->input('alasan'));
        $suspend = RiwayatSanksi::isSuspend($tingkatSanksi);
        $konfirmasiTurnamen = $request->boolean('konfirmasi_hentikan_turnamen');

        $hasil = DB::transaction(function () use ($idUser, $tingkatSanksi, $alasan, $suspend, $konfirmasiTurnamen) {
            $akun = User::whereKey($idUser)->whereHas('player')->lockForUpdate()->first();
            if (!$akun) {
                return [404, 'Akun tidak ditemukan.'];
            }
            if (LaporanObjek::jumlahMenunggu(LaporanObjek::JENIS_AKUN, $akun->id_user) === 0) {
                return [422, 'Laporan untuk akun ini sudah ditinjau.'];
            }

            $jumlahTurnamenAktif = $suspend ? $this->queryTurnamenAktif($akun->id_user)->count() : 0;
            // Konfirmasi tambahan "Turnamen yang diselenggarakan akan ikut Dihentikan" wajib dikirim FE
            if ($jumlahTurnamenAktif > 0 && !$konfirmasiTurnamen) {
                return [409, 'Turnamen yang diselenggarakan akan ikut Dihentikan. Konfirmasi terlebih dahulu.',
                    ['jumlah_turnamen_aktif' => $jumlahTurnamenAktif]];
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
                    foreach (Turnamen::hentikanTurnamenAktif($akun->id_user) as $turnamen) {
                        Notification::buatNotifikasiTurnamenDihentikan($turnamen, $this->daftarPeserta($turnamen->id_turnamen));
                        $turnamenDihentikan[] = [
                            'id_turnamen' => $turnamen->id_turnamen,
                            'nama_turnamen' => $turnamen->pengajuan?->nama_turnamen,
                        ];
                    }
                }
            }

            // SD: tindakLanjuti('akun', id_objek) → buatNotifikasiLaporanDitindaklanjuti(daftarPelapor)
            $daftarPelapor = LaporanObjek::tindakLanjuti(LaporanObjek::JENIS_AKUN, $akun->id_user);
            Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);

            // SD: create(id_user, tingkat_sanksi, alasan) → riwayat_sanksi
            $sanksi = $this->catatSanksi($akun->id_user, $tingkatSanksi, $alasan, $akun->suspend_berakhir);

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
            return response()->json(array_filter([
                'success' => false,
                'message' => $hasil[1],
                'data' => $hasil[2] ?? null,
            ], fn ($v) => $v !== null), $hasil[0]);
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

    /** Alasan sanksi otomatis untuk Hentikan & Suspend Akun bila Admin tidak mengisi alasan. */
    private function alasanBawaan(string $jenisObjek, int $idObjek, string $kalimat): string
    {
        $kategori = LaporanObjek::getRingkasanKategori($jenisObjek, $idObjek)->first()['kategori_laporan'] ?? null;

        return $kalimat . ' berdasarkan laporan pengguna' . ($kategori ? " (kategori terbanyak: {$kategori})." : '.');
    }

    /** body.alasan opsional (maks 1000). Mengembalikan string|null, atau [pesan] jika tidak valid. */
    private function alasanOpsional(Request $request): string|array|null
    {
        $alasan = trim((string) $request->input('alasan', ''));
        if ($alasan === '') {
            return null;
        }

        return mb_strlen($alasan) > 1000 ? ['Alasan maksimal 1000 karakter.'] : $alasan;
    }

    /** SD: validasiSanksi(tingkat_sanksi, alasan) — tingkat wajib dipilih, alasan wajib diisi. */
    private function validasiSanksi(Request $request)
    {
        if (is_string($request->input('alasan'))) {
            $request->merge(['alasan' => trim($request->input('alasan'))]);
        }

        return Validator::make($request->all(), [
            'tingkat_sanksi' => ['required', 'string', Rule::in(RiwayatSanksi::TINGKAT_SANKSI)],
            'alasan' => ['required', 'string', 'max:1000'],
            'konfirmasi_hentikan_turnamen' => ['nullable', 'boolean'],
        ], [
            'tingkat_sanksi.required' => 'Tingkat sanksi wajib dipilih.',
            'tingkat_sanksi.in' => 'Tingkat sanksi tidak valid.',
            'alasan.required' => 'Alasan sanksi wajib diisi.',
            'alasan.max' => 'Alasan sanksi maksimal 1000 karakter.',
        ]);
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