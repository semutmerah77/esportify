<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\AnggotaKomunitas;
use App\Models\KomentarPosting;
use App\Models\Komunitas;
use App\Models\LaporanKonten;
use App\Models\Notification;
use App\Models\PostingKomunitas;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Fase 3 PB-08 — Laporan Konten (US15, US23, US24, US32; R15.01–R15.09, R16.04).
 * SD Melaporkan Postingan Komunitas, SD Melaporkan Komentar, SD Tinjau Laporan Konten Komunitas.
 * Melapor: anggota aktif, bukan konten sendiri, bukan Admin Komunitas, satu kali per konten.
 * Meninjau: hanya Admin Komunitas di komunitas tersebut (isAdmin). Laporan atas konten milik admin
 * yang sedang login tetap ditampilkan (milik_sendiri) tetapi tindakannya ditolak (R15.09).
 * Revisi: kategori terbanyak Lainnya → Admin Komunitas wajib mengisi keterangan pelanggaran sendiri
 * saat Hapus Konten / Hapus Konten dan Keluarkan Penulis (keterangan pelapor tidak dipakai).
 */
class LaporanKontenController extends Controller
{
    /** R15.09 */
    private const PESAN_KONTEN_SENDIRI = 'Laporan atas kontenmu ditindaklanjuti oleh Admin Komunitas lain.';

    /** Revisi Sprint 3 (R13.01, R15.09): satu-satunya Admin Komunitas hanya boleh Hapus Konten atas kontennya sendiri. */
    private const PESAN_HANYA_HAPUS = 'Kamu satu-satunya Admin Komunitas, sehingga atas kontenmu sendiri hanya dapat memilih Hapus Konten.';

    /** Nilai tindakan_tersedia di respons daftar & detail laporan. */
    private const TINDAKAN_HAPUS = 'hapus';
    private const TINDAKAN_HAPUS_KELUARKAN = 'hapus_keluarkan';
    private const TINDAKAN_TOLAK = 'tolak';

    /** Catatan SA PB-08: label tindakan di respons (field tindakan), urutan tombol FE. */
    private const LABEL_TINDAKAN = [
        self::TINDAKAN_HAPUS => 'Hapus Konten',
        self::TINDAKAN_HAPUS_KELUARKAN => 'Hapus & Keluarkan',
        self::TINDAKAN_TOLAK => 'Tolak',
    ];

    /** R16.04 (revisi) */
    private const PESAN_KETERANGAN_WAJIB = 'Keterangan wajib diisi karena kategori pelanggaran terbanyak adalah Lainnya.';

    /**
     * POST /posting/{id}/laporkan     body: { kategori_laporan, keterangan? }
     * Class Player: laporkanPosting(id_posting, kategori_laporan, keterangan) — US23.
     */
    public function laporkanPosting(Request $request, $id)
    {
        return $this->laporkan($request, LaporanKonten::JENIS_POSTING, $id);
    }

    /**
     * POST /komentar/{id}/laporkan    body: { kategori_laporan, keterangan? }
     * Class Player: laporkanKomentar(id_komentar, kategori_laporan, keterangan) — US24.
     */
    public function laporkanKomentar(Request $request, $id)
    {
        return $this->laporkan($request, LaporanKonten::JENIS_KOMENTAR, $id);
    }

