<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\AnggotaKomunitas;
use App\Models\Komunitas;
use App\Models\LaporanObjek;
use App\Models\Player;
use App\Models\Turnamen;
use App\Models\User;
use App\Services\PendaftaranTurnamenService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Fase 3 PB-10 — Pelaporan Komunitas, Turnamen, dan Akun (US25–US27; R15.01–R15.06).
 * SD Laporkan Komunitas, SD Laporkan Turnamen, SD Laporkan Akun (LaporanObjekController).
 * - Komunitas: anggota aktif yang bukan Admin Komunitas.
 * - Turnamen: anggota roster Squad peserta yang pendaftarannya diterima,
 *   saat turnamen berstatus pendaftaran, berlangsung, atau selesai.
 * - Akun: profil Player lain (bukan akun sendiri).
 * Satu Player hanya dapat melaporkan objek yang sama satu kali (R15.05).
 * Laporan langsung masuk daftar tinjauan Admin Platform (tanpa batas minimum pelapor).
 */
class LaporanObjekController extends Controller
{
    /** Status turnamen yang masih dapat dilaporkan (keputusan SA). */
    private const STATUS_TURNAMEN_BISA_DILAPORKAN = ['pendaftaran', 'berlangsung', 'selesai'];

    public function __construct(private PendaftaranTurnamenService $pendaftaranService)
    {
    }

    /**
     * POST /komunitas/{id}/laporkan   (multipart/form-data)
     * body: kategori_laporan, keterangan?, bukti[]? (maks 3 JPG/PNG, masing-masing maks 2 MB)
     * Class Player: laporkanKomunitas(id_komunitas, kategori_laporan, keterangan, bukti) : LaporanObjek — US25.
     */
    public function laporkanKomunitas(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $komunitas = Komunitas::aktif()->find($id);
        if (!$komunitas) {
            return $this->tidakDitemukan('Komunitas tidak ditemukan.');
        }

        // SD: isAdmin(id_komunitas, id_player) — hanya anggota aktif yang bukan Admin Komunitas (R15.01)
        $bisaMelaporkan = self::bisaMelaporkanKomunitas($komunitas->id_komunitas, $player->id_player);

        return $this->laporkan($request, $player, LaporanObjek::JENIS_KOMUNITAS, $komunitas->id_komunitas, $bisaMelaporkan);
    }

    /**
     * POST /turnamen/{id}/laporkan   (multipart/form-data)
     * Class Player: laporkanTurnamen(id_turnamen, kategori_laporan, keterangan, bukti) : LaporanObjek — US26.
     */
    public function laporkanTurnamen(Request $request, $id)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        $turnamen = Turnamen::find($id);
        if (!$turnamen) {
            return $this->tidakDitemukan('Turnamen tidak ditemukan.');
        }

        // SD: where(id_turnamen, id_player, status_pendaftaran = 'Diterima') + status turnamen (R15.01)
        $bisaMelaporkan = $this->bisaMelaporkanTurnamen($turnamen, $player->id_player);

