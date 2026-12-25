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
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Fase 3 PB-05 — Posting & Komentar (R14.01–R14.07). Posting/komentar yang dihapus tidak ditampilkan (R14.07).
 * Fase 3 PB-07 — Tag & Notifikasi (R14.08, R16.01, R16.02).
 * SD Posting Komunitas, SD Komentar Postingan, SD Balas Komentar Postingan, SD Mention di Postingan/Komentar.
 * Balas komentar = komentar biasa yang diawali @username (diisi FE), tanpa kolom induk (R14.05, R14.06).
 * Setiap posting/komentar dikirim dengan tag_anggota: @username yang benar-benar anggota aktif (R14.08).
 * Fase 3 PB-08 — posting/komentar yang pernah dilaporkan Player disembunyikan darinya (R15.06),
 * dan bisa_dilaporkan menandai tombol Laporkan (R15.01, R15.05).
 */
class PostingController extends Controller
{
    /** R15.06 */
    public const KETERANGAN_POSTING_DILAPORKAN = 'Kamu telah melaporkan posting ini';
    public const KETERANGAN_KOMENTAR_DILAPORKAN = 'Kamu telah melaporkan komentar ini';

    /**
     * POST /komunitas/{id}/posting   (multipart/form-data)
     * Class Player: buatPosting(id_komunitas, isi_posting, foto_posting) — R14.02, R14.03.
     */
    public function buatPosting(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $komunitas = Komunitas::aktif()->find($id);
        if (!$komunitas) {
            return $this->komunitasTidakDitemukan();
        }

        // SD: cekKeanggotaan(id_komunitas, id_player) — R14.02
        if (!$this->anggotaAktif($komunitas->id_komunitas, $player->id_player)) {
            return $this->bukanAnggota('Hanya anggota komunitas yang dapat membuat posting.');
        }

        // SD: validasiPosting(isi_posting, foto_posting) — R14.03
        $validator = Validator::make($request->all(), [
            'isi_posting' => ['nullable', 'string', 'max:' . PostingKomunitas::MAKS_KARAKTER],
            'foto_posting' => ['nullable', 'file', 'mimes:jpg,jpeg,png', 'max:' . PostingKomunitas::MAKS_FOTO_KB],
        ], [
            'isi_posting.max' => 'Isi posting maksimal 2.000 karakter.',
            'foto_posting.file' => 'Foto posting harus berupa file gambar.',
            'foto_posting.mimes' => 'Foto posting harus berformat JPG atau PNG.',
            'foto_posting.max' => 'Ukuran foto posting maksimal 2 MB.',
        ]);

        $isi = trim((string) $request->input('isi_posting', ''));
        $validator->after(function ($v) use ($isi, $request) {
            if ($isi === '' && !$request->hasFile('foto_posting')) {
                $v->errors()->add('isi_posting', 'Posting wajib berisi teks atau foto.');
            }
        });

        if ($validator->fails()) {
            return $this->gagalValidasi($validator);
        }

        $pathFoto = $request->hasFile('foto_posting')
            ? $request->file('foto_posting')->store('posting-komunitas', 'public')
            : null;

        try {
            // SD: create(id_komunitas, id_player, isi_posting, foto_posting)
            $posting = PostingKomunitas::create([
                'id_komunitas' => $komunitas->id_komunitas,
                'id_player' => $player->id_player,
                'isi_posting' => $isi !== '' ? $isi : null,
                'foto_posting' => $pathFoto,
                'status_posting' => PostingKomunitas::STATUS_AKTIF,
            ]);
        } catch (\Throwable $e) {
            if ($pathFoto) {
                Storage::disk('public')->delete($pathFoto);
            }
            throw $e;
        }

        // SD Mention di Postingan: ambilUsernameTag → filterAnggotaTag → buatNotifikasiDitandai (R16.02)
        $daftarAnggotaDitandai = AnggotaKomunitas::filterAnggotaTag(
            $komunitas->id_komunitas,
            self::ambilUsernameTag($posting->isi_posting)
        );
        if ($daftarAnggotaDitandai->isNotEmpty()) {
            Notification::buatNotifikasiDitandai($posting, $daftarAnggotaDitandai);
        }

        $posting->load('player.user:id_user,username');
        $posting->jumlah_komentar = 0;

        return response()->json([
            'success' => true,
            'message' => 'Posting berhasil dibuat.',
            'data' => self::formatPosting(
                $posting,
                self::petaTag($daftarAnggotaDitandai),
                self::penampil($player->id_player, null)
            ),
        ], 201);
    }