    /**
     * GET /komunitas/{id}/laporan?page=
     * Class Player: lihatLaporanKonten(id_komunitas) — tab Laporan (R15.08).
     * Dikelompokkan per konten, urut jumlah pelapor terbanyak. Khusus Admin Komunitas.
     */
    public function lihatLaporanKonten(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $komunitas = Komunitas::aktif()->find($id);
        if (!$komunitas) {
            return $this->tidakDitemukan('Komunitas tidak ditemukan.');
        }

        // SD: isAdmin(id_komunitas, id_player)
        if (!AnggotaKomunitas::isAdmin($komunitas->id_komunitas, $player->id_player)) {
            return $this->dilarang('Hanya Admin Komunitas yang dapat melihat laporan.');
        }

        // SD: getLaporanPerKonten(id_komunitas)
        $daftarLaporan = LaporanKonten::getLaporanPerKonten($komunitas->id_komunitas);
        $item = collect($daftarLaporan->items());

        // Konten & kategori terbanyak untuk semua item di halaman ini (tanpa N+1)
        $idPosting = $item->where('jenis_konten', LaporanKonten::JENIS_POSTING)->pluck('id_konten')->all();
        $idKomentar = $item->where('jenis_konten', LaporanKonten::JENIS_KOMENTAR)->pluck('id_konten')->all();
        $daftarPosting = $idPosting
            ? PostingKomunitas::with('player.user:id_user,username')->whereIn('id_posting', $idPosting)->get()->keyBy('id_posting')
            : collect();
        $daftarKomentar = $idKomentar
            ? KomentarPosting::with(['player.user:id_user,username', 'posting.player.user:id_user,username'])
                ->whereIn('id_komentar', $idKomentar)->get()->keyBy('id_komentar')
            : collect();
        $kategoriTerbanyak = $this->kategoriTerbanyakPerKonten($item);
        $satuSatunyaAdmin = AnggotaKomunitas::jumlahAdmin($komunitas->id_komunitas) === 1;

        return response()->json([
            'success' => true,
            'message' => $daftarLaporan->total() > 0
                ? 'Daftar laporan berhasil diambil.'
                : 'Belum ada laporan yang perlu ditinjau.',
            'data' => $item->map(function ($l) use ($daftarPosting, $daftarKomentar, $kategoriTerbanyak, $player, $satuSatunyaAdmin) {
                $konten = $l->jenis_konten === LaporanKonten::JENIS_POSTING
                    ? $daftarPosting->get($l->id_konten)
                    : $daftarKomentar->get($l->id_konten);
                $kategori = $kategoriTerbanyak[$l->jenis_konten . ':' . $l->id_konten]['kategori'] ?? null;

                return [
                    'jenis_konten' => $l->jenis_konten,
                    'id_konten' => (int) $l->id_konten,
                    'jumlah_pelapor' => (int) $l->jumlah_pelapor,
                    'kategori_terbanyak' => $kategori,
                    'jumlah_kategori_terbanyak' => $kategoriTerbanyak[$l->jenis_konten . ':' . $l->id_konten]['jumlah'] ?? 0,
                    // Revisi R16.04: kategori terbanyak Lainnya → admin wajib isi keterangan saat menghapus
                    'wajib_keterangan' => $kategori === LaporanKonten::KATEGORI_LAINNYA,
                    'laporan_pertama' => $l->laporan_pertama ? (string) $l->laporan_pertama : null,
                    'laporan_terakhir' => $l->laporan_terakhir ? (string) $l->laporan_terakhir : null,
                    'konten' => $konten ? $this->ringkasKonten($l->jenis_konten, $konten) : null,
                    // R15.09: laporan atas konten milik admin yang sedang login → tombol tindakan nonaktif
                    'milik_sendiri' => $konten && (int) $konten->id_player === (int) $player->id_player,
                    // Revisi Sprint 3: tombol yang boleh aktif (admin tunggal atas konten sendiri → hanya hapus)
                    'tindakan_tersedia' => $this->tindakanTersedia(
                        $konten && (int) $konten->id_player === (int) $player->id_player,
                        $satuSatunyaAdmin
                    ),
                    // Catatan SA PB-08: ['Hapus Konten', 'Hapus & Keluarkan', 'Tolak'] / ['Hapus Konten'] / []
                    'tindakan' => $this->labelTindakan($this->tindakanTersedia(
                        $konten && (int) $konten->id_player === (int) $player->id_player,
                        $satuSatunyaAdmin
                    )),
                ];
            })->values(),
            'meta' => [
                'halaman' => $daftarLaporan->currentPage(),
                'per_halaman' => $daftarLaporan->perPage(),
                'total' => $daftarLaporan->total(),
                'halaman_terakhir' => $daftarLaporan->lastPage(),
            ],
        ]);
    }

    /**
     * GET /laporan-konten/{jenis_konten}/{id_konten}?page=
     * Class Player: lihatDetailLaporanKonten(jenis_konten, id_konten) — detail laporan & konten terlapor.
     */
    public function lihatDetailLaporanKonten(Request $request, $jenisKonten, $idKonten)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        // SD: find(id_konten) — posting / komentar
        $konten = $this->temukanKonten($jenisKonten, $idKonten);
        if (!$konten) {
            return $this->tidakDitemukan('Konten tidak ditemukan.');
        }
        $idKomunitas = $this->idKomunitas($jenisKonten, $konten);

