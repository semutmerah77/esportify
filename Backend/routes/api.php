<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// ==========================================
// AUTH CONTROLLERS
// ==========================================
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\LoginController;

// ==========================================
// PLAYER CONTROLLERS
// ==========================================
use App\Http\Controllers\Player\ProfileController;
use App\Http\Controllers\Player\PengajuanTurnamenController;
use App\Http\Controllers\Player\SquadController;
use App\Http\Controllers\Player\PlayerSearchController;
use App\Http\Controllers\Player\PermintaanBergabungController;
use App\Http\Controllers\Player\UndanganSquadController;
use App\Http\Controllers\Api\Player\GameController as PlayerGameController;

// ==========================================
// ADMIN CONTROLLERS
// ==========================================
use App\Http\Controllers\Admin\AdminController;
use App\Http\Controllers\Admin\AdminProfileController;
use App\Http\Controllers\Admin\UserManagementController;
use App\Http\Controllers\Admin\RoleManagementController;
use App\Http\Controllers\Admin\PermissionManagementController;
use App\Http\Controllers\Admin\RolePermissionController;
use App\Http\Controllers\Admin\UserRoleController;
use App\Http\Controllers\Admin\UserPermissionController;
use App\Http\Controllers\Admin\PengajuanTurnamenController as AdminPengajuanTurnamenController;

// ==========================================
// ADMIN API CONTROLLERS
// ==========================================
use App\Http\Controllers\Api\Admin\GameController;
use App\Http\Controllers\Api\Admin\KategoriController;

// ==========================================
// PUBLIC API CONTROLLERS
// ==========================================
use App\Http\Controllers\Api\LokasiController;
use App\Http\Controllers\Api\TurnamenController;
use App\Http\Controllers\Player\PendaftaranTurnamenController;
use App\Http\Controllers\Player\KelolaPendaftaranTurnamenController;
use App\Http\Controllers\Player\KelolaBracketController;
use App\Http\Controllers\Player\BracketController;
use App\Http\Controllers\Player\LaporanPertandinganController;
use App\Http\Controllers\Player\KelolaLaporanPertandinganController;
use App\Http\Controllers\Player\KelolaPengumumanController;
use App\Http\Controllers\Player\PengumumanController;
use App\Http\Controllers\Player\KelolaPembatalanTurnamenController;
use App\Http\Controllers\Admin\PembatalanTurnamenController as AdminPembatalanTurnamenController;
use App\Http\Controllers\Player\RefundTurnamenController;
use App\Http\Controllers\Player\KelolaPerpanjanganJadwalController;
use App\Http\Controllers\Player\LihatWinRateSquadController;
use App\Http\Controllers\Player\LihatBadgeSquadController;
use App\Http\Controllers\Player\LihatBadgeProfilPlayerController;
use App\Http\Controllers\Player\ChatController;
use App\Http\Controllers\Player\HomePlayerController;
use App\Http\Controllers\Player\NotifikasiController;
use App\Http\Controllers\Player\KelolaRefundTurnamenController;
use App\Http\Controllers\Api\Player\KategoriController as PlayerKategoriController;
use App\Http\Controllers\Player\PengajuanKomunitasController;
use App\Http\Controllers\Player\KomunitasController;
use App\Http\Controllers\Player\PostingController;
use App\Http\Controllers\Player\KelolaKomunitasController;
use App\Http\Controllers\Player\LaporanKontenController;
use App\Http\Controllers\Admin\VerifikasiKomunitasController;
use App\Http\Controllers\Player\LaporanObjekController;
use App\Http\Controllers\Admin\TinjauLaporanController;
use App\Http\Controllers\Player\BandingController;
use App\Http\Controllers\Admin\BandingController as AdminBandingController;
use App\Http\Controllers\Player\BandingTurnamenController as PlayerBandingTurnamenController;
use App\Http\Controllers\Player\BandingKomunitasController as PlayerBandingKomunitasController;
use App\Http\Controllers\Admin\AdminBandingTurnamenController;
use App\Http\Controllers\Admin\AdminBandingKomunitasController;
use App\Http\Controllers\Admin\DashboardAdminController;
use App\Http\Controllers\Auth\LupaPasswordController;

// ==========================================
// AUTHENTICATION
// ==========================================

Route::post('/register', [RegisterController::class, 'register']);

Route::post('/login', [LoginController::class, 'login']);

// Fase 3 PB-14: Ajukan Banding — hanya dengan token khusus banding dari respons login akun yang disuspend
// (dibatasi di middleware CekStatusAkun & controller; multipart/form-data)
Route::post('/banding/{id_riwayat_sanksi}', [BandingController::class, 'ajukanBanding'])
    ->whereNumber('id_riwayat_sanksi')
    ->middleware('auth:sanctum')
    ->name('banding.ajukan');

// Fase 3 PB-16: Lupa Password dengan Kode OTP (publik, tanpa login)
// Jeda kirim ulang 60 detik per email ada di controller; throttle per IP mencegah percobaan beruntun
Route::prefix('lupa-password')->group(function () {
    Route::post('/kirim-kode', [LupaPasswordController::class, 'mintaKodeResetPassword'])->middleware('throttle:10,1');
    Route::post('/verifikasi-kode', [LupaPasswordController::class, 'verifikasiKodeReset'])->middleware('throttle:20,1');
    Route::post('/reset', [LupaPasswordController::class, 'resetPassword'])->middleware('throttle:10,1');
});

Route::post('/logout', [LoginController::class, 'logout'])
    ->middleware('auth:sanctum');


// ==========================================
// DATA LOKASI PUBLIK
// ==========================================

Route::get('/provinsi', [
    LokasiController::class,
    'provinsi'
]);

Route::get('/provinsi/{id_provinsi}/kota', [
    LokasiController::class,
    'kota'
]);


// ==========================================
// FASE 3 PB-03: JELAJAH KOMUNITAS (publik, Guest & Player — R12.01)
// Token Player opsional: jika dikirim, status keanggotaan ikut dihitung.
// ==========================================

Route::prefix('komunitas')->group(function () {
    Route::get('/', [KomunitasController::class, 'lihatDaftarKomunitas']);
    Route::get('/cari', [KomunitasController::class, 'cariKomunitas']);
    Route::get('/{id}', [KomunitasController::class, 'lihatProfilKomunitas'])->whereNumber('id');
});


// ==========================================
// PUBLIKASI TURNAMEN DAN GAME
// ==========================================

// Daftar turnamen untuk Guest
Route::get('/turnamen', [
    TurnamenController::class,
    'index'
]);

// Daftar game untuk Guest dan seluruh pengunjung
Route::get('/public/games', [
    PlayerGameController::class,
    'index'
]);
// Daftar kategori untuk Guest dan seluruh pengunjung
Route::get('/kategori', [
    PlayerKategoriController::class,
    'index'
]);



// ==========================================
// AUTHENTICATED USER & PLAYER
// ==========================================