    /**
     * GET /posting/{id}?page=
     * Class Player: lihatDetailPosting(id_posting) — SD Komentar Postingan (R12.02, R14.05, R14.07).
     * Komentar Aktif urut paling lama, 20 per halaman. Posting yang dihapus → 404 (R14.07).
     */
    public function lihatDetailPosting(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        // SD: find(id_posting)
        $posting = $this->temukanPosting($id);
        if (!$posting) {
            return $this->postingTidakDitemukan();
        }

        // SD: cekKeanggotaan(id_komunitas, id_player) — R12.02
        $dataKeanggotaan = AnggotaKomunitas::cekKeanggotaan($posting->id_komunitas, $player->id_player);
        if ($dataKeanggotaan?->status_anggota !== AnggotaKomunitas::STATUS_AKTIF) {
            return $this->bukanAnggota('Hanya anggota komunitas yang dapat melihat posting ini.');
        }

        $penampil = self::penampil($player->id_player, $dataKeanggotaan->role_komunitas);

        // R15.06: posting yang sudah dilaporkan Player ini diganti keterangan & komentarnya tidak ditampilkan
        if (LaporanKonten::sudahMelaporkan($player->id_player, LaporanKonten::JENIS_POSTING, $posting->id_posting)) {
            $posting->dilaporkan_saya = true;

            return response()->json([
                'success' => true,
                'message' => self::KETERANGAN_POSTING_DILAPORKAN,
                'data' => [
                    'posting' => self::formatPosting($posting, [], $penampil),
                    'keanggotaan' => ['role_komunitas' => $dataKeanggotaan->role_komunitas],
                    'komentar' => [],
                ],
                'meta' => [
                    'halaman' => 1,
                    'per_halaman' => KomentarPosting::PER_HALAMAN,
                    'total' => 0,
                    'halaman_terakhir' => 1,
                ],
            ]);
        }

        // SD: where(id_posting) — komentar Aktif urut paling lama (R14.05, R14.07)
        $daftarKomentar = KomentarPosting::with('player.user:id_user,username')
            ->withExists(['laporan as dilaporkan_saya' => fn ($q) => $q->where('id_pelapor', $player->id_player)])
            ->where('id_posting', $posting->id_posting)
            ->where('status_komentar', KomentarPosting::STATUS_AKTIF)
            ->orderBy('created_at')
            ->orderBy('id_komentar')
            ->paginate(KomentarPosting::PER_HALAMAN);

        $posting->load('player.user:id_user,username');
        $posting->jumlah_komentar = $daftarKomentar->total();

        // Khusus Admin Komunitas: jumlah laporan Menunggu untuk posting & komentar di halaman ini (1 query)
        if ($penampil['admin']) {
            $penampil = self::penampil($player->id_player, $dataKeanggotaan->role_komunitas, self::petaLaporanMenunggu(
                [$posting->id_posting],
                collect($daftarKomentar->items())->pluck('id_komentar')->all()
            ));
        }

        // R14.08: tag anggota untuk posting + komentar di halaman ini (1 query)
        $petaTag = self::petaTagAnggota(
            $posting->id_komunitas,
            collect($daftarKomentar->items())->pluck('isi_komentar')->push($posting->isi_posting)
        );

        return response()->json([
            'success' => true,
            'message' => 'Detail posting berhasil diambil.',
            'data' => [
                'posting' => self::formatPosting($posting, $petaTag, $penampil),
                // Untuk menampilkan menu Admin (hapus posting/komentar) tanpa memanggil GET /komunitas/{id}
                'keanggotaan' => [
                    'role_komunitas' => $dataKeanggotaan->role_komunitas,
                ],
                'komentar' => collect($daftarKomentar->items())
                    ->map(fn ($k) => self::formatKomentar($k, $petaTag, $penampil))
                    ->values(),
            ],
            'meta' => [
                'halaman' => $daftarKomentar->currentPage(),
                'per_halaman' => $daftarKomentar->perPage(),
                'total' => $daftarKomentar->total(),
                'halaman_terakhir' => $daftarKomentar->lastPage(),
            ],
        ]);
    }

