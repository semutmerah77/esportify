<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\AnggotaKomunitas;
use App\Models\KomentarPosting;
use App\Models\Komunitas;
use App\Models\LaporanKonten;
use App\Models\Notification;
use App\Models\PostingKomunitas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Fase 3 PB-06 — Pengelolaan oleh Admin Komunitas (US11–US14, US57, R11.04, R13.01–R13.03, R13.06, R13.07, R14.07, R16.04).
 * Revisi: turunkanAdmin (R13.07), admin tidak dapat menghapus konten sendiri (R13.01),
 * notifikasi Konten dihapus hanya untuk penulis yang masih anggota (R16.04).
 * PB-08 — hapus langsung juga menyelesaikan laporan Menunggu & memberi notifikasi pelapor (R15.09).
 * SD Mengubah Informasi Komunitas, SD Jadikan Admin, SD Turunkan Admin, SD Mengeluarkan Anggota,
 * SD Hapus Postingan, SD Hapus Komentar (KelolaKomunitasController).
 * Semua aksi hanya untuk Admin Komunitas aktif di komunitas tersebut (isAdmin).
 */
class KelolaKomunitasController extends Controller
{
    private const KATEGORI_LAINNYA = 'Lainnya';

    /** R13.01 */
    public const PESAN_KONTEN_SENDIRI = 'Admin Komunitas tidak dapat menghapus konten miliknya sendiri.';

    /** R16.04: penulis masih anggota aktif saat konten dihapus (Keluar / Dikeluarkan = bukan anggota). */
    public static function penulisMasihAnggota(int $idKomunitas, int $idPenulis): bool
    {
        return AnggotaKomunitas::cekKeanggotaan($idKomunitas, $idPenulis)?->status_anggota
            === AnggotaKomunitas::STATUS_AKTIF;
    }