Route::middleware('auth:sanctum')->group(function () {

    // ==========================================
    // AUTHENTICATED USER
    // Bisa diakses Admin dan Player
    // ==========================================

    // Detail turnamen untuk pengguna yang sudah login
    Route::get('/turnamen/{id}', [
        TurnamenController::class,
        'show'
    ])->middleware('permission:lihat_detail_turnamen');

    // Informasi akun pengguna yang sedang login
    Route::get('/user', function (Request $request) {
        $user = $request->user();

        return response()->json([
            'success' => true,
            'data' => [
                'id_user' => $user->id_user,
                'username' => $user->username,
                'email' => $user->email,
                'roles' => $user->getRoleNames(),
                'permissions' => $user->getAllPermissions()->pluck('name')->values(),
            ],
        ]);
    });


    // ==========================================
    // PLAYER ROUTES
    // Hanya bisa diakses oleh Role Player
    // ==========================================

    // Revisi Asprak: terakhir.aktif memperbarui players.terakhir_aktif (status online di Chat)
    // Revisi PB-18/PB-19: turnamen.peninjauan menolak aksi pada turnamen Dalam Peninjauan (R17.15)
    Route::middleware(['role:player', 'terakhir.aktif', 'turnamen.peninjauan'])->group(function () {

        // ==========================================
        // REVISI PB-18: BANDING TURNAMEN (penyelenggara, masa banding 7 hari)
        // ==========================================

        Route::get('/banding-turnamen', [PlayerBandingTurnamenController::class, 'lihatInformasiBandingTurnamen']);
        Route::post('/banding-turnamen/{id_riwayat_sanksi}', [PlayerBandingTurnamenController::class, 'ajukanBandingTurnamen'])
            ->whereNumber('id_riwayat_sanksi');

        // ==========================================
        // REVISI PB-19: INFORMASI PENGHENTIAN & BANDING KOMUNITAS
        // ==========================================

        Route::get('/komunitas/{id}/penghentian', [PlayerBandingKomunitasController::class, 'lihatInformasiPenghentian'])
            ->whereNumber('id');
        Route::post('/komunitas/{id}/banding', [PlayerBandingKomunitasController::class, 'ajukanBandingKomunitas'])
            ->whereNumber('id');

        // ==========================================
        // TURNAMEN KELOLAAN PLAYER
        // ==========================================

        Route::get('/turnamen-kelolaan', [
            TurnamenController::class,
            'kelolaan'
        ]);


        // ==========================================
        // PLAYER PROFILE
        // ==========================================

        Route::get('/profile', [
            ProfileController::class,
            'show'
        ])->middleware('permission:lihat_profil');

        Route::put('/profile', [
            ProfileController::class,
            'update'
        ])->middleware('permission:ubah_profil');


        // ==========================================
        // GAME PLAYER
        // ==========================================

        Route::middleware('permission:lihat_data_game')->group(function () {

            Route::get('/games', [
                PlayerGameController::class,
                'index'
            ]);

            Route::get('/games/{id}', [
                PlayerGameController::class,
                'show'
            ]);

        });


        // ==========================================
        // PENGAJUAN TURNAMEN PLAYER
        // ==========================================

        // Melihat pengajuan milik sendiri
        Route::middleware('permission:lihat_pengajuan_turnamen')->group(function () {

            Route::get('/pengajuan-turnamen', [
                PengajuanTurnamenController::class,
                'index'
            ]);

            Route::get('/pengajuan-turnamen/{id}', [
                PengajuanTurnamenController::class,
                'show'
            ]);
            Route::get('/pengajuan-turnamen/{id}/ktp', [
                PengajuanTurnamenController::class,
                'lihatKtp'
            ]);

        });


        // Mengajukan turnamen baru
        Route::middleware('permission:ajukan_turnamen')->group(function () {

            Route::post('/pengajuan-turnamen', [
                PengajuanTurnamenController::class,
                'store'
            ]);

        });
        
        // ==========================================
        // MODUL 3: SQUAD (PB-01)
        // ==========================================

        Route::middleware('permission:lihat_squad')->group(function () {
            // Mencari Squad (PB-03) — ?q=<nama atau kode>
            Route::get('/squad', [
                SquadController::class,
                'index'
            ]);

            // Daftar Squad yang diikuti Player login
            Route::get('/squad-saya', [
                SquadController::class,
                'mySquads'
            ]);

            // Detail Squad
            Route::get('/squad/{id}', [
                SquadController::class,
                'show'
            ]);

            // PB-21: Win Rate Squad (semua Player, dari Detail Squad)
            Route::get('/squad/{id}/win-rate', [
                LihatWinRateSquadController::class,
                'getWinRateSquad'
            ])->whereNumber('id');

            Route::get('/squad/{id}/win-rate/detail', [
                LihatWinRateSquadController::class,
                'getDetailWinRateSquad'
            ])->whereNumber('id');

            Route::get('/squad/{id}/win-rate/daftar-game', [
                LihatWinRateSquadController::class,
                'getDaftarGameBySquad'
            ])->whereNumber('id');

            Route::get('/squad/{id}/win-rate/game/{idGame}', [
                LihatWinRateSquadController::class,
                'getWinRateByGame'
            ])->whereNumber(['id', 'idGame']);

            // PB-21: Badge & pencapaian (riwayat turnamen) Squad
            Route::get('/squad/{id}/badge', [
                LihatBadgeSquadController::class,
                'getBadgePrestasiJuara'
            ])->whereNumber('id');

            Route::get('/squad/{id}/pencapaian', [
                LihatBadgeSquadController::class,
                'getDaftarPencapaianSquad'
            ])->whereNumber('id');

            Route::get('/squad/{id}/pencapaian/daftar-game', [
                LihatBadgeSquadController::class,
                'getDaftarGameBySquad'
            ])->whereNumber('id');

            Route::get('/squad/{id}/pencapaian/game/{idGame}', [
                LihatBadgeSquadController::class,
                'getPencapaianSquadByGame'
            ])->whereNumber(['id', 'idGame']);

        });

        // Membuat Squad (multipart: nama_squad, logo_squad, deskripsi)
        Route::post('/squad', [
            SquadController::class,
            'store'
        ])->middleware('permission:buat_squad');

        // Mengubah informasi Squad (khusus Leader, dicek di controller)
        // FE: POST multipart + _method=PUT
        Route::put('/squad/{id}', [
            SquadController::class,
            'update'
        ])->middleware('permission:ubah_squad');

        
        // ==========================================
        // MODUL 3: KEANGGOTAAN SQUAD (PB-02)
        // ==========================================

        // Keluar dari Squad (anggota aktif, termasuk Leader)
        Route::post('/squad/{id}/keluar', [
            SquadController::class,
            'keluar'
        ])->middleware('permission:keluar_squad');

        // Mengeluarkan anggota (khusus Leader, dicek di controller)
        Route::delete('/squad/{id}/anggota/{idPlayer}', [
            SquadController::class,
            'keluarkanAnggota'
        ])->whereNumber('idPlayer')->middleware('permission:keluarkan_anggota_squad');

        
        // Mengalihkan kepemimpinan Squad (PB-05, khusus Leader, dicek di controller)
        Route::post('/squad/{id}/leader', [
            SquadController::class,
            'jadikanLeader'
        ])->middleware('permission:alihkan_leader_squad');

        
        // ==========================================
        // MODUL 3: PENCARIAN PLAYER (PB-03)
        // ==========================================

        // Mencari Player berdasarkan username — ?q=<username>
        Route::get('/players', [
            PlayerSearchController::class,
            'index'
        ])->middleware('permission:cari_player');

        
        // PB-23: Profil Player lain + piala Gold/Silver/Bronze (dipakai ulang PB-27)
        Route::get('/players/{id}/profil', [
            LihatBadgeProfilPlayerController::class,
            'getProfilePlayer'
        ])->whereNumber('id')->middleware('permission:cari_player');


        // ==========================================
        // PB-29: HOME PLAYER
        // ==========================================

        Route::get('/home-player', [HomePlayerController::class, 'tampilkanHomePlayer'])
            ->middleware('permission:lihat_home_player');
        
        
        
        // ==========================================
        // PB-30: PUSAT NOTIFIKASI (hanya Player, R10.01)
        // ==========================================

        Route::middleware('permission:lihat_notifikasi')->prefix('notifikasi')->group(function () {
            Route::get('/penanda', [NotifikasiController::class, 'cekPenandaNotifikasi']);
            Route::get('/', [NotifikasiController::class, 'tampilkanDaftarNotifikasi']);
            Route::post('/tandai-semua-dibaca', [NotifikasiController::class, 'tandaiSemuaDibaca']);
            Route::post('/{id}/buka', [NotifikasiController::class, 'bukaNotifikasi'])->whereUuid('id');
        });


        // ==========================================
        // FASE 3 PB-01: PENGAJUAN KOMUNITAS & KOMUNITAS SAYA
        // ==========================================

        Route::get('/komunitas-saya', [KomunitasController::class, 'lihatKomunitasDiikuti'])
            ->middleware('permission:lihat_komunitas_diikuti');

        Route::middleware('permission:ajukan_komunitas')->group(function () {
            Route::get('/pengajuan-komunitas', [PengajuanKomunitasController::class, 'lihatStatusPengajuanKomunitas']);
            Route::get('/pengajuan-komunitas/form', [PengajuanKomunitasController::class, 'lihatFormPengajuanKomunitas']);
            Route::post('/pengajuan-komunitas', [PengajuanKomunitasController::class, 'ajukanKomunitas']);

            // Revisi Sprint 3 PB-17: form revisi & kirim ulang revisi (F3-US59)
            Route::get('/pengajuan-komunitas/{id}/revisi', [PengajuanKomunitasController::class, 'lihatFormRevisiPengajuanKomunitas'])
                ->whereNumber('id');
            Route::put('/pengajuan-komunitas/{id}/revisi', [PengajuanKomunitasController::class, 'revisiPengajuanKomunitas'])
                ->whereNumber('id');
        });

        
        // ==========================================
        // FASE 3 PB-04: KEANGGOTAAN KOMUNITAS
        // ==========================================

        Route::prefix('komunitas/{id}')->whereNumber('id')->group(function () {
            Route::post('/gabung', [KomunitasController::class, 'gabungKomunitas'])
                ->middleware('permission:gabung_komunitas');
            Route::post('/keluar', [KomunitasController::class, 'keluarKomunitas'])
                ->middleware('permission:keluar_komunitas');
            Route::get('/anggota', [KomunitasController::class, 'lihatDaftarAnggota'])
                ->middleware('permission:lihat_anggota_komunitas');
        });

        
        // ==========================================
        // FASE 3 PB-05: POSTING & KOMENTAR KOMUNITAS
        // ==========================================

        Route::get('/komunitas/{id}/beranda', [KomunitasController::class, 'lihatBerandaKomunitas'])
            ->whereNumber('id')
            ->middleware('permission:lihat_beranda_komunitas');

        Route::post('/komunitas/{id}/posting', [PostingController::class, 'buatPosting'])
            ->whereNumber('id')
            ->middleware('permission:buat_posting_komunitas');

        Route::prefix('posting/{id}')->whereNumber('id')->group(function () {
            Route::get('/', [PostingController::class, 'lihatDetailPosting'])
                ->middleware('permission:lihat_beranda_komunitas');
            Route::post('/komentar', [PostingController::class, 'tulisKomentar'])
                ->middleware('permission:tulis_komentar_komunitas');
        });

        // ==========================================
        // FASE 3 PB-06: PENGELOLAAN OLEH ADMIN KOMUNITAS
        // (cek Admin Komunitas dilakukan di controller lewat isAdmin)
        // ==========================================

        Route::middleware('permission:kelola_komunitas')->group(function () {
            Route::post('/komunitas/{id}/informasi', [KelolaKomunitasController::class, 'ubahInformasiKomunitas'])
                ->whereNumber('id');
            Route::post('/komunitas/{id}/anggota/{id_anggota}/jadikan-admin', [KelolaKomunitasController::class, 'jadikanAdmin'])
                ->whereNumber(['id', 'id_anggota']);
            Route::post('/komunitas/{id}/anggota/{id_anggota}/turunkan-admin', [KelolaKomunitasController::class, 'turunkanAdmin'])
                ->whereNumber(['id', 'id_anggota']);
            Route::post('/komunitas/{id}/anggota/{id_anggota}/keluarkan', [KelolaKomunitasController::class, 'keluarkanAnggotaKomunitas'])
                ->whereNumber(['id', 'id_anggota']);
            Route::delete('/posting/{id}', [KelolaKomunitasController::class, 'hapusPosting'])
                ->whereNumber('id');
            Route::delete('/komentar/{id}', [KelolaKomunitasController::class, 'hapusKomentar'])
                ->whereNumber('id');
        });

        // ==========================================
        // FASE 3 PB-07: TAG ANGGOTA (@username)
        // ==========================================

        Route::get('/komunitas/{id}/cek-tag', [PostingController::class, 'cekAnggotaTag'])
            ->whereNumber('id')
            ->middleware('permission:lihat_beranda_komunitas');
        
        
        // ==========================================
        // FASE 3 PB-08: LAPORAN KONTEN (POSTING & KOMENTAR)
        // ==========================================

        // Melaporkan — anggota komunitas (bukan Admin Komunitas, bukan konten sendiri; dicek di controller)
        Route::middleware('permission:laporkan_konten')->group(function () {
            Route::post('/posting/{id}/laporkan', [LaporanKontenController::class, 'laporkanPosting'])
                ->whereNumber('id');
            Route::post('/komentar/{id}/laporkan', [LaporanKontenController::class, 'laporkanKomentar'])
                ->whereNumber('id');
        });

        // Meninjau — khusus Admin Komunitas (dicek di controller lewat isAdmin)
        Route::middleware('permission:kelola_komunitas')->group(function () {
            Route::get('/komunitas/{id}/laporan', [LaporanKontenController::class, 'lihatLaporanKonten'])
                ->whereNumber('id');

            Route::prefix('laporan-konten/{jenis_konten}/{id_konten}')
                ->whereIn('jenis_konten', ['posting', 'komentar'])
                ->whereNumber('id_konten')
                ->group(function () {
                    Route::get('/', [LaporanKontenController::class, 'lihatDetailLaporanKonten']);
                    Route::post('/hapus', [LaporanKontenController::class, 'hapusKontenTerlapor']);
                    Route::post('/hapus-keluarkan', [LaporanKontenController::class, 'hapusKontenDanKeluarkanPenulis']);
                    Route::post('/tolak', [LaporanKontenController::class, 'tolakLaporanKonten']);
                });
        });

        // ==========================================
        // FASE 3 PB-10: PELAPORAN KOMUNITAS, TURNAMEN, DAN AKUN
        // (hak melapor & satu laporan per objek dicek di controller; multipart/form-data)
        // ==========================================

        Route::middleware('permission:laporkan_objek')->group(function () {
            Route::post('/komunitas/{id}/laporkan', [LaporanObjekController::class, 'laporkanKomunitas'])
                ->whereNumber('id');
            Route::post('/turnamen/{id}/laporkan', [LaporanObjekController::class, 'laporkanTurnamen'])
                ->whereNumber('id');
            Route::post('/akun/{id_user}/laporkan', [LaporanObjekController::class, 'laporkanAkun'])
                ->whereNumber('id_user');
        });

        // ==========================================
        // PB-27 & PB-28: CHAT PLAYER, STATUS TERBACA, BLOKIR
        // (pesan baru diambil FE lewat polling pesan-terbaru)
        // ==========================================

        Route::middleware('permission:chat_player')->prefix('chat')->group(function () {

            Route::get('/percakapan', [ChatController::class, 'getDaftarPercakapan']);

            Route::get('/percakapan/{id}', [ChatController::class, 'bukaPercakapan'])->whereNumber('id');

            Route::post('/player/{idPlayerTujuan}', [ChatController::class, 'bukaHalamanPesan'])->whereNumber('idPlayerTujuan');

            Route::post('/percakapan/{id}/pesan', [ChatController::class, 'kirimPesan'])->whereNumber('id');

            Route::get('/percakapan/{id}/pesan-terbaru', [ChatController::class, 'getPesanTerbaru'])->whereNumber('id');

            Route::post('/percakapan/{id}/dibaca', [ChatController::class, 'tandaiPesanDibaca'])->whereNumber('id');

            Route::post('/percakapan/{id}/bersihkan', [ChatController::class, 'bersihkanPesan'])->whereNumber('id');

            Route::delete('/percakapan/{id}', [ChatController::class, 'hapusPercakapan'])->whereNumber('id');

            Route::post('/blokir/{idPlayerDiblokir}', [ChatController::class, 'blokirPesan'])->whereNumber('idPlayerDiblokir');

            Route::delete('/blokir/{idPlayerDiblokir}', [ChatController::class, 'bukaBlokirPesan'])->whereNumber('idPlayerDiblokir');
        });


        // ==========================================
        // MODUL 3: PERMINTAAN BERGABUNG (PB-04)
        // ==========================================

        // Player mengajukan permintaan bergabung
        Route::post('/squad/{id}/permintaan', [
            PermintaanBergabungController::class,
            'ajukan'
        ])->middleware('permission:ajukan_permintaan_squad');

        // Leader melihat, menerima, dan menolak permintaan
        Route::middleware('permission:kelola_permintaan_squad')->group(function () {

            Route::get('/squad/{id}/permintaan', [
                PermintaanBergabungController::class,
                'index'
            ]);

            Route::post('/squad/{id}/permintaan/{idPermintaan}/terima', [
                PermintaanBergabungController::class,
                'terima'
            ])->whereNumber('idPermintaan');

            Route::post('/squad/{id}/permintaan/{idPermintaan}/tolak', [
                PermintaanBergabungController::class,
                'tolak'
            ])->whereNumber('idPermintaan');

        });


        // ==========================================
        // MODUL 3: UNDANGAN SQUAD (PB-04)
        // ==========================================

        // Leader mengundang Player dan melihat undangan terkirim
        Route::middleware('permission:undang_player_squad')->group(function () {

            Route::post('/squad/{id}/undangan', [
                UndanganSquadController::class,
                'kirim'
            ]);

            Route::get('/squad/{id}/undangan', [
                UndanganSquadController::class,
                'terkirim'
            ]);

        });

        // Player melihat inbox dan menanggapi undangan
        Route::middleware('permission:tanggapi_undangan_squad')->group(function () {

            Route::get('/undangan-saya', [
                UndanganSquadController::class,
                'saya'
            ]);

            Route::post('/undangan/{idUndangan}/terima', [
                UndanganSquadController::class,
                'terima'
            ])->whereNumber('idUndangan');


            Route::post('/undangan/{idUndangan}/tolak', [
                UndanganSquadController::class,
                'tolak'
            ])->whereNumber('idUndangan');

        });

        // ==========================================
        // MODUL 3: PENDAFTARAN TURNAMEN (PB-06, PB-07, PB-08)
        // ==========================================

        // Memilih Squad dan mendaftarkan Squad ke turnamen
        Route::middleware('permission:daftar_turnamen')->group(function () {

            Route::get('/turnamen/{id}/squad-saya', [
                PendaftaranTurnamenController::class,
                'squadSaya'
            ])->whereNumber('id');

            
            // Halaman 2/2: anggota Squad untuk pilih roster
            Route::get('/turnamen/{id}/squad-saya/{idSquad}', [
                PendaftaranTurnamenController::class,
                'anggotaRoster'
            ])->whereNumber('id');

            Route::post('/turnamen/{id}/daftar', [
                PendaftaranTurnamenController::class,
                'daftar'
            ])->whereNumber('id');

        });

        // Melihat detail, status, dan bukti pembayaran pendaftaran
        Route::middleware('permission:lihat_pendaftaran_turnamen')->group(function () {

            Route::get('/pendaftaran-turnamen/{id}', [
                PendaftaranTurnamenController::class,
                'show'
            ])->whereNumber('id');

            Route::get('/pendaftaran-turnamen/{id}/bukti-pembayaran', [
                PendaftaranTurnamenController::class,
                'lihatBukti'
            ])->whereNumber('id');

            Route::get('/squad/{id}/pendaftaran-turnamen', [
                PendaftaranTurnamenController::class,
                'indexSquad'
            ]);

            // US40: daftar peserta lain (pemain di roster peserta)
            Route::get('/turnamen/{id}/peserta', [
                PendaftaranTurnamenController::class,
                'pesertaLain'
            ])->whereNumber('id');

              // Turnamen yang roster-nya memuat Player login
            Route::get('/turnamen-saya', [
                PendaftaranTurnamenController::class,
                'turnamenSaya'
            ]);

        });

        // ==========================================
        // MODUL 3: VERIFIKASI PENDAFTARAN (PB-10)
        // & SELESAIKAN TURNAMEN / BUKA ROSTER (PB-09)
        // Hanya penyelenggara turnamen tersebut (dicek di controller)
        // ==========================================

        Route::middleware('permission:kelola_pendaftaran_turnamen')->group(function () {

            Route::get('/turnamen-kelolaan/{id}/pendaftaran', [
                KelolaPendaftaranTurnamenController::class,
                'index'
            ])->whereNumber('id');

            Route::get('/turnamen-kelolaan/{id}/pendaftaran/{idPendaftaran}', [
                KelolaPendaftaranTurnamenController::class,
                'show'
            ])->whereNumber(['id', 'idPendaftaran']);

            Route::get('/turnamen-kelolaan/{id}/pendaftaran/{idPendaftaran}/bukti-pembayaran', [
                KelolaPendaftaranTurnamenController::class,
                'lihatBukti'
            ])->whereNumber(['id', 'idPendaftaran']);

            Route::post('/turnamen-kelolaan/{id}/pendaftaran/{idPendaftaran}/terima', [
                KelolaPendaftaranTurnamenController::class,
                'terima'
            ])->whereNumber(['id', 'idPendaftaran']);

            Route::post('/turnamen-kelolaan/{id}/pendaftaran/{idPendaftaran}/tolak', [
                KelolaPendaftaranTurnamenController::class,
                'tolak'
            ])->whereNumber(['id', 'idPendaftaran']);

            Route::get('/turnamen-kelolaan/{id}/peserta', [
                KelolaPendaftaranTurnamenController::class,
                'peserta'
            ])->whereNumber('id');

            // US39: detail peserta
            Route::get('/turnamen-kelolaan/{id}/peserta/{idPendaftaran}', [
                KelolaPendaftaranTurnamenController::class,
                'detailPeserta'
            ])->whereNumber(['id', 'idPendaftaran']);

        });

        // ==========================================
        // MODUL 4: KELOLA BRACKET (PB-13)
        // Hanya penyelenggara turnamen tersebut (dicek di controller)
        // ==========================================

        Route::middleware('permission:kelola_bracket')->group(function () {

            // Tab Bracket: bracket dibentuk otomatis kalau syarat terpenuhi
            Route::get('/turnamen-kelolaan/{id}/bracket', [
                KelolaBracketController::class,
                'show'
            ])->whereNumber('id');

            Route::post('/turnamen-kelolaan/{id}/bracket/acak', [
                KelolaBracketController::class,
                'acak'
            ])->whereNumber('id');

            Route::post('/turnamen-kelolaan/{id}/bracket/publikasi', [
                KelolaBracketController::class,
                'publikasi'
            ])->whereNumber('id');

            // Bagian "Deskripsi Bracket" (tambah/edit)
            Route::put('/turnamen-kelolaan/{id}/bracket/deskripsi', [
                KelolaBracketController::class,
                'ubahDeskripsi'
            ])->whereNumber('id');

            // AD Edit Babak: judul babak dan jam
            Route::put('/turnamen-kelolaan/{id}/bracket/babak/{idBabak}', [
                KelolaBracketController::class,
                'ubahBabak'
            ])->whereNumber(['id', 'idBabak']);

        });

        
        // ==========================================
        // MODUL 4: TAMPILAN BRACKET (PB-14)
        // & UPDATE / KOREKSI SKOR (PB-18, PB-19)
        // ==========================================

        // Tab Bracket untuk Player (isi tampil setelah dipublikasikan)
        Route::get('/turnamen/{id}/bracket', [
            BracketController::class,
            'show'
        ])->whereNumber('id')->middleware('permission:lihat_bracket');

        // AD Update Bracket: isi/koreksi skor langsung (khusus penyelenggara, dicek di controller)
        Route::put('/turnamen-kelolaan/{id}/pertandingan/{idPertandingan}/skor', [
            KelolaBracketController::class,
            'updateSkor'
        ])->whereNumber(['id', 'idPertandingan'])->middleware('permission:update_bracket');

        
        // ==========================================
        // MODUL 4: LAPORAN HASIL PERTANDINGAN
        // PB-15 (lapor + bukti), PB-17 (kirim ulang / sanggahan)
        // ==========================================

        Route::middleware('permission:kirim_hasil_pertandingan')->group(function () {

            // Status laporan Squad saat tombol laporan di kartu pertandingan dibuka (R6.25)
            Route::get('/turnamen/{id}/pertandingan/{idPertandingan}/laporan-saya', [
                LaporanPertandinganController::class,
                'statusSaya'
            ])->whereNumber(['id', 'idPertandingan']);

            // Kirim laporan / kirim ulang / sanggahan (multipart)
            Route::post('/turnamen/{id}/pertandingan/{idPertandingan}/laporan', [
                LaporanPertandinganController::class,
                'kirim'
            ])->whereNumber(['id', 'idPertandingan']);

        });

        // File bukti (privat): Squad pelapor & Penyelenggara (dicek di controller)
        Route::get('/laporan-pertandingan/{idLaporan}/bukti/{idBukti}', [
            LaporanPertandinganController::class,
            'lihatBukti'
        ])->whereNumber(['idLaporan', 'idBukti'])->middleware('permission:lihat_bracket');

        // ==========================================
        // MODUL 4: VERIFIKASI LAPORAN (PB-16)
        // Inbox Penyelenggara (dicek di controller)
        // ==========================================

        Route::middleware('permission:verifikasi_hasil_pertandingan')->group(function () {

            Route::get('/turnamen-kelolaan/{id}/laporan', [
                KelolaLaporanPertandinganController::class,
                'index'
            ])->whereNumber('id');

            Route::get('/turnamen-kelolaan/{id}/laporan/{idLaporan}', [
                KelolaLaporanPertandinganController::class,
                'show'
            ])->whereNumber(['id', 'idLaporan']);

            Route::post('/turnamen-kelolaan/{id}/laporan/{idLaporan}/setujui', [
                KelolaLaporanPertandinganController::class,
                'setujui'
            ])->whereNumber(['id', 'idLaporan']);

            Route::post('/turnamen-kelolaan/{id}/laporan/{idLaporan}/tolak', [
                KelolaLaporanPertandinganController::class,
                'tolak'
            ])->whereNumber(['id', 'idLaporan']);

        });

        // ==========================================
        // MODUL 4: PENGUMUMAN TURNAMEN (PB-20)
        // ==========================================

        // Penyelenggara (dicek di controller)
        Route::middleware('permission:kelola_pengumuman')->group(function () {

            Route::get('/turnamen-kelolaan/{id}/pengumuman', [
                KelolaPengumumanController::class,
                'index'
            ])->whereNumber('id');

            Route::post('/turnamen-kelolaan/{id}/pengumuman', [
                KelolaPengumumanController::class,
                'store'
            ])->whereNumber('id');

            Route::get('/turnamen-kelolaan/{id}/pengumuman/{idPengumuman}', [
                KelolaPengumumanController::class,
                'show'
            ])->whereNumber(['id', 'idPengumuman']);

            // Klik tombol Edit (batas 30 menit dari pembuatan)
            Route::post('/turnamen-kelolaan/{id}/pengumuman/{idPengumuman}/mulai-edit', [
                KelolaPengumumanController::class,
                'mulaiEdit'
            ])->whereNumber(['id', 'idPengumuman']);

            Route::put('/turnamen-kelolaan/{id}/pengumuman/{idPengumuman}', [
                KelolaPengumumanController::class,
                'update'
            ])->whereNumber(['id', 'idPengumuman']);

            Route::post('/turnamen-kelolaan/{id}/pengumuman/{idPengumuman}/batal-edit', [
                KelolaPengumumanController::class,
                'batalEdit'
            ])->whereNumber(['id', 'idPengumuman']);

            Route::delete('/turnamen-kelolaan/{id}/pengumuman/{idPengumuman}', [
                KelolaPengumumanController::class,
                'destroy'
            ])->whereNumber(['id', 'idPengumuman']);

        });

        // Peserta (anggota Squad yang pendaftarannya diterima, dicek di controller)
        Route::middleware('permission:lihat_pengumuman')->group(function () {

            Route::get('/turnamen/{id}/pengumuman', [
                PengumumanController::class,
                'index'
            ])->whereNumber('id');

            Route::get('/turnamen/{id}/pengumuman/{idPengumuman}', [
                PengumumanController::class,
                'show'
            ])->whereNumber(['id', 'idPengumuman']);

        });


        // ==========================================
        // MODUL 4: PEMBATALAN TURNAMEN (PB-25)
        // ==========================================

        // Penyelenggara (dicek di controller)
        Route::middleware('permission:ajukan_pembatalan_turnamen')->group(function () {

            Route::get('/turnamen-kelolaan/{id}/pembatalan', [
                KelolaPembatalanTurnamenController::class,
                'index'
            ])->whereNumber('id');

            Route::post('/turnamen-kelolaan/{id}/pembatalan', [
                KelolaPembatalanTurnamenController::class,
                'store'
            ])->whereNumber('id');

            Route::get('/turnamen-kelolaan/pembatalan/{idPengajuan}/bukti/{idBukti}', [
                KelolaPembatalanTurnamenController::class,
                'lihatBukti'
            ])->whereNumber(['idPengajuan', 'idBukti']);

        });

        
        // ==========================================
        // MODUL 4: PENGEMBALIAN DANA / REFUND (PB-26)
        // ==========================================

        // Peserta: lihat status refund (semua anggota squad peserta, dicek di controller)
        Route::middleware('permission:lihat_pendaftaran_turnamen')->group(function () {

            Route::get('/turnamen/{id}/refund', [
                RefundTurnamenController::class,
                'show'
            ])->whereNumber('id');

            Route::get('/turnamen/{id}/refund/file/{jenis}', [
                RefundTurnamenController::class,
                'lihatFile'
            ])->whereNumber('id')->whereIn('jenis', ['qris', 'bukti-transfer']);

        });

        // Peserta: isi data refund (hanya pendaftar, dicek di controller)
        Route::post('/turnamen/{id}/refund', [
            RefundTurnamenController::class,
            'store'
        ])->whereNumber('id')->middleware('permission:isi_data_refund_turnamen');

        // Penyelenggara (dicek di controller)
        Route::middleware('permission:kelola_refund_turnamen')->group(function () {

            Route::get('/turnamen-kelolaan/{id}/refund', [
                KelolaRefundTurnamenController::class,
                'index'
            ])->whereNumber('id');

            Route::post('/turnamen-kelolaan/{id}/refund/{idRefund}/bukti-transfer', [
                KelolaRefundTurnamenController::class,
                'unggahBukti'
            ])->whereNumber(['id', 'idRefund']);

            Route::get('/turnamen-kelolaan/{id}/refund/{idRefund}/file/{jenis}', [
                KelolaRefundTurnamenController::class,
                'lihatFile'
            ])->whereNumber(['id', 'idRefund'])->whereIn('jenis', ['qris', 'bukti-transfer']);

        });

        
        // ==========================================
        // MODUL 4: PERPANJANGAN JADWAL (PB-24)
        // ==========================================

        // Penyelenggara (dicek di controller)
        Route::middleware('permission:perpanjang_jadwal_turnamen')->group(function () {

            Route::get('/turnamen-kelolaan/{id}/perpanjangan-jadwal', [
                KelolaPerpanjanganJadwalController::class,
                'lihatInfoPerpanjangan'
            ])->whereNumber('id');

            Route::put('/turnamen-kelolaan/{id}/perpanjangan-jadwal', [
                KelolaPerpanjanganJadwalController::class,
                'perpanjangJadwal'
            ])->whereNumber('id');

        });
        

        // NONAKTIF SEMENTARA: status "selesai" ditetapkan saat bracket
        // menemukan pemenang (Sprint 3), bukan lewat tombol.
        // Kode KelolaPendaftaranTurnamenController@selesaikan dan
        // PendaftaranTurnamenService::selesaikanTurnamen() tetap disimpan.
        
        // Route::post('/turnamen-kelolaan/{id}/selesaikan', [
        //     KelolaPendaftaranTurnamenController::class,
        //     'selesaikan'
        // ])->whereNumber('id')->middleware('permission:selesaikan_turnamen');


        // Mengubah pengajuan ketika mendapatkan kesempatan revisi
        Route::middleware('permission:ubah_pengajuan_turnamen')->group(function () {

            Route::post('/pengajuan-turnamen/{id}/start-edit', [
                PengajuanTurnamenController::class,
                'startEdit'
            ]);

            Route::post('/pengajuan-turnamen/{id}/cancel-edit', [
                PengajuanTurnamenController::class,
                'cancelEdit'
            ]);
            Route::put('/pengajuan-turnamen/{id}', [
                PengajuanTurnamenController::class,
                'update'
            ]);

        });

    });

});