    /**
     * POST /posting/{id}/komentar
     * Class Player: tulisKomentar(id_posting, isi_komentar) — SD Komentar & SD Balas Komentar (R14.02, R14.05).
     */
    public function tulisKomentar(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $posting = $this->temukanPosting($id);
        if (!$posting) {
            return $this->postingTidakDitemukan();
        }

        // SD: cekKeanggotaan(id_komunitas, id_player) — R14.02
        if (!$this->anggotaAktif($posting->id_komunitas, $player->id_player)) {
            return $this->bukanAnggota('Hanya anggota komunitas yang dapat menulis komentar.');
        }

        // SD: validasiKomentar(isi_komentar) — R14.05
        $request->merge(['isi_komentar' => trim((string) $request->input('isi_komentar', ''))]);
        $validator = Validator::make($request->all(), [
            'isi_komentar' => ['required', 'string', 'max:' . KomentarPosting::MAKS_KARAKTER],
        ], [
            'isi_komentar.required' => 'Komentar wajib diisi.',
            'isi_komentar.max' => 'Komentar maksimal 500 karakter.',
        ]);

        if ($validator->fails()) {
            return $this->gagalValidasi($validator);
        }

        // SD: create(id_posting, id_player, isi_komentar)
        $komentar = KomentarPosting::create([
            'id_posting' => $posting->id_posting,
            'id_player' => $player->id_player,
            'isi_komentar' => $request->input('isi_komentar'),
            'status_komentar' => KomentarPosting::STATUS_AKTIF,
        ]);

        $posting->loadMissing('komunitas.pengajuan:id_pengajuan_komunitas,nama_komunitas');
        $komentar->setRelation('posting', $posting);

        // SD Komentar: opt [penulis komentar bukan pemilik posting] buatNotifikasiKomentarBaru (R16.01)
        if ($posting->id_player !== $player->id_player) {
            Notification::buatNotifikasiKomentarBaru($komentar);
        }

        // SD Mention di Komentar: ambilUsernameTag → filterAnggotaTag → buatNotifikasiDitandai (R16.02)
        // Pemilik posting yang sudah menerima notifikasi komentar baru tidak dikirimi notifikasi ditandai lagi.
        $daftarAnggotaDitandai = AnggotaKomunitas::filterAnggotaTag(
            $posting->id_komunitas,
            self::ambilUsernameTag($komentar->isi_komentar)
        );
        $penerimaDitandai = $daftarAnggotaDitandai->reject(
            fn ($a) => $posting->id_player !== $player->id_player && $a->id_player === $posting->id_player
        );
        if ($penerimaDitandai->isNotEmpty()) {
            Notification::buatNotifikasiDitandai($komentar, $penerimaDitandai);
        }

        $komentar->load('player.user:id_user,username');

        return response()->json([
            'success' => true,
            'message' => 'Komentar berhasil dikirim.',
            'data' => [
                'komentar' => self::formatKomentar(
                    $komentar,
                    self::petaTag($daftarAnggotaDitandai),
                    self::penampil($player->id_player, null)
                ),
                'jumlah_komentar' => $posting->komentarAktif()->count(),
            ],
        ], 201);
    }

    /**
     * GET /komunitas/{id}/cek-tag?username=
     * Class Player: cekAnggotaTag(id_komunitas, username) — SD Mention (R14.08).
     * Dipanggil FE saat Player mengetik @username: valid = anggota aktif komunitas (label berwarna),
     * tidak valid = tampil sebagai teks biasa.
     */
    public function cekAnggotaTag(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $request->merge(['username' => ltrim(trim((string) $request->query('username', '')), '@')]);
        $validator = Validator::make($request->all(), [
            'username' => ['required', 'string', 'max:50'],
        ], [
            'username.required' => 'Username wajib diisi.',
            'username.max' => 'Username maksimal 50 karakter.',
        ]);
        if ($validator->fails()) {
            return $this->gagalValidasi($validator);
        }

        $komunitas = Komunitas::aktif()->find($id);
        if (!$komunitas) {
            return $this->komunitasTidakDitemukan();
        }

        if (!$this->anggotaAktif($komunitas->id_komunitas, $player->id_player)) {
            return $this->bukanAnggota('Hanya anggota komunitas yang dapat menandai anggota.');
        }

        // SD: cariAnggotaByUsername(id_komunitas, username)
        $anggota = AnggotaKomunitas::cariAnggotaByUsername($komunitas->id_komunitas, $request->input('username'));

        return response()->json([
            'success' => true,
            'message' => $anggota ? 'Username adalah anggota komunitas.' : 'Username bukan anggota komunitas.',
            'data' => [
                'valid' => (bool) $anggota,
                'anggota' => $anggota ? [
                    'id_player' => $anggota->id_player,
                    'username' => $anggota->username,
                    'avatar_url' => $anggota->avatar ? asset('storage/' . $anggota->avatar) : null,
                ] : null,
            ],
        ]);
    }