        if (!AnggotaKomunitas::isAdmin($idKomunitas, $player->id_player)) {
            return $this->dilarang('Hanya Admin Komunitas yang dapat melihat laporan.');
        }

        // SD: where(jenis_konten, id_konten, status_laporan = 'Menunggu')
        $detailLaporan = LaporanKonten::with('pelapor.user:id_user,username')
            ->where('jenis_konten', $jenisKonten)
            ->where('id_konten', $konten->getKey())
            ->where('status_laporan', LaporanKonten::STATUS_MENUNGGU)
            ->orderBy('created_at')
            ->orderBy('id_laporan_konten')
            ->paginate(LaporanKonten::PER_HALAMAN);

        if ($detailLaporan->total() === 0) {
            return $this->tidakDitemukan('Tidak ada laporan yang menunggu untuk konten ini.');
        }

        $ringkasanKategori = LaporanKonten::where('jenis_konten', $jenisKonten)
            ->where('id_konten', $konten->getKey())
            ->where('status_laporan', LaporanKonten::STATUS_MENUNGGU)
            ->groupBy('kategori_laporan')
            ->select('kategori_laporan', DB::raw('COUNT(*) as jumlah'), DB::raw('MIN(created_at) as pertama'))
            ->orderByDesc('jumlah')
            ->orderBy('pertama')
            ->get();

        $konten->loadMissing($jenisKonten === LaporanKonten::JENIS_POSTING
            ? ['player.user:id_user,username']
            : ['player.user:id_user,username', 'posting.player.user:id_user,username']);

        $kategoriTerbanyak = $ringkasanKategori->first()?->kategori_laporan;
        $milikSendiri = (int) $konten->id_player === (int) $player->id_player;
        $satuSatunyaAdmin = $milikSendiri && AnggotaKomunitas::jumlahAdmin($idKomunitas) === 1;