// ==========================================
// ADMIN PANEL
// ==========================================

Route::middleware(['auth:sanctum', 'role:admin'])
    ->prefix('admin')
    ->group(function () {

       
    // ==========================================
    // KELOLA PENGAJUAN TURNAMEN
    // TETAP BISA DIAKSES MESKIPUN TENGGAT HABIS
    // ==========================================

    // Melihat seluruh pengajuan
    Route::get('/pengajuan-turnamen', [
        AdminPengajuanTurnamenController::class,
        'index'
    ])->middleware('permission:lihat_semua_pengajuan_turnamen');

    // Melihat detail pengajuan
    Route::get('/pengajuan-turnamen/{id}', [
        AdminPengajuanTurnamenController::class,
        'show'
    ])->middleware('permission:lihat_semua_pengajuan_turnamen');

    // Melihat file KTP pengajuan
    Route::get('/pengajuan-turnamen/{id}/ktp', [
        AdminPengajuanTurnamenController::class,
        'lihatKtp'
    ])->middleware('permission:lihat_semua_pengajuan_turnamen');

    // Menyetujui pengajuan
    Route::post('/pengajuan-turnamen/{id}/approve', [
        AdminPengajuanTurnamenController::class,
        'approve'
    ])->middleware('permission:setujui_pengajuan_turnamen');

    // Menolak pengajuan
    Route::post('/pengajuan-turnamen/{id}/reject', [
        AdminPengajuanTurnamenController::class,
        'reject'
    ])->middleware('permission:tolak_pengajuan_turnamen');

    // Memberikan revisi
    Route::post('/pengajuan-turnamen/{id}/revision', [
        AdminPengajuanTurnamenController::class,
        'requestRevision'
    ])->middleware('permission:berikan_revisi_pengajuan_turnamen');

    // Mengembalikan pengajuan ke antrean verifikasi
    Route::post('/pengajuan-turnamen/{id}/release', [
        AdminPengajuanTurnamenController::class,
        'release'
    ])->middleware('permission:lihat_semua_pengajuan_turnamen');


    // ==========================================
    // VERIFIKASI PEMBATALAN TURNAMEN (PB-25)
    // TETAP BISA DIAKSES MESKIPUN TENGGAT HABIS
    // ==========================================

    Route::middleware('permission:verifikasi_pembatalan_turnamen')->group(function () {

        Route::get('/pembatalan-turnamen', [
            AdminPembatalanTurnamenController::class,
            'index'
        ]);

        Route::get('/pembatalan-turnamen/{id}', [
            AdminPembatalanTurnamenController::class,
            'show'
        ])->whereNumber('id');

        Route::get('/pembatalan-turnamen/{id}/bukti/{idBukti}', [
            AdminPembatalanTurnamenController::class,
            'lihatBukti'
        ])->whereNumber(['id', 'idBukti']);
        
        Route::get('/pembatalan-turnamen/{id}/ktp', [
            AdminPembatalanTurnamenController::class,
            'lihatKtp'
        ])->whereNumber('id');

        Route::post('/pembatalan-turnamen/{id}/setujui', [
            AdminPembatalanTurnamenController::class,
            'setujui'
        ])->whereNumber('id');

        Route::post('/pembatalan-turnamen/{id}/tolak', [
            AdminPembatalanTurnamenController::class,
            'tolak'
        ])->whereNumber('id');

    });

    // ==========================================
    // FASE 3 PB-11 & PB-12: TINJAU LAPORAN KOMUNITAS, TURNAMEN, DAN AKUN
    // Sanksi hanya dijatuhkan dari laporan. TETAP BISA DIAKSES MESKIPUN TENGGAT HABIS.
    // ==========================================

    Route::middleware('permission:tinjau_laporan_objek')->prefix('laporan-objek')->group(function () {

        Route::post('/komunitas/{id}/hentikan', [TinjauLaporanController::class, 'hentikanKomunitas'])
            ->whereNumber('id');
        Route::post('/turnamen/{id}/hentikan', [TinjauLaporanController::class, 'hentikanTurnamen'])
            ->whereNumber('id');
        // PB-11 mode lihat saja: tab Anggota komunitas terlapor (read-only)
        Route::get('/komunitas/{id}/anggota', [TinjauLaporanController::class, 'lihatDaftarAnggotaKomunitas'])
            ->whereNumber('id');
        // Revisi PB-18: cekTurnamenAktifAkun menggantikan lihatFormSanksi (path lama /form-sanksi tetap dilayani)
        Route::get('/akun/{id_user}/turnamen-aktif', [TinjauLaporanController::class, 'cekTurnamenAktifAkun'])
            ->whereNumber('id_user');
        Route::get('/akun/{id_user}/form-sanksi', [TinjauLaporanController::class, 'cekTurnamenAktifAkun'])
            ->whereNumber('id_user');
        Route::post('/akun/{id_user}/sanksi', [TinjauLaporanController::class, 'jatuhkanSanksiLaporan'])
            ->whereNumber('id_user');

        Route::prefix('{jenis_objek}')
            ->whereIn('jenis_objek', ['komunitas', 'turnamen', 'akun'])
            ->group(function () {
                Route::get('/', [TinjauLaporanController::class, 'lihatDaftarLaporanObjek']);
                Route::get('/{id_objek}', [TinjauLaporanController::class, 'lihatDetailLaporanObjek'])
                    ->whereNumber('id_objek');
                Route::get('/{id_objek}/objek', [TinjauLaporanController::class, 'lihatObjekTerlapor'])
                    ->whereNumber('id_objek');
                Route::post('/{id_objek}/tolak', [TinjauLaporanController::class, 'tolakLaporanObjek'])
                    ->whereNumber('id_objek');
            });
    });

    // ==========================================
    // FASE 3 PB-14: TINJAU BANDING (Inbox di halaman Laporan)
    // TETAP BISA DIAKSES MESKIPUN TENGGAT HABIS
    // ==========================================

    Route::middleware('permission:tinjau_banding')->prefix('banding')->group(function () {
        Route::get('/jumlah-menunggu', [AdminBandingController::class, 'lihatJumlahInboxMenunggu']);
        Route::get('/', [AdminBandingController::class, 'lihatDaftarBanding']);
        Route::get('/{id_banding}', [AdminBandingController::class, 'lihatDetailBanding'])->whereNumber('id_banding');
        Route::post('/{id_banding}/terima', [AdminBandingController::class, 'terimaBanding'])->whereNumber('id_banding');
        Route::post('/{id_banding}/tolak', [AdminBandingController::class, 'tolakBanding'])->whereNumber('id_banding');
    });

    // ==========================================
    // REVISI PB-18 & PB-19: INBOX TAB TURNAMEN & KOMUNITAS (paling lama diajukan di atas)
    // TETAP BISA DIAKSES MESKIPUN TENGGAT HABIS
    // ==========================================

    Route::middleware('permission:tinjau_banding')->prefix('banding-turnamen')->group(function () {
        Route::get('/', [AdminBandingTurnamenController::class, 'lihatDaftarBandingTurnamen']);
        Route::get('/{id}', [AdminBandingTurnamenController::class, 'lihatDetailBandingTurnamen'])->whereNumber('id');
        Route::post('/{id}/terima', [AdminBandingTurnamenController::class, 'terimaBandingTurnamen'])->whereNumber('id');
        Route::post('/{id}/tolak', [AdminBandingTurnamenController::class, 'tolakBandingTurnamen'])->whereNumber('id');
    });

    Route::middleware('permission:tinjau_banding')->prefix('banding-komunitas')->group(function () {
        Route::get('/', [AdminBandingKomunitasController::class, 'lihatDaftarBandingKomunitas']);
        Route::get('/{id}', [AdminBandingKomunitasController::class, 'lihatDetailBandingKomunitas'])->whereNumber('id');
        Route::post('/{id}/terima', [AdminBandingKomunitasController::class, 'terimaBandingKomunitas'])->whereNumber('id');
        Route::post('/{id}/tolak', [AdminBandingKomunitasController::class, 'tolakBandingKomunitas'])->whereNumber('id');
    });

    // ==========================================
    // FASE 3 PB-15: DASHBOARD ADMIN (5 kartu ringkasan)
    // TETAP BISA DIAKSES MESKIPUN TENGGAT HABIS
    // ==========================================

    Route::get('/dashboard/ringkasan', [DashboardAdminController::class, 'lihatDashboardAdmin'])
        ->middleware('permission:lihat_dashboard_admin');




        // ==========================================
        // ADMIN PANEL LAINNYA
        // AKAN TERKUNCI JIKA ADA PENGAJUAN TERLAMBAT
        // ==========================================

        Route::middleware(['admin.pengajuan.deadline', 'admin.pembatalan.deadline'])->group(function () {

            // ==========================================
            // ADMIN PROFILE
            // ==========================================

            Route::get('/profile', [
                AdminProfileController::class,
                'show'
            ]);

            Route::put('/profile', [
                AdminProfileController::class,
                'update'
            ]);


            // ==========================================
            // DASHBOARD
            // ==========================================

            Route::get('/dashboard', [
                AdminController::class,
                'dashboard'
            ])->middleware('permission:lihat_dashboard');


            // ==========================================
            // KELOLA USER
            // ==========================================

            Route::get('/users', [
                UserManagementController::class,
                'index'
            ])->middleware('permission:lihat_data_user');

            Route::post('/users', [
                UserManagementController::class,
                'store'
            ])->middleware('permission:tambah_data_user');

            Route::get('/users/permissions', [
                UserPermissionController::class,
                'indexAll'
            ])->middleware('permission:atur_permission_user');

            Route::get('/users/{id}', [
                UserManagementController::class,
                'show'
            ])->middleware('permission:lihat_data_user');

            Route::patch('/users/{id}', [
                UserManagementController::class,
                'update'
            ])->middleware('permission:ubah_data_user');

            Route::delete('/users/{id}', [
                UserManagementController::class,
                'destroy'
            ])->middleware('permission:hapus_data_user');


            // ==========================================
            // KELOLA ROLE
            // ==========================================

            Route::get('/roles', [
                RoleManagementController::class,
                'index'
            ])->middleware('permission:kelola_role');

            Route::get('/roles/{id}', [
                RoleManagementController::class,
                'show'
            ])->middleware('permission:kelola_role');

            Route::post('/roles', [
                RoleManagementController::class,
                'store'
            ])->middleware('permission:kelola_role');

            Route::patch('/roles/{id}', [
                RoleManagementController::class,
                'update'
            ])->middleware('permission:kelola_role');

            Route::delete('/roles/{id}', [
                RoleManagementController::class,
                'destroy'
            ])->middleware('permission:kelola_role');


            // ==========================================
            // KELOLA PERMISSION
            // ==========================================

            Route::get('/permissions', [
                PermissionManagementController::class,
                'index'
            ])->middleware('permission:kelola_permission');

            Route::get('/permissions/{id}', [
                PermissionManagementController::class,
                'show'
            ])->middleware('permission:kelola_permission');

            Route::post('/permissions', [
                PermissionManagementController::class,
                'store'
            ])->middleware('permission:kelola_permission');

            Route::patch('/permissions/{id}', [
                PermissionManagementController::class,
                'update'
            ])->middleware('permission:kelola_permission');

            Route::delete('/permissions/{id}', [
                PermissionManagementController::class,
                'destroy'
            ])->middleware('permission:kelola_permission');


            // ==========================================
            // PENGATURAN ROLE & PERMISSION
            // ==========================================

            Route::get('/roles/{id}/permissions', [
                RolePermissionController::class,
                'index'
            ])->middleware('permission:atur_permission_role');

            Route::post('/roles/{id}/permissions', [
                RolePermissionController::class,
                'store'
            ])->middleware('permission:atur_permission_role');


            // ==========================================
            // PENGATURAN USER & ROLE
            // ==========================================

            Route::get('/users/{id}/roles', [
                UserRoleController::class,
                'index'
            ])->middleware('permission:atur_role_user');

            Route::post('/users/{id}/roles', [
                UserRoleController::class,
                'store'
            ])->middleware('permission:atur_role_user');


            // ==========================================
            // PENGATURAN USER & PERMISSION
            // ==========================================

            Route::get('/users/{id}/permissions', [
                UserPermissionController::class,
                'index'
            ])->middleware('permission:atur_permission_user');

            Route::post('/users/{id}/permissions', [
                UserPermissionController::class,
                'update'
            ])->middleware('permission:atur_permission_user');


            // ==========================================
            // KELOLA GAME ADMIN
            // ==========================================

            Route::get('/games', [
                GameController::class,
                'index'
            ])->middleware('permission:lihat_data_game');

            Route::get('/games/{id}', [
                GameController::class,
                'show'
            ])->middleware('permission:lihat_data_game');

            Route::post('/games', [
                GameController::class,
                'store'
            ])->middleware('permission:tambah_data_game');

            Route::patch('/games/{id}', [
                GameController::class,
                'update'
            ])->middleware('permission:ubah_data_game');

            Route::delete('/games/{id}', [
                GameController::class,
                'destroy'
            ])->middleware('permission:hapus_data_game');


            // ==========================================
            // KELOLA KATEGORI
            // ==========================================

            Route::get('/categories', [
                KategoriController::class,
                'index'
            ])->middleware('permission:lihat_data_kategori');

            Route::get('/categories/{id}', [
                KategoriController::class,
                'show'
            ])->middleware('permission:lihat_data_kategori');

            Route::post('/categories', [
                KategoriController::class,
                'store'
            ])->middleware('permission:tambah_data_kategori');

            Route::patch('/categories/{id}', [
                KategoriController::class,
                'update'
            ])->middleware('permission:ubah_data_kategori');

            Route::delete('/categories/{id}', [
                KategoriController::class,
                'destroy'
            ])->middleware('permission:hapus_data_kategori');

            
            // ==========================================
            // FASE 3 PB-02: MODERASI PENGAJUAN KOMUNITAS
            // ==========================================

            Route::middleware('permission:verifikasi_pengajuan_komunitas')
                ->prefix('pengajuan-komunitas')
                ->group(function () {
                    Route::get('/', [VerifikasiKomunitasController::class, 'lihatDaftarPengajuanKomunitas']);
                    // Revisi Sprint 3 PB-17: riwayat (F3-US66) — didaftarkan sebelum /{id}
                    Route::get('/riwayat', [VerifikasiKomunitasController::class, 'lihatRiwayatPengajuanKomunitas']);
                    Route::get('/{id}', [VerifikasiKomunitasController::class, 'lihatDetailPengajuanKomunitas'])->whereNumber('id');
                    Route::post('/{id}/setujui', [VerifikasiKomunitasController::class, 'setujuiPengajuanKomunitas'])->whereNumber('id');
                    Route::post('/{id}/tolak', [VerifikasiKomunitasController::class, 'tolakPengajuanKomunitas'])->whereNumber('id');
                    // Revisi Sprint 3 PB-17: minta revisi (F3-US60)
                    Route::post('/{id}/revisi', [VerifikasiKomunitasController::class, 'mintaRevisiPengajuanKomunitas'])->whereNumber('id');
                });

        });

    });