    /**
     * SD Mention: ambilUsernameTag(isi) — semua @username di teks (tanpa duplikat, huruf kecil).
     * Username diambil sampai spasi; tanda baca di akhir (.,!?:;) diabaikan.
     */
    public static function ambilUsernameTag(?string $isi): array
    {
        if ($isi === null || $isi === '') {
            return [];
        }

        preg_match_all('/(?<![^\s(])@([^\s@]{1,50})/u', $isi, $hasil);

        return collect($hasil[1])
            ->map(fn ($u) => mb_strtolower(rtrim($u, '.,!?:;)')))
            ->filter()
            ->unique()
            ->values()
            ->all();
    }

    /**
     * Peta tag anggota untuk banyak teks sekaligus (1 query): username huruf kecil → data anggota.
     * Dipakai beranda & detail posting supaya @username anggota bisa ditampilkan sebagai tautan (R14.08).
     */
    public static function petaTagAnggota(int $idKomunitas, iterable $daftarTeks): array
    {
        $username = collect($daftarTeks)->flatMap(fn ($t) => self::ambilUsernameTag($t))->unique()->values()->all();

        return self::petaTag(AnggotaKomunitas::filterAnggotaTag($idKomunitas, $username));
    }

    private static function petaTag($daftarAnggota): array
    {
        return collect($daftarAnggota)->mapWithKeys(fn ($a) => [
            mb_strtolower($a->username) => ['id_player' => $a->id_player, 'username' => $a->username],
        ])->all();
    }

    /** tag_anggota untuk satu teks berdasarkan peta (hanya @username yang muncul di teks ini). */
    private static function tagDiTeks(?string $isi, array $petaTag): array
    {
        return collect(self::ambilUsernameTag($isi))
            ->filter(fn ($u) => isset($petaTag[$u]))
            ->map(fn ($u) => $petaTag[$u])
            ->values()
            ->all();
    }

    /**
     * Data Player yang sedang melihat konten, untuk menentukan bisa_dilaporkan (R15.01, R15.05).
     * role_komunitas null = bukan Admin Komunitas.
     */
    public static function penampil(int $idPlayer, ?string $roleKomunitas, array $laporanMenunggu = []): array
    {
        return [
            'id_player' => $idPlayer,
            'admin' => $roleKomunitas === AnggotaKomunitas::ROLE_ADMIN,
            // 'posting:15' => 2, 'komentar:40' => 1 — hanya diisi untuk Admin Komunitas
            'laporan_menunggu' => $laporanMenunggu,
        ];
    }

    /**
     * Jumlah laporan Menunggu per konten (1 query), untuk catatan di dialog hapus Admin Komunitas.
     * Kunci: "posting:{id}" / "komentar:{id}".
     */
    public static function petaLaporanMenunggu(array $idPosting, array $idKomentar = []): array
    {
        if (!$idPosting && !$idKomentar) {
            return [];
        }

        return LaporanKonten::where('status_laporan', LaporanKonten::STATUS_MENUNGGU)
            ->where(function ($q) use ($idPosting, $idKomentar) {
                if ($idPosting) {
                    $q->orWhere(fn ($w) => $w->where('jenis_konten', LaporanKonten::JENIS_POSTING)->whereIn('id_konten', $idPosting));
                }
                if ($idKomentar) {
                    $q->orWhere(fn ($w) => $w->where('jenis_konten', LaporanKonten::JENIS_KOMENTAR)->whereIn('id_konten', $idKomentar));
                }
            })
            ->groupBy('jenis_konten', 'id_konten')
            ->selectRaw('jenis_konten, id_konten, COUNT(*) as jumlah')
            ->get()
            ->mapWithKeys(fn ($l) => [$l->jenis_konten . ':' . $l->id_konten => (int) $l->jumlah])
            ->all();
    }

    /** Khusus Admin Komunitas: jumlah laporan Menunggu (0 bila tidak ada); selain admin null. */
    private static function jumlahLaporanMenunggu(string $jenis, int $id, ?array $penampil): ?int
    {
        if (!$penampil || !$penampil['admin']) {
            return null;
        }

        return $penampil['laporan_menunggu'][$jenis . ':' . $id] ?? 0;
    }

    /** R15.01 & R15.05: bukan milik sendiri, bukan Admin Komunitas, dan belum pernah melaporkan. */
    private static function bisaDilaporkan($konten, ?array $penampil): bool
    {
        return $penampil !== null
            && !$penampil['admin']
            && (int) $konten->id_player !== (int) $penampil['id_player']
            && !$konten->dilaporkan_saya;
    }