        return response()->json([
            'success' => true,
            'message' => 'Detail laporan berhasil diambil.',
            'data' => [
                'jenis_konten' => $jenisKonten,
                'id_konten' => $konten->getKey(),
                'id_komunitas' => $idKomunitas,
                'konten' => $this->ringkasKonten($jenisKonten, $konten),
                // R15.09: tombol tindakan nonaktif + keterangan
                'milik_sendiri' => $milikSendiri,
                'keterangan_milik_sendiri' => $milikSendiri
                    ? ($satuSatunyaAdmin ? self::PESAN_HANYA_HAPUS : self::PESAN_KONTEN_SENDIRI)
                    : null,
                // Revisi Sprint 3 (R13.01, R15.09): tombol yang boleh aktif
                'tindakan_tersedia' => $this->tindakanTersedia($milikSendiri, $satuSatunyaAdmin),
                // Catatan SA PB-08: ['Hapus Konten', 'Hapus & Keluarkan', 'Tolak'] / ['Hapus Konten'] / []
                'tindakan' => $this->labelTindakan($this->tindakanTersedia($milikSendiri, $satuSatunyaAdmin)),
                'jumlah_pelapor' => $detailLaporan->total(),
                'kategori_terbanyak' => $kategoriTerbanyak,
                'jumlah_kategori_terbanyak' => (int) ($ringkasanKategori->first()?->jumlah ?? 0),
                // Revisi R16.04: tampilkan input keterangan wajib di popup Hapus / Hapus dan Keluarkan
                'wajib_keterangan' => $kategoriTerbanyak === LaporanKonten::KATEGORI_LAINNYA,
                'maks_keterangan' => LaporanKonten::MAKS_KETERANGAN,
                'ringkasan_kategori' => $ringkasanKategori->map(fn ($k) => [
                    'kategori_laporan' => $k->kategori_laporan,
                    'jumlah' => (int) $k->jumlah,
                ])->values(),
                'laporan' => collect($detailLaporan->items())->map(fn ($l) => [
                    'id_laporan_konten' => $l->id_laporan_konten,
                    'pelapor' => $l->pelapor ? [
                        'id_player' => $l->pelapor->id_player,
                        'username' => $l->pelapor->user?->username,
                        'avatar_url' => $l->pelapor->avatar ? asset('storage/' . $l->pelapor->avatar) : null,
                    ] : null,
                    'kategori_laporan' => $l->kategori_laporan,
                    'keterangan' => $l->keterangan,
                    'created_at' => $l->created_at?->toDateTimeString(),
                ])->values(),
            ],
            'meta' => [
                'halaman' => $detailLaporan->currentPage(),
                'per_halaman' => $detailLaporan->perPage(),
                'total' => $detailLaporan->total(),
                'halaman_terakhir' => $detailLaporan->lastPage(),
            ],
        ]);
    }

    /**
     * POST /laporan-konten/{jenis_konten}/{id_konten}/hapus     body: { keterangan? }
     * Class Player: hapusKontenTerlapor(jenis_konten, id_konten, keterangan_pelanggaran) — R15.09, R16.04.
     * Kategori pelanggaran = kategori laporan terbanyak (getKategoriTerbanyak).
     * Kategori Lainnya → keterangan wajib diisi Admin Komunitas.
     */
    public function hapusKontenTerlapor(Request $request, $jenisKonten, $idKonten)
    {
        return $this->tindaklanjutiLaporan($request, $jenisKonten, $idKonten, false);
    }

    /**
     * POST /laporan-konten/{jenis_konten}/{id_konten}/hapus-keluarkan     body: { keterangan? }
     * Class Player: hapusKontenDanKeluarkanPenulis(jenis_konten, id_konten, keterangan_pelanggaran) — R13.01, R15.09, R16.04.
     * Penulis tidak dikeluarkan jika sudah tidak aktif. Laporan atas konten milik admin sendiri ditolak (R15.09).
     */
    public function hapusKontenDanKeluarkanPenulis(Request $request, $jenisKonten, $idKonten)
    {
        return $this->tindaklanjutiLaporan($request, $jenisKonten, $idKonten, true);
    }

    /**
     * POST /laporan-konten/{jenis_konten}/{id_konten}/tolak
     * Class Player: tolakLaporanKonten(jenis_konten, id_konten) — R15.07, R15.09.
     * Tanpa notifikasi; konten tetap tersembunyi bagi pelapor (R15.06).
     */
    public function tolakLaporanKonten(Request $request, $jenisKonten, $idKonten)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $hasil = DB::transaction(function () use ($jenisKonten, $idKonten, $player) {
            $konten = $this->temukanKonten($jenisKonten, $idKonten, true);
            if (!$konten) {
                return [404, 'Konten tidak ditemukan.'];
            }
            $idKomunitas = $this->idKomunitas($jenisKonten, $konten);
            if (!AnggotaKomunitas::isAdmin($idKomunitas, $player->id_player)) {
                return [403, 'Hanya Admin Komunitas yang dapat meninjau laporan.'];
            }
            // SD: validasiHakTindakan(kontenTerlapor, 'Tolak Laporan') — R15.09 (admin tunggal pun tidak boleh Tolak Laporan)
            if ($gagal = $this->validasiHakTindakan($konten, $player->id_player, $idKomunitas, self::TINDAKAN_TOLAK)) {
                return $gagal;
            }
            $jumlah = $this->jumlahLaporanMenunggu($jenisKonten, $konten->getKey());
            if ($jumlah === 0) {
                return [422, 'Laporan untuk konten ini sudah ditinjau.'];
            }

            // SD: tolak(jenis_konten, id_konten)
            LaporanKonten::tolak($jenisKonten, $konten->getKey());

            return ['konten' => $konten, 'jumlah' => $jumlah];
        });

        if (isset($hasil[0])) {
            return $this->gagalTindakan($hasil);
        }

        return response()->json([
            'success' => true,
            'message' => 'Laporan ditolak. Konten tetap ditampilkan.',
            'data' => [
                'jenis_konten' => $jenisKonten,
                'id_konten' => $hasil['konten']->getKey(),
                'jumlah_laporan_ditolak' => $hasil['jumlah'],
            ],
        ]);
    }

    // ==========================================================
    // Proses bersama
    // ==========================================================

    /** SD Melaporkan Posting/Komentar: validasiLaporan → sudahMelaporkan → create (R15.01–R15.06). */
    private function laporkan(Request $request, string $jenisKonten, $idKonten)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $label = $jenisKonten === LaporanKonten::JENIS_POSTING ? 'posting' : 'komentar';
        $konten = $this->temukanKonten($jenisKonten, $idKonten);
        if (!$konten) {
            return $this->tidakDitemukan(ucfirst($label) . ' tidak ditemukan.');
        }
        $idKomunitas = $this->idKomunitas($jenisKonten, $konten);

        // R15.01: hanya anggota aktif, bukan Admin Komunitas, bukan konten milik sendiri
        $keanggotaan = AnggotaKomunitas::cekKeanggotaan($idKomunitas, $player->id_player);
        if ($keanggotaan?->status_anggota !== AnggotaKomunitas::STATUS_AKTIF) {
            return $this->dilarang('Hanya anggota komunitas yang dapat melaporkan konten.');
        }
        if ($keanggotaan->role_komunitas === AnggotaKomunitas::ROLE_ADMIN) {
            return $this->dilarang('Admin Komunitas tidak dapat melaporkan konten.');
        }
        if ((int) $konten->id_player === (int) $player->id_player) {
            return $this->gagal("Kamu tidak dapat melaporkan {$label} milikmu sendiri.");
        }

        // SD: validasiLaporan(kategori_laporan, keterangan) — R15.03, R15.04
        $kategori = $request->input('kategori_laporan');
        $lainnya = $kategori === LaporanKonten::KATEGORI_LAINNYA;
        $keterangan = trim((string) $request->input('keterangan', ''));
        $request->merge(['keterangan' => $keterangan]);

        $validator = Validator::make($request->all(), [
            'kategori_laporan' => ['required', 'string', Rule::in(LaporanKonten::KATEGORI_LAPORAN)],
            'keterangan' => $lainnya
                ? ['required', 'string', 'max:' . LaporanKonten::MAKS_KETERANGAN]
                : ['nullable'],
        ], [
            'kategori_laporan.required' => 'Kategori laporan wajib dipilih.',
            'kategori_laporan.in' => 'Kategori laporan tidak valid.',
            'keterangan.required' => 'Keterangan wajib diisi untuk kategori Lainnya.',
            'keterangan.max' => 'Keterangan maksimal 500 karakter.',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        // SD: sudahMelaporkan(id_player, jenis_konten, id_konten) — R15.05
        $pesanSudah = "Kamu sudah melaporkan {$label} ini.";
        if (LaporanKonten::sudahMelaporkan($player->id_player, $jenisKonten, $konten->getKey())) {
            return $this->gagal($pesanSudah);
        }

        try {
            // SD: create(id_komunitas, id_player, jenis_konten, id_konten, kategori_laporan, keterangan)
            $laporan = LaporanKonten::create([
                'id_komunitas' => $idKomunitas,
                'id_pelapor' => $player->id_player,
                'jenis_konten' => $jenisKonten,
                'id_konten' => $konten->getKey(),
                'kategori_laporan' => $kategori,
                // R15.04: keterangan hanya untuk kategori Lainnya
                'keterangan' => $lainnya ? $keterangan : null,
                'status_laporan' => LaporanKonten::STATUS_MENUNGGU,
            ]);
        } catch (UniqueConstraintViolationException) {
            return $this->gagal($pesanSudah);
        }

        return response()->json([
            'success' => true,
            'message' => 'Laporan berhasil dikirim dan akan ditinjau Admin Komunitas.',
            'data' => [
                'id_laporan_konten' => $laporan->id_laporan_konten,
                'jenis_konten' => $jenisKonten,
                'id_konten' => $konten->getKey(),
                'kategori_laporan' => $laporan->kategori_laporan,
                'keterangan' => $laporan->keterangan,
                'status_laporan' => $laporan->status_laporan,
                // SD: sembunyikanKontenDariPelapor (R15.06)
                'dilaporkan_saya' => true,
                'keterangan_laporan' => $jenisKonten === LaporanKonten::JENIS_POSTING
                    ? PostingController::KETERANGAN_POSTING_DILAPORKAN
                    : PostingController::KETERANGAN_KOMENTAR_DILAPORKAN,
            ],
        ], 201);
    }

    /** SD Tinjau Laporan: alt Hapus Konten / Hapus Konten dan Keluarkan Penulis. */
    private function tindaklanjutiLaporan(Request $request, $jenisKonten, $idKonten, bool $keluarkanPenulis)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $keterangan = trim((string) $request->input('keterangan', ''));

        $hasil = DB::transaction(function () use ($jenisKonten, $idKonten, $player, $keluarkanPenulis, $keterangan) {
            $konten = $this->temukanKonten($jenisKonten, $idKonten, true);
            if (!$konten) {
                return [404, 'Konten tidak ditemukan.'];
            }
            $idKomunitas = $this->idKomunitas($jenisKonten, $konten);
            if (!AnggotaKomunitas::isAdmin($idKomunitas, $player->id_player)) {
                return [403, 'Hanya Admin Komunitas yang dapat meninjau laporan.'];
            }

            // SD: validasiHakTindakan(kontenTerlapor, 'Hapus Konten' / 'Hapus Konten dan Keluarkan') — R15.09
            // Revisi Sprint 3: admin tunggal boleh Hapus Konten (bukan Hapus dan Keluarkan) atas kontennya sendiri
            $tindakan = $keluarkanPenulis ? self::TINDAKAN_HAPUS_KELUARKAN : self::TINDAKAN_HAPUS;
            if ($gagal = $this->validasiHakTindakan($konten, $player->id_player, $idKomunitas, $tindakan)) {
                return $gagal;
            }
            $kontenSendiri = (int) $konten->id_player === (int) $player->id_player;

            // SD: getKategoriTerbanyak(jenis_konten, id_konten) — R16.04
            $kategori = LaporanKonten::getKategoriTerbanyak($jenisKonten, $konten->getKey());
            if ($kategori === null) {
                return [422, 'Laporan untuk konten ini sudah ditinjau.'];
            }

            // Revisi R16.04: kategori Lainnya → keterangan pelanggaran diisi Admin Komunitas (wajib, maks 500)
            $keteranganPelanggaran = null;
            if ($kategori === LaporanKonten::KATEGORI_LAINNYA) {
                if ($keterangan === '') {
                    return [422, self::PESAN_KETERANGAN_WAJIB, 'keterangan'];
                }
                if (mb_strlen($keterangan) > LaporanKonten::MAKS_KETERANGAN) {
                    return [422, 'Keterangan maksimal 500 karakter.', 'keterangan'];
                }
                $keteranganPelanggaran = $keterangan;
            }

            // SD: cekKeanggotaan(id_komunitas, id_penulis) — dicek SEBELUM konten dihapus (R16.04)
            $anggotaPenulis = AnggotaKomunitas::where('id_komunitas', $idKomunitas)
                ->where('id_player', $konten->id_player)
                ->where('status_anggota', AnggotaKomunitas::STATUS_AKTIF)
                ->lockForUpdate()
                ->first();
            $penulisMasihAnggota = (bool) $anggotaPenulis;

            // SD: hapusOlehAdmin(kategori_pelanggaran, keterangan_pelanggaran)
            $konten->hapusOlehAdmin($kategori, $keteranganPelanggaran);

            // SD: opt [penulis masih anggota aktif] keluarkan()
            $dikeluarkan = false;
            if ($keluarkanPenulis && $penulisMasihAnggota) {
                $anggotaPenulis->keluarkan();
                $dikeluarkan = true;
            }
            $alasanTidakDikeluarkan = $keluarkanPenulis && !$dikeluarkan
                ? 'Penulis tidak dikeluarkan karena sudah tidak aktif di komunitas.'
                : null;

            // SD: tindakLanjuti(jenis_konten, id_konten) → daftarPelapor
            $daftarPelapor = LaporanKonten::tindakLanjuti($jenisKonten, $konten->getKey());

            // SD: opt [penulis masih menjadi anggota saat konten dihapus] buatNotifikasiKontenDihapus(konten, kategori, keterangan)
            // Revisi Sprint 3 (R15.09): tidak dikirim kepada admin tunggal yang menghapus kontennya sendiri
            if ($penulisMasihAnggota && !$kontenSendiri) {
                Notification::buatNotifikasiKontenDihapus($konten, $kategori, $keteranganPelanggaran);
            }
            // SD: opt [penulis berhasil dikeluarkan] buatNotifikasiDikeluarkan(anggota)
            if ($dikeluarkan) {
                Notification::buatNotifikasiDikeluarkan($anggotaPenulis);
            }
            // SD: buatNotifikasiLaporanDitindaklanjuti(daftarPelapor) — R15.07
            Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);

            return [
                'konten' => $konten,
                'kategori' => $kategori,
                'keterangan' => $keteranganPelanggaran,
                'jumlah' => $daftarPelapor->count(),
                'dikeluarkan' => $dikeluarkan,
                'alasan' => $alasanTidakDikeluarkan,
            ];
        });

        if (isset($hasil[0])) {
            return $this->gagalTindakan($hasil);
        }

        $label = $jenisKonten === LaporanKonten::JENIS_POSTING ? 'Posting' : 'Komentar';
        $pesan = "{$label} berhasil dihapus.";
        if ($keluarkanPenulis) {
            $pesan = $hasil['dikeluarkan']
                ? "{$label} berhasil dihapus dan penulis dikeluarkan dari komunitas."
                : "{$label} berhasil dihapus. " . $hasil['alasan'];
        }

        $data = [
            'jenis_konten' => $jenisKonten,
            'id_konten' => $hasil['konten']->getKey(),
            'kategori_pelanggaran' => $hasil['kategori'],
            'keterangan_pelanggaran' => $hasil['keterangan'],
            'jumlah_laporan_ditindaklanjuti' => $hasil['jumlah'],
        ];
        if ($keluarkanPenulis) {
            $data['penulis_dikeluarkan'] = $hasil['dikeluarkan'];
        }

        return response()->json(['success' => true, 'message' => $pesan, 'data' => $data]);
    }

    /**
     * Konten Aktif di komunitas Aktif. Komentar juga harus berasal dari posting Aktif (R14.07).
     * $kunci = true → baris konten dikunci selama transaksi tindakan.
     */
    private function temukanKonten(string $jenisKonten, $idKonten, bool $kunci = false): PostingKomunitas|KomentarPosting|null
    {
        $komunitasAktif = fn ($q) => $q->where('status_komunitas', Komunitas::STATUS_AKTIF);

        $query = $jenisKonten === LaporanKonten::JENIS_POSTING
            ? PostingKomunitas::whereKey($idKonten)
                ->where('status_posting', PostingKomunitas::STATUS_AKTIF)
                ->whereHas('komunitas', $komunitasAktif)
            : KomentarPosting::whereKey($idKonten)
                ->where('status_komentar', KomentarPosting::STATUS_AKTIF)
                ->whereHas('posting', fn ($q) => $q->where('status_posting', PostingKomunitas::STATUS_AKTIF)
                    ->whereHas('komunitas', $komunitasAktif))
                ->with('posting:id_posting,id_komunitas,id_player,status_posting');

        return ($kunci ? $query->lockForUpdate() : $query)->first();
    }

    /**
     * SD Tinjau Laporan Konten: validasiHakTindakan(kontenTerlapor, tindakan) — R15.09.
     * Laporan atas konten milik admin yang sedang login ditindaklanjuti oleh Admin Komunitas lain,
     * kecuali admin tunggal (jumlahAdmin == 1) yang hanya boleh memilih Hapus Konten (revisi Sprint 3, R13.01).
     * Hapus Konten dan Keluarkan Penulis serta Tolak Laporan tetap ditolak untuk konten sendiri.
     */
    private function validasiHakTindakan($konten, int $idPlayer, int $idKomunitas, string $tindakan): ?array
    {
        if ((int) $konten->id_player !== $idPlayer) {
            return null;
        }

        // SD: jumlahAdmin(id_komunitas)
        if (AnggotaKomunitas::jumlahAdmin($idKomunitas) === 1) {
            return $tindakan === self::TINDAKAN_HAPUS ? null : [403, self::PESAN_HANYA_HAPUS];
        }

        return [403, self::PESAN_KONTEN_SENDIRI];
    }

    /** Tombol tindakan yang boleh aktif bagi admin yang sedang login (R15.09). */
    private function tindakanTersedia(bool $milikSendiri, bool $satuSatunyaAdmin): array
    {
        if (!$milikSendiri) {
            return [self::TINDAKAN_HAPUS, self::TINDAKAN_HAPUS_KELUARKAN, self::TINDAKAN_TOLAK];
        }

        return $satuSatunyaAdmin ? [self::TINDAKAN_HAPUS] : [];
    }

    /** Kode tindakan → label tombol (catatan SA PB-08). */
    private function labelTindakan(array $daftarTindakan): array
    {
        return array_map(fn ($t) => self::LABEL_TINDAKAN[$t], $daftarTindakan);
    }

    private function idKomunitas(string $jenisKonten, $konten): int
    {
        return (int) ($jenisKonten === LaporanKonten::JENIS_POSTING
            ? $konten->id_komunitas
            : $konten->posting->id_komunitas);
    }

    private function jumlahLaporanMenunggu(string $jenisKonten, int $idKonten): int
    {
        return LaporanKonten::where('jenis_konten', $jenisKonten)
            ->where('id_konten', $idKonten)
            ->where('status_laporan', LaporanKonten::STATUS_MENUNGGU)
            ->count();
    }

    /** Kategori terbanyak (R16.04) untuk banyak konten sekaligus — 1 query. */
    private function kategoriTerbanyakPerKonten($item): array
    {
        if ($item->isEmpty()) {
            return [];
        }

        return LaporanKonten::where('status_laporan', LaporanKonten::STATUS_MENUNGGU)
            ->where(function ($q) use ($item) {
                foreach ($item->groupBy('jenis_konten') as $jenis => $baris) {
                    $q->orWhere(fn ($w) => $w->where('jenis_konten', $jenis)->whereIn('id_konten', $baris->pluck('id_konten')));
                }
            })
            ->groupBy('jenis_konten', 'id_konten', 'kategori_laporan')
            ->select('jenis_konten', 'id_konten', 'kategori_laporan',
                DB::raw('COUNT(*) as jumlah'), DB::raw('MIN(created_at) as pertama'), DB::raw('MIN(id_laporan_konten) as id_pertama'))
            ->get()
            ->sortBy([['jumlah', 'desc'], ['pertama', 'asc'], ['id_pertama', 'asc']])
            ->unique(fn ($k) => $k->jenis_konten . ':' . $k->id_konten)
            ->mapWithKeys(fn ($k) => [$k->jenis_konten . ':' . $k->id_konten => [
                'kategori' => $k->kategori_laporan,
                'jumlah' => (int) $k->jumlah,
            ]])
            ->all();
    }

    private function ringkasKonten(string $jenisKonten, $konten): array
    {
        $penulis = $konten->player ? [
            'id_player' => $konten->player->id_player,
            'username' => $konten->player->user?->username,
            'avatar_url' => $konten->player->avatar ? asset('storage/' . $konten->player->avatar) : null,
        ] : null;

        return $jenisKonten === LaporanKonten::JENIS_POSTING
            ? [
                'id_posting' => $konten->id_posting,
                'isi' => $konten->isi_posting,
                'foto_url' => $konten->foto_url,
                'penulis' => $penulis,
                'created_at' => $konten->created_at?->toDateTimeString(),
            ]
            : [
                'id_komentar' => $konten->id_komentar,
                'id_posting' => $konten->id_posting,
                'isi' => $konten->isi_komentar,
                'foto_url' => null,
                'penulis' => $penulis,
                // Untuk teks "pada posting @username"
                'penulis_posting' => $konten->posting?->player ? [
                    'id_player' => $konten->posting->player->id_player,
                    'username' => $konten->posting->player->user?->username,
                ] : null,
                'created_at' => $konten->created_at?->toDateTimeString(),
            ];
    }

    /** [status, pesan, field?] dari transaksi tindakan → respons gagal (errors untuk field yang salah). */
    private function gagalTindakan(array $hasil)
    {
        $respons = ['success' => false, 'message' => $hasil[1]];
        if (isset($hasil[2])) {
            $respons['errors'] = [$hasil[2] => [$hasil[1]]];
        }

        return response()->json($respons, $hasil[0]);
    }

    private function bukanPlayer()
    {
        return response()->json(['success' => false, 'message' => 'Profil player tidak ditemukan.'], 403);
    }

    private function dilarang(string $pesan)
    {
        return response()->json(['success' => false, 'message' => $pesan], 403);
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