        return $this->laporkan($request, $player, LaporanObjek::JENIS_TURNAMEN, $turnamen->id_turnamen, $bisaMelaporkan);
    }

    /**
     * POST /akun/{id_user}/laporkan   (multipart/form-data)
     * Class Player: laporkanAkun(id_user, kategori_laporan, keterangan, bukti) : LaporanObjek — US27.
     */
    public function laporkanAkun(Request $request, $idUser)
    {
        $player = $request->user()->player;
        if (!$player) {
            return $this->bukanPlayer();
        }

        // Hanya akun Player yang dapat dilaporkan
        $akun = User::whereKey($idUser)->whereHas('player')->first();
        if (!$akun) {
            return $this->tidakDitemukan('Akun tidak ditemukan.');
        }

        // R15.01: akun tidak dapat melaporkan dirinya sendiri
        $bisaMelaporkan = (int) $akun->id_user !== (int) $request->user()->id_user;

        return $this->laporkan($request, $player, LaporanObjek::JENIS_AKUN, $akun->id_user, $bisaMelaporkan);
    }

    // ==========================================================
    // Hak melapor & keterangan untuk halaman objek (R15.01, R15.06)
    // ==========================================================

    public static function bisaMelaporkanKomunitas(int $idKomunitas, int $idPlayer): bool
    {
        $anggota = AnggotaKomunitas::cekKeanggotaan($idKomunitas, $idPlayer);

        return $anggota?->status_anggota === AnggotaKomunitas::STATUS_AKTIF
            && $anggota->role_komunitas !== AnggotaKomunitas::ROLE_ADMIN;
    }

    public function bisaMelaporkanTurnamen(Turnamen $turnamen, int $idPlayer): bool
    {
        return in_array($turnamen->status, self::STATUS_TURNAMEN_BISA_DILAPORKAN, true)
            && $this->pendaftaranService->pendaftaranDiterimaPlayer($turnamen->id_turnamen, $idPlayer) !== null;
    }

    /**
     * Info laporan untuk halaman komunitas, ruang turnamen, dan profil Player:
     * menu Laporkan ditampilkan jika bisa_melaporkan; setelah melapor tampil keterangan_laporan (R15.06).
     * Objek yang dilaporkan tetap dapat diakses pelapor.
     */
    public static function infoLaporan(string $jenisObjek, int $idObjek, ?int $idPlayer, bool $berhak): array
    {
        $laporanSaya = LaporanObjek::getLaporanSaya($idPlayer, $jenisObjek, $idObjek);
        // Revisi UAT: hanya laporan yang masih ditinjau yang menahan laporan baru
        $masihDitinjau = $laporanSaya && in_array($laporanSaya->status_laporan, LaporanObjek::STATUS_AKTIF, true);

        return [
            'bisa_melaporkan' => $berhak && !$masihDitinjau,
            'dilaporkan_saya' => $masihDitinjau,
            // status laporan terakhir (Menunggu / Menunggu Banding / Ditindaklanjuti / Ditolak), null jika belum pernah
            'status_laporan_saya' => $laporanSaya?->status_laporan,
            'keterangan_laporan' => $masihDitinjau ? self::keteranganTelahMelaporkan($jenisObjek) : null,
        ];
    }

    public static function keteranganTelahMelaporkan(string $jenisObjek): string
    {
        return "Kamu telah melaporkan {$jenisObjek} ini. Laporan sedang ditinjau";
    }

    // ==========================================================
    // Proses bersama
    // ==========================================================

    /**
     * SD: cek hak → sudahMelaporkan → validasiLaporan → create(laporan_objek + bukti_laporan).
     */
    private function laporkan(Request $request, Player $player, string $jenisObjek, int $idObjek, bool $bisaMelaporkan)
    {
        $pesanTidakDapat = "Kamu tidak dapat melaporkan {$jenisObjek} ini";

        // SD: sudahMelaporkan(id_player, jenis_objek, id_objek) — R15.05
        $sudahMelaporkan = LaporanObjek::sudahMelaporkan($player->id_player, $jenisObjek, $idObjek);

        // SD: alt [tidak berhak atau sudah pernah melaporkan]
        if (!$bisaMelaporkan || $sudahMelaporkan) {
            return response()->json([
                'success' => false,
                'message' => $pesanTidakDapat,
                'data' => ['sudah_melaporkan' => $sudahMelaporkan],
            ], 403);
        }

        // SD: validasiLaporan(kategori_laporan, keterangan, bukti) — R15.03, R15.04
        $validator = $this->validasiLaporan($request, $jenisObjek);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $kategori = $request->input('kategori_laporan');
        $keterangan = $request->input('keterangan');
        $keterangan = ($keterangan === null || $keterangan === '') ? null : $keterangan;

        $daftarPath = [];
        try {
            foreach ($request->file('bukti', []) as $file) {
                $daftarPath[] = $file->store('bukti-laporan', 'public');
            }

            $laporan = DB::transaction(function () use ($player, $jenisObjek, $idObjek, $kategori, $keterangan, $daftarPath) {
                // Revisi UAT: tanpa unique index → kunci baris pelapor & cek ulang agar klik ganda tidak membuat 2 laporan aktif
                Player::whereKey($player->id_player)->lockForUpdate()->first();
                if (LaporanObjek::sudahMelaporkan($player->id_player, $jenisObjek, $idObjek)) {
                    throw new UniqueConstraintViolationException('mysql', '', [], new \RuntimeException('Laporan aktif sudah ada.'));
                }

                // SD: create(id_pelapor, jenis_objek, id_objek, kategori_laporan, keterangan, bukti)
                $laporan = LaporanObjek::create([
                    'id_pelapor' => $player->id_player,
                    'jenis_objek' => $jenisObjek,
                    'id_objek' => $idObjek,
                    'kategori_laporan' => $kategori,
                    'keterangan' => $keterangan,
                    'status_laporan' => LaporanObjek::STATUS_MENUNGGU,
                ]);

                foreach ($daftarPath as $path) {
                    $laporan->bukti()->create(['path_bukti' => $path]);
                }

                return $laporan->load('bukti');
            });
        } catch (UniqueConstraintViolationException) {
            Storage::disk('public')->delete($daftarPath);

            return response()->json([
                'success' => false,
                'message' => $pesanTidakDapat,
                'data' => ['sudah_melaporkan' => true],
            ], 403);
        } catch (\Throwable $e) {
            Storage::disk('public')->delete($daftarPath);
            throw $e;
        }

        $keteranganLaporan = self::keteranganTelahMelaporkan($jenisObjek);

        return response()->json([
            'success' => true,
            'message' => $keteranganLaporan,
            'data' => [
                'id_laporan_objek' => $laporan->id_laporan_objek,
                'jenis_objek' => $jenisObjek,
                'id_objek' => $idObjek,
                'kategori_laporan' => $laporan->kategori_laporan,
                'keterangan' => $laporan->keterangan,
                'status_laporan' => $laporan->status_laporan,
                'bukti' => $laporan->bukti->map(fn ($b) => [
                    'id_bukti_laporan' => $b->id_bukti_laporan,
                    'url' => $b->url,
                ])->values(),
                'dilaporkan_saya' => true,
                'keterangan_laporan' => $keteranganLaporan,
            ],
        ], 201);
    }

    /**
     * SD: validasiLaporan(kategori_laporan, keterangan, bukti).
     * Kategori per objek wajib; keterangan opsional maks 500, wajib jika Lainnya;
     * bukti opsional maks 3 gambar JPG/PNG, masing-masing maks 2 MB.
     */
    private function validasiLaporan(Request $request, string $jenisObjek)
    {
        if (is_string($request->input('keterangan'))) {
            $request->merge(['keterangan' => trim($request->input('keterangan'))]);
        }
        $lainnya = $request->input('kategori_laporan') === LaporanObjek::KATEGORI_LAINNYA;

        return Validator::make($request->all(), [
            'kategori_laporan' => ['required', 'string', Rule::in(LaporanObjek::KATEGORI_LAPORAN[$jenisObjek])],
            'keterangan' => $lainnya
                ? ['required', 'string', 'max:' . LaporanObjek::MAKS_KETERANGAN]
                : ['nullable', 'string', 'max:' . LaporanObjek::MAKS_KETERANGAN],
            'bukti' => ['nullable', 'array', 'max:' . LaporanObjek::MAKS_BUKTI],
            'bukti.*' => ['file', 'mimes:jpg,jpeg,png', 'max:' . LaporanObjek::MAKS_BUKTI_KB],
        ], [
            'kategori_laporan.required' => 'Kategori laporan wajib dipilih.',
            'kategori_laporan.in' => 'Kategori laporan tidak valid.',
            'keterangan.required' => 'Keterangan wajib diisi untuk kategori Lainnya.',
            'keterangan.max' => 'Keterangan maksimal 500 karakter.',
            'bukti.array' => 'Bukti laporan tidak valid.',
            'bukti.max' => 'Bukti laporan maksimal 3 gambar.',
            'bukti.*.file' => 'Bukti laporan harus berupa file gambar.',
            'bukti.*.mimes' => 'Bukti laporan harus berformat JPG atau PNG.',
            'bukti.*.max' => 'Ukuran setiap bukti laporan maksimal 2 MB.',
        ]);
    }

    private function bukanPlayer()
    {
        return response()->json(['success' => false, 'message' => 'Profil player tidak ditemukan.'], 403);
    }

    private function tidakDitemukan(string $pesan)
    {
        return response()->json(['success' => false, 'message' => $pesan], 404);
    }
}