    /**
     * Format posting untuk beranda & detail (hanya posting Aktif yang dikirim, R14.07).
     * Posting yang sudah dilaporkan penampil: isinya disembunyikan & diganti keterangan (R15.06).
     */
    public static function formatPosting(PostingKomunitas $p, array $petaTag = [], ?array $penampil = null): array
    {
        if ($p->dilaporkan_saya) {
            return [
                'id_posting' => $p->id_posting,
                'id_komunitas' => $p->id_komunitas,
                'isi_posting' => null,
                'foto_url' => null,
                'penulis' => null,
                'tag_anggota' => [],
                'jumlah_komentar' => 0,
                'created_at' => $p->created_at?->toDateTimeString(),
                'dilaporkan_saya' => true,
                'keterangan_laporan' => self::KETERANGAN_POSTING_DILAPORKAN,
                'bisa_dilaporkan' => false,
                'jumlah_laporan_menunggu' => null,
            ];
        }

        return [
            'id_posting' => $p->id_posting,
            'id_komunitas' => $p->id_komunitas,
            'isi_posting' => $p->isi_posting,
            'foto_url' => $p->foto_url,
            'penulis' => self::ringkasPenulis($p->player),
            'tag_anggota' => self::tagDiTeks($p->isi_posting, $petaTag),
            'jumlah_komentar' => (int) ($p->jumlah_komentar ?? 0),
            'created_at' => $p->created_at?->toDateTimeString(),
            'dilaporkan_saya' => false,
            'keterangan_laporan' => null,
            'bisa_dilaporkan' => self::bisaDilaporkan($p, $penampil),
            'jumlah_laporan_menunggu' => self::jumlahLaporanMenunggu(LaporanKonten::JENIS_POSTING, $p->id_posting, $penampil),
        ];
    }

    /** Format komentar (hanya komentar Aktif yang dikirim, R14.07; komentar yang dilaporkan penampil disembunyikan, R15.06). */
    public static function formatKomentar(KomentarPosting $k, array $petaTag = [], ?array $penampil = null): array
    {
        if ($k->dilaporkan_saya) {
            return [
                'id_komentar' => $k->id_komentar,
                'id_posting' => $k->id_posting,
                'isi_komentar' => null,
                'tag_anggota' => [],
                'penulis' => null,
                'created_at' => $k->created_at?->toDateTimeString(),
                'dilaporkan_saya' => true,
                'keterangan_laporan' => self::KETERANGAN_KOMENTAR_DILAPORKAN,
                'bisa_dilaporkan' => false,
                'jumlah_laporan_menunggu' => null,
            ];
        }

        return [
            'id_komentar' => $k->id_komentar,
            'id_posting' => $k->id_posting,
            'isi_komentar' => $k->isi_komentar,
            'tag_anggota' => self::tagDiTeks($k->isi_komentar, $petaTag),
            'penulis' => self::ringkasPenulis($k->player),
            'created_at' => $k->created_at?->toDateTimeString(),
            'dilaporkan_saya' => false,
            'keterangan_laporan' => null,
            'bisa_dilaporkan' => self::bisaDilaporkan($k, $penampil),
            'jumlah_laporan_menunggu' => self::jumlahLaporanMenunggu(LaporanKonten::JENIS_KOMENTAR, $k->id_komentar, $penampil),
        ];
    }

    private static function ringkasPenulis($player): ?array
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

    /** Posting Aktif di komunitas Aktif (R12.09, R14.07: posting yang dihapus dianggap tidak ada). */
    private function temukanPosting($id): ?PostingKomunitas
    {
        return PostingKomunitas::whereKey($id)
            ->where('status_posting', PostingKomunitas::STATUS_AKTIF)
            ->whereHas('komunitas', fn ($q) => $q->where('status_komunitas', Komunitas::STATUS_AKTIF))
            ->first();
    }

    private function anggotaAktif(int $idKomunitas, int $idPlayer): bool
    {
        return AnggotaKomunitas::cekKeanggotaan($idKomunitas, $idPlayer)?->status_anggota
            === AnggotaKomunitas::STATUS_AKTIF;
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

    private function bukanAnggota(string $pesan)
    {
        return response()->json(['success' => false, 'message' => $pesan], 403);
    }

    private function komunitasTidakDitemukan()
    {
        return response()->json(['success' => false, 'message' => 'Komunitas tidak ditemukan.'], 404);
    }

    private function postingTidakDitemukan()
    {
        return response()->json(['success' => false, 'message' => 'Posting tidak ditemukan.'], 404);
    }
}