<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\AnggotaKomunitas;
use App\Models\KomentarPosting;
use App\Models\Komunitas;
use App\Models\PostingKomunitas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

/**
 * Fase 3 PB-05 — Posting & Komentar (R14.01–R14.07).
 * SD Posting Komunitas, SD Komentar Postingan, SD Balas Komentar Postingan (PostingController).
 * Notifikasi komentar baru & tag (@username) dikerjakan di PB-07.
 * Balas komentar = komentar biasa yang diawali @username (diisi FE), tanpa kolom induk (R14.05, R14.06).
 */
class PostingController extends Controller
{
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

        $posting->load('player.user:id_user,username');
        $posting->jumlah_komentar = 0;

        return response()->json([
            'success' => true,
            'message' => 'Posting berhasil dibuat.',
            'data' => self::formatPosting($posting),
        ], 201);
    }

    /**
     * GET /posting/{id}?page=
     * Class Player: lihatDetailPosting(id_posting) — SD Komentar Postingan (R12.02, R14.05, R14.07).
     * Komentar urut paling lama, 20 per halaman. Komentar dari posting yang dihapus disembunyikan.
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
        if (!$this->anggotaAktif($posting->id_komunitas, $player->id_player)) {
            return $this->bukanAnggota('Hanya anggota komunitas yang dapat melihat posting ini.');
        }

        $postingDihapus = $posting->status_posting === PostingKomunitas::STATUS_DIHAPUS;

        // SD: where(id_posting) — komentar urut paling lama (R14.05)
        $daftarKomentar = KomentarPosting::with('player.user:id_user,username')
            ->where('id_posting', $posting->id_posting)
            ->when($postingDihapus, fn ($q) => $q->whereRaw('1 = 0')) // R14.07
            ->orderBy('created_at')
            ->orderBy('id_komentar')
            ->paginate(KomentarPosting::PER_HALAMAN);

        $posting->load('player.user:id_user,username');
        $posting->jumlah_komentar = $postingDihapus
            ? 0
            : $posting->komentarAktif()->count();

        return response()->json([
            'success' => true,
            'message' => 'Detail posting berhasil diambil.',
            'data' => [
                'posting' => self::formatPosting($posting),
                'komentar' => collect($daftarKomentar->items())
                    ->map(fn ($k) => self::formatKomentar($k))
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

        if ($posting->status_posting === PostingKomunitas::STATUS_DIHAPUS) {
            return response()->json([
                'success' => false,
                'message' => 'Posting ini telah dihapus oleh admin komunitas.',
            ], 422);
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

        $komentar->load('player.user:id_user,username');

        return response()->json([
            'success' => true,
            'message' => 'Komentar berhasil dikirim.',
            'data' => [
                'komentar' => self::formatKomentar($komentar),
                'jumlah_komentar' => $posting->komentarAktif()->count(),
            ],
        ], 201);
    }

    /** Format posting untuk beranda & detail (R14.07: konten dihapus diganti keterangan). */
    public static function formatPosting(PostingKomunitas $p): array
    {
        $dihapus = $p->status_posting === PostingKomunitas::STATUS_DIHAPUS;

        return [
            'id_posting' => $p->id_posting,
            'id_komunitas' => $p->id_komunitas,
            'isi_posting' => $dihapus ? null : $p->isi_posting,
            'foto_url' => $dihapus ? null : $p->foto_url,
            'status_posting' => $p->status_posting,
            'dihapus' => $dihapus,
            'keterangan' => $dihapus ? PostingKomunitas::KETERANGAN_DIHAPUS : null,
            'penulis' => self::ringkasPenulis($p->player),
            'jumlah_komentar' => $dihapus ? 0 : (int) ($p->jumlah_komentar ?? 0),
            'created_at' => $p->created_at?->toDateTimeString(),
        ];
    }

    /** Format komentar (R14.07: komentar dihapus diganti keterangan). */
    public static function formatKomentar(KomentarPosting $k): array
    {
        $dihapus = $k->status_komentar === KomentarPosting::STATUS_DIHAPUS;

        return [
            'id_komentar' => $k->id_komentar,
            'id_posting' => $k->id_posting,
            'isi_komentar' => $dihapus ? null : $k->isi_komentar,
            'status_komentar' => $k->status_komentar,
            'dihapus' => $dihapus,
            'keterangan' => $dihapus ? PostingKomunitas::KETERANGAN_DIHAPUS : null,
            'penulis' => self::ringkasPenulis($k->player),
            'created_at' => $k->created_at?->toDateTimeString(),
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

    /** Posting hanya bisa dibuka jika komunitasnya Aktif (R12.09). */
    private function temukanPosting($id): ?PostingKomunitas
    {
        return PostingKomunitas::whereKey($id)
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