    /**
     * POST /komunitas/{id}/informasi   (multipart/form-data)
     * Class Player: ubahInformasiKomunitas(id_komunitas, deskripsi, logo_komunitas) — R11.04.
     * Deskripsi & logo boleh disimpan terpisah: field yang tidak dikirim tidak diubah.
     * Deskripsi yang dikirim kosong disimpan NULL. Nama & tujuan tidak bisa diubah.
     */
    public function ubahInformasiKomunitas(Request $request, $id)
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
            return $this->bukanAdmin('Hanya Admin Komunitas yang dapat mengubah informasi komunitas.');
        }

        // SD: validasiInformasi(deskripsi, logo_komunitas) — R11.04
        $validator = Validator::make($request->all(), [
            'deskripsi' => ['nullable', 'string', 'max:500'],
            'logo_komunitas' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:2048'],
        ], [
            'deskripsi.max' => 'Deskripsi komunitas maksimal 500 karakter.',
            'logo_komunitas.file' => 'Logo komunitas harus berupa file gambar.',
            'logo_komunitas.mimes' => 'Logo komunitas harus berformat JPG atau PNG.',
            'logo_komunitas.max' => 'Ukuran logo komunitas maksimal 2 MB.',
        ]);
        if ($validator->fails()) {
            return $this->gagalValidasi($validator);
        }

        $pathLogo = $request->hasFile('logo_komunitas')
            ? $request->file('logo_komunitas')->store('logo-komunitas', 'public')
            : null;

        try {
            // SD: ubahInformasi(deskripsi, logo_komunitas)
            $komunitas->ubahInformasi(
                $request->has('deskripsi') ? (string) $request->input('deskripsi') : $komunitas->deskripsi,
                $pathLogo
            );
        } catch (\Throwable $e) {
            if ($pathLogo) {
                Storage::disk('public')->delete($pathLogo);
            }
            throw $e;
        }

        $profil = Komunitas::aktif()->denganRingkasan()->where('komunitas.id_komunitas', $komunitas->id_komunitas)->first();

        return response()->json([
            'success' => true,
            'message' => 'Informasi komunitas berhasil diubah.',
            'data' => [
                'id_komunitas' => $profil->id_komunitas,
                'nama_komunitas' => $profil->nama_komunitas,
                'tujuan_komunitas' => $profil->tujuan_komunitas,
                'deskripsi' => $profil->deskripsi,
                'logo_url' => $profil->logo_url,
                'jumlah_anggota' => (int) $profil->jumlah_anggota,
            ],
        ]);
    }

    /**
     * POST /komunitas/{id}/anggota/{id_anggota}/jadikan-admin
     * Class Player: jadikanAdmin(id_komunitas, id_anggota_komunitas) — R13.02 (maks 5 Admin Komunitas).
     */
    public function jadikanAdmin(Request $request, $id, $idAnggota)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $hasil = DB::transaction(function () use ($id, $idAnggota, $player) {
            // Kunci baris komunitas agar dua admin tidak melampaui batas 5 bersamaan
            $komunitas = Komunitas::aktif()->lockForUpdate()->find($id);
            if (!$komunitas) {
                return [404, 'Komunitas tidak ditemukan.'];
            }

            // SD: isAdmin(id_komunitas, id_player)
            if (!AnggotaKomunitas::isAdmin($komunitas->id_komunitas, $player->id_player)) {
                return [403, 'Hanya Admin Komunitas yang dapat menjadikan anggota sebagai admin.'];
            }

            $anggota = $this->temukanAnggotaAktif($komunitas->id_komunitas, $idAnggota);
            if (!$anggota) {
                return [404, 'Anggota tidak ditemukan.'];
            }
            if ($anggota->role_komunitas === AnggotaKomunitas::ROLE_ADMIN) {
                return [422, 'Anggota ini sudah menjadi Admin Komunitas.'];
            }

            // SD: jumlahAdmin(id_komunitas) — R13.02
            if (AnggotaKomunitas::jumlahAdmin($komunitas->id_komunitas) >= AnggotaKomunitas::MAKS_ADMIN) {
                return [422, 'Jumlah Admin Komunitas sudah mencapai batas.'];
            }

            // SD: jadikanAdmin()
            $anggota->jadikanAdmin();

            return $anggota;
        });

        if (is_array($hasil)) {
            return response()->json(['success' => false, 'message' => $hasil[1]], $hasil[0]);
        }

        return response()->json([
            'success' => true,
            'message' => ($hasil->player?->user?->username ?? 'Anggota') . ' berhasil dijadikan Admin Komunitas.',
            'data' => [
                'id_anggota_komunitas' => $hasil->id_anggota_komunitas,
                'id_player' => $hasil->id_player,
                'role_komunitas' => $hasil->role_komunitas,
                'jumlah_admin' => AnggotaKomunitas::jumlahAdmin($hasil->id_komunitas),
                'maks_admin' => AnggotaKomunitas::MAKS_ADMIN,
            ],
        ]);
    }

    /**
     * POST /komunitas/{id}/anggota/{id_anggota}/turunkan-admin
     * Class Player: turunkanAdmin(id_komunitas, id_anggota_komunitas) — F3-US57, R13.01, R13.07.
     * Admin Komunitas lain (termasuk pembuat) menjadi Anggota; tidak bisa diri sendiri; tanpa notifikasi.
     */
    public function turunkanAdmin(Request $request, $id, $idAnggota)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $hasil = DB::transaction(function () use ($id, $idAnggota, $player) {
            $komunitas = Komunitas::aktif()->lockForUpdate()->find($id);
            if (!$komunitas) {
                return [404, 'Komunitas tidak ditemukan.'];
            }

            // SD: isAdmin(id_komunitas, id_player)
            if (!AnggotaKomunitas::isAdmin($komunitas->id_komunitas, $player->id_player)) {
                return [403, 'Hanya Admin Komunitas yang dapat menurunkan Admin Komunitas.'];
            }

            // SD: find(id_anggota_komunitas)
            $anggota = $this->temukanAnggotaAktif($komunitas->id_komunitas, $idAnggota);
            if (!$anggota) {
                return [404, 'Anggota tidak ditemukan.'];
            }

            // SD: alt [Target adalah dirinya sendiri atau bukan Admin Komunitas aktif]
            if ((int) $anggota->id_player === (int) $player->id_player) {
                return [422, 'Kamu tidak dapat menurunkan dirimu sendiri.'];
            }
            if ($anggota->role_komunitas !== AnggotaKomunitas::ROLE_ADMIN) {
                return [422, 'Anggota ini bukan Admin Komunitas.'];
            }

            // SD: turunkanAdmin() — tanpa notifikasi (R13.07)
            $anggota->turunkanAdmin();

            return $anggota;
        });

        if (is_array($hasil)) {
            return response()->json(['success' => false, 'message' => $hasil[1]], $hasil[0]);
        }

        return response()->json([
            'success' => true,
            'message' => ($hasil->player?->user?->username ?? 'Anggota') . ' berhasil diturunkan menjadi Anggota.',
            'data' => [
                'id_anggota_komunitas' => $hasil->id_anggota_komunitas,
                'id_player' => $hasil->id_player,
                'role_komunitas' => $hasil->role_komunitas,
                'jumlah_admin' => AnggotaKomunitas::jumlahAdmin($hasil->id_komunitas),
                'maks_admin' => AnggotaKomunitas::MAKS_ADMIN,
            ],
        ]);
    }

    /**
     * POST /komunitas/{id}/anggota/{id_anggota}/keluarkan
     * Class Player: keluarkanAnggotaKomunitas(id_komunitas, id_anggota_komunitas) — R13.01, R13.03, R13.06, R16.04.
     * Boleh mengeluarkan admin lain & pembuat komunitas (R13.01), tetapi tidak diri sendiri (pakai Keluar Komunitas).
     */
    public function keluarkanAnggotaKomunitas(Request $request, $id, $idAnggota)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $hasil = DB::transaction(function () use ($id, $idAnggota, $player) {
            $komunitas = Komunitas::aktif()->lockForUpdate()->find($id);
            if (!$komunitas) {
                return [404, 'Komunitas tidak ditemukan.'];
            }

            // SD: isAdmin(id_komunitas, id_player)
            if (!AnggotaKomunitas::isAdmin($komunitas->id_komunitas, $player->id_player)) {
                return [403, 'Hanya Admin Komunitas yang dapat mengeluarkan anggota.'];
            }

            $anggota = $this->temukanAnggotaAktif($komunitas->id_komunitas, $idAnggota);
            if (!$anggota) {
                return [404, 'Anggota tidak ditemukan.'];
            }
            if ($anggota->id_player === $player->id_player) {
                return [422, 'Kamu tidak dapat mengeluarkan dirimu sendiri. Gunakan fitur Keluar Komunitas.'];
            }

            // SD: keluarkan()
            $anggota->keluarkan();

            // SD: buatNotifikasiDikeluarkan(anggota) — R16.04
            Notification::buatNotifikasiDikeluarkan($anggota);

            return $anggota;
        });

        if (is_array($hasil)) {
            return response()->json(['success' => false, 'message' => $hasil[1]], $hasil[0]);
        }

        return response()->json([
            'success' => true,
            'message' => ($hasil->player?->user?->username ?? 'Anggota') . ' telah dikeluarkan dari komunitas.',
            'data' => [
                'id_anggota_komunitas' => $hasil->id_anggota_komunitas,
                'id_player' => $hasil->id_player,
                'status_anggota' => $hasil->status_anggota,
                'jumlah_anggota' => AnggotaKomunitas::where('id_komunitas', $hasil->id_komunitas)
                    ->where('status_anggota', AnggotaKomunitas::STATUS_AKTIF)->count(),
                'jumlah_admin' => AnggotaKomunitas::jumlahAdmin($hasil->id_komunitas),
            ],
        ]);
    }

    /**
     * DELETE /posting/{id}     body: { "kategori_pelanggaran": "Lainnya", "keterangan": "..." }
     * Class Player: hapusPosting(id_posting, kategori_pelanggaran, keterangan_pelanggaran) — R13.01, R14.07, R16.04.
     * Wajib memilih alasan. Data tetap tersimpan (status Dihapus) dan posting beserta komentarnya tidak ditampilkan lagi.
     */
    public function hapusPosting(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $posting = PostingKomunitas::whereKey($id)
            ->whereHas('komunitas', fn ($q) => $q->where('status_komunitas', Komunitas::STATUS_AKTIF))
            ->first();
        if (!$posting) {
            return $this->tidakDitemukan('Posting tidak ditemukan.');
        }

        // SD: isAdmin(id_komunitas, id_player)
        if (!AnggotaKomunitas::isAdmin($posting->id_komunitas, $player->id_player)) {
            return $this->bukanAdmin('Hanya Admin Komunitas yang dapat menghapus konten.');
        }
        // SD: alt [Posting milik Admin Komunitas sendiri] — R13.01
        if ((int) $posting->id_player === (int) $player->id_player) {
            return $this->bukanAdmin(self::PESAN_KONTEN_SENDIRI);
        }
        if ($posting->status_posting === PostingKomunitas::STATUS_DIHAPUS) {
            return response()->json(['success' => false, 'message' => 'Konten ini sudah dihapus.'], 422);
        }

        $validator = $this->validasiKategori($request);
        if ($validator->fails()) {
            return $this->gagalValidasi($validator);
        }
        $kategori = $request->input('kategori_pelanggaran');
        $keterangan = $this->keteranganPelanggaran($request);

        DB::transaction(function () use ($posting, $kategori, $keterangan) {
            // SD: hapusOlehAdmin(kategori_pelanggaran, keterangan_pelanggaran)
            $posting->hapusOlehAdmin($kategori, $keterangan);

            // SD: cekKeanggotaan(id_komunitas, id_penulis) → opt [penulis masih anggota] buatNotifikasiKontenDihapus — R16.04
            if (self::penulisMasihAnggota($posting->id_komunitas, $posting->id_player)) {
                Notification::buatNotifikasiKontenDihapus($posting, $kategori, $keterangan);
            }

            // R15.09: laporan Menunggu untuk posting ini ikut selesai & pelapor diberi notifikasi (R15.07)
            $daftarPelapor = LaporanKonten::tindakLanjuti(LaporanKonten::JENIS_POSTING, $posting->id_posting);
            if ($daftarPelapor->isNotEmpty()) {
                Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Posting berhasil dihapus.',
            'data' => [
                'id_posting' => $posting->id_posting,
                'id_komunitas' => $posting->id_komunitas,
                'kategori_pelanggaran' => $kategori,
                'keterangan_pelanggaran' => $keterangan,
            ],
        ]);
    }

    /**
     * DELETE /komentar/{id}     body: { "kategori_pelanggaran": "Lainnya", "keterangan": "..." }
     * Class Player: hapusKomentar(id_komentar, kategori_pelanggaran, keterangan_pelanggaran) — R13.01, R14.07, R16.04.
     */
    public function hapusKomentar(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        // Komentar dari posting yang sudah dihapus ikut tidak ditampilkan (R14.07) → dianggap tidak ada
        $komentar = KomentarPosting::whereKey($id)
            ->whereHas('posting', fn ($q) => $q->where('status_posting', PostingKomunitas::STATUS_AKTIF)
                ->whereHas('komunitas', fn ($k) => $k->where('status_komunitas', Komunitas::STATUS_AKTIF)))
            ->with('posting:id_posting,id_komunitas,id_player,status_posting')
            ->first();
        if (!$komentar) {
            return $this->tidakDitemukan('Komentar tidak ditemukan.');
        }

        // SD: isAdmin(id_komunitas, id_player)
        if (!AnggotaKomunitas::isAdmin($komentar->posting->id_komunitas, $player->id_player)) {
            return $this->bukanAdmin('Hanya Admin Komunitas yang dapat menghapus konten.');
        }
        // SD: alt [Komentar milik Admin Komunitas sendiri] — R13.01
        if ((int) $komentar->id_player === (int) $player->id_player) {
            return $this->bukanAdmin(self::PESAN_KONTEN_SENDIRI);
        }
        if ($komentar->status_komentar === KomentarPosting::STATUS_DIHAPUS) {
            return response()->json(['success' => false, 'message' => 'Konten ini sudah dihapus.'], 422);
        }

        $validator = $this->validasiKategori($request);
        if ($validator->fails()) {
            return $this->gagalValidasi($validator);
        }
        $kategori = $request->input('kategori_pelanggaran');
        $keterangan = $this->keteranganPelanggaran($request);

        DB::transaction(function () use ($komentar, $kategori, $keterangan) {
            // SD: hapusOlehAdmin(kategori_pelanggaran, keterangan_pelanggaran)
            $komentar->hapusOlehAdmin($kategori, $keterangan);

            // SD: cekKeanggotaan(id_komunitas, id_penulis) → opt [penulis masih anggota] buatNotifikasiKontenDihapus — R16.04
            if (self::penulisMasihAnggota($komentar->posting->id_komunitas, $komentar->id_player)) {
                Notification::buatNotifikasiKontenDihapus($komentar, $kategori, $keterangan);
            }

            // R15.09: laporan Menunggu untuk komentar ini ikut selesai & pelapor diberi notifikasi (R15.07)
            $daftarPelapor = LaporanKonten::tindakLanjuti(LaporanKonten::JENIS_KOMENTAR, $komentar->id_komentar);
            if ($daftarPelapor->isNotEmpty()) {
                Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);
            }
        });

        return response()->json([
            'success' => true,
            'message' => 'Komentar berhasil dihapus.',
            'data' => [
                'id_komentar' => $komentar->id_komentar,
                'id_posting' => $komentar->id_posting,
                'kategori_pelanggaran' => $kategori,
                'keterangan_pelanggaran' => $keterangan,
                'jumlah_komentar' => $komentar->posting->komentarAktif()->count(),
            ],
        ]);
    }

    /**
     * Alasan penghapusan wajib dipilih dari daftar kategori (R16.04).
     * Kategori Lainnya: keterangan wajib diisi, maks 500 karakter. Kategori lain: keterangan diabaikan.
     */
    private function validasiKategori(Request $request)
    {
        $lainnya = $request->input('kategori_pelanggaran') === self::KATEGORI_LAINNYA;
        $request->merge(['keterangan' => trim((string) $request->input('keterangan', ''))]);

        return Validator::make($request->all(), [
            'kategori_pelanggaran' => ['required', 'string', Rule::in(PostingKomunitas::KATEGORI_PELANGGARAN)],
            'keterangan' => $lainnya ? ['required', 'string', 'max:500'] : ['nullable'],
        ], [
            'kategori_pelanggaran.required' => 'Alasan penghapusan wajib dipilih.',
            'kategori_pelanggaran.in' => 'Alasan penghapusan tidak valid.',
            'keterangan.required' => 'Keterangan wajib diisi untuk kategori Lainnya.',
            'keterangan.max' => 'Keterangan maksimal 500 karakter.',
        ]);
    }

    /** keterangan_pelanggaran: hanya untuk kategori Lainnya; selain itu NULL. */
    private function keteranganPelanggaran(Request $request): ?string
    {
        return $request->input('kategori_pelanggaran') === self::KATEGORI_LAINNYA
            ? $request->input('keterangan')
            : null;
    }

    /** Anggota aktif di komunitas ini berdasarkan id_anggota_komunitas (dikunci selama transaksi). */
    private function temukanAnggotaAktif(int $idKomunitas, $idAnggota): ?AnggotaKomunitas
    {
        return AnggotaKomunitas::whereKey($idAnggota)
            ->where('id_komunitas', $idKomunitas)
            ->where('status_anggota', AnggotaKomunitas::STATUS_AKTIF)
            ->lockForUpdate()
            ->first();
    }

    private function gagalValidasi($validator)
    {
        return response()->json([
            'success' => false,
            'message' => $validator->errors()->first(),
            'errors' => $validator->errors(),
        ], 422);
    }

    private function bukanPlayer()
    {
        return response()->json(['success' => false, 'message' => 'Profil player tidak ditemukan.'], 403);
    }

    private function bukanAdmin(string $pesan)
    {
        return response()->json(['success' => false, 'message' => $pesan], 403);
    }

    private function tidakDitemukan(string $pesan)
    {
        return response()->json(['success' => false, 'message' => $pesan], 404);
    }
}