<?php

namespace App\Services;

use App\Models\BandingTurnamen;
use App\Models\LaporanObjek;
use App\Models\Notification;
use App\Models\RiwayatSanksi;
use App\Models\Turnamen;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Revisi PB-18/PB-19 — Masa banding turnamen (R17.14–R17.18).
 * Dipakai bersama oleh Tinjau Laporan (akun, turnamen, komunitas), Tinjau Banding Turnamen, dan scheduler.
 *
 * - Sanksi Suspend untuk akun yang menyelenggarakan turnamen aktif → masa banding 7 hari:
 *   sanksi 'Menunggu Banding', turnamen aktif 'Dalam Peninjauan', laporan terkait 'Menunggu Banding'.
 * - Akun tanpa turnamen aktif → sanksi langsung berlaku (berlakukanTindakan).
 * - berlakukanTindakan(): dipakai saat 7 hari terlewati tanpa banding, banding turnamen ditolak,
 *   atau akun tanpa turnamen aktif.
 *
 * Di class diagram, berlakukanTindakan() & berlakukanSanksiKedaluwarsa() berada di class Admin;
 * di kode ditempatkan di service ini karena dipanggil dari beberapa controller dan dari scheduler.
 */
class MasaBandingService
{
    public const PESAN_SEDANG_MASA_BANDING = 'Akun ini sedang dalam masa banding turnamen. Tunggu keputusan banding terlebih dahulu.';
    public const PESAN_BUAT_TURNAMEN_DITUTUP = 'Kamu sedang dalam masa banding turnamen, sehingga belum dapat membuat turnamen baru.';
    public const STATUS_BELUM_DIAJUKAN = 'Belum Diajukan';

    /**
     * Menjatuhkan sanksi Suspend dari tinjauan laporan.
     * objekLaporan: laporan yang ikut masa banding / ditindaklanjuti saat sanksi berlaku,
     *   [['jenis_objek' => 'akun'|'turnamen', 'id_objek' => …]]; kosong untuk penghentian komunitas
     *   (laporan komunitas langsung ditindaklanjuti oleh hentikanKomunitas).
     * Harus dipanggil di dalam DB::transaction.
     */
    public function jatuhkanSuspend(int $idUser, string $tingkatSanksi, string $alasan, string $sumber, array $objekLaporan = []): array
    {
        // SD: getTurnamenAktifByPenyelenggara(id_user)
        $daftarTurnamenAktif = Turnamen::getTurnamenAktifByPenyelenggara($idUser);

        if ($daftarTurnamenAktif->isEmpty()) {
            // SD: alt [Tidak memiliki turnamen aktif] → sanksi langsung berlaku (R17.14)
            $sanksi = RiwayatSanksi::create([
                'id_user' => $idUser,
                'tingkat_sanksi' => $tingkatSanksi,
                'alasan' => $alasan,
                'status_sanksi' => RiwayatSanksi::STATUS_BERLAKU,
                'sumber' => $sumber,
            ]);
            $tindakan = $this->berlakukanTindakan($idUser, $sanksi, $objekLaporan);

            return [
                'masa_banding' => false,
                'sanksi' => $sanksi->fresh()->format(),
                'turnamen_dalam_peninjauan' => [],
            ] + $tindakan;
        }

        // SD: alt [memiliki turnamen aktif (masa banding 7 hari)]
        // create(id_user, tingkat_sanksi, alasan, sumber) → status 'Menunggu Banding', batas_banding = sekarang + 7 hari
        $sanksi = RiwayatSanksi::create([
            'id_user' => $idUser,
            'tingkat_sanksi' => $tingkatSanksi,
            'alasan' => $alasan,
            'tanggal_mulai' => null,
            'status_sanksi' => RiwayatSanksi::STATUS_MENUNGGU_BANDING,
            'sumber' => $sumber,
            'batas_banding' => now()->addMinutes(RiwayatSanksi::menitMasaBanding()),
        ]);

        // SD: tandaiDalamPeninjauan(id_user)
        $turnamenDibekukan = Turnamen::tandaiDalamPeninjauan($idUser);

        // SD: tandaiMenungguBanding(jenis_objek, id_objek)
        foreach ($objekLaporan as $objek) {
            LaporanObjek::tandaiMenungguBanding($objek['jenis_objek'], (int) $objek['id_objek']);
        }

        // SD: buatNotifikasiFormBanding(id_user, sanksi)
        Notification::buatNotifikasiFormBanding($idUser, $sanksi);

        return [
            'masa_banding' => true,
            'sanksi' => $sanksi->format(),
            'turnamen_dalam_peninjauan' => $this->ringkasTurnamen($turnamenDibekukan),
            'turnamen_dihentikan' => [],
            'jumlah_laporan_ditindaklanjuti' => 0,
        ];
    }

    /**
     * SD Tinjau Laporan (bagian Tindakan Berlaku) / Tinjau Banding Turnamen: berlakukanTindakan(id_user, sanksi).
     * 1. berlakukan() — sanksi Berlaku, tanggal_mulai = sekarang (jika masih Menunggu Banding)
     * 2. hentikanTurnamenAktif(id_user) — turnamen aktif / Dalam Peninjauan → dihentikan
     *    (+ turnamen yang dilaporkan, meskipun sudah selesai, R17.05)
     * 3. suspend(id_user, tingkat_sanksi)
     * 4. tindakLanjuti(objek terkait sanksi) → notifikasi pelapor (R15.07)
     * 5. buatNotifikasiTurnamenDihentikan(turnamen) → peserta & pendaftar menunggu (R16.06)
     * objekLaporan null = diambil dari laporan Menunggu Banding milik akun (masa banding).
     * Harus dipanggil di dalam DB::transaction.
     */
    public function berlakukanTindakan(int $idUser, RiwayatSanksi $sanksi, ?array $objekLaporan = null): array
    {
        $objekLaporan ??= LaporanObjek::getObjekMenungguBanding($idUser);

        // SD: berlakukan()
        if ($sanksi->status_sanksi !== RiwayatSanksi::STATUS_BERLAKU || $sanksi->tanggal_mulai === null) {
            $sanksi->berlakukan();
        }

        // SD: hentikanTurnamenAktif(id_user)
        $daftarTurnamen = Turnamen::hentikanTurnamenAktif($idUser);

        // Turnamen yang dilaporkan tetap dihentikan walaupun sudah selesai (R17.05)
        $idDilaporkan = collect($objekLaporan)
            ->where('jenis_objek', LaporanObjek::JENIS_TURNAMEN)
            ->pluck('id_objek')
            ->diff(collect($daftarTurnamen)->pluck('id_turnamen'));
        if ($idDilaporkan->isNotEmpty()) {
            $tambahan = Turnamen::with('pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara,nomor_telepon_penyelenggara')
                ->whereIn('id_turnamen', $idDilaporkan)
                ->where('status', Turnamen::STATUS_SELESAI)
                ->lockForUpdate()
                ->get();
            foreach ($tambahan as $turnamen) {
                $turnamen->hentikan();
                $daftarTurnamen[] = $turnamen;
            }
        }

        // SD: suspend(id_user, tingkat_sanksi)
        User::suspend($idUser, $sanksi->tingkat_sanksi);

        // SD: tindakLanjuti(objek terkait sanksi) → buatNotifikasiLaporanDitindaklanjuti(daftarPelapor)
        $jumlahLaporan = 0;
        foreach ($objekLaporan as $objek) {
            $daftarPelapor = LaporanObjek::tindakLanjuti($objek['jenis_objek'], (int) $objek['id_objek'], true);
            Notification::buatNotifikasiLaporanDitindaklanjuti($daftarPelapor);
            $jumlahLaporan += $daftarPelapor->count();
        }

        // SD: buatNotifikasiTurnamenDihentikan(turnamen, daftarPeserta) — peserta + pendaftar menunggu (R16.06)
        foreach ($daftarTurnamen as $turnamen) {
            Notification::buatNotifikasiTurnamenDihentikan($turnamen);
        }

        return [
            'turnamen_dihentikan' => $this->ringkasTurnamen($daftarTurnamen),
            'jumlah_laporan_ditindaklanjuti' => $jumlahLaporan,
        ];
    }

    /**
     * SD Tinjau Laporan (Scheduler): berlakukanSanksiKedaluwarsa() — R17.18.
     * Sanksi Menunggu Banding yang batas_banding-nya terlewati dan belum ada banding turnamen
     * → berlakukanTindakan. Mengembalikan jumlah sanksi yang diberlakukan.
     */
    public function berlakukanSanksiKedaluwarsa(): int
    {
        $daftarId = RiwayatSanksi::where('status_sanksi', RiwayatSanksi::STATUS_MENUNGGU_BANDING)
            ->where('batas_banding', '<', now())
            ->whereDoesntHave('bandingTurnamen')
            ->pluck('id_riwayat_sanksi');

        $jumlah = 0;
        foreach ($daftarId as $idSanksi) {
            $jumlah += DB::transaction(function () use ($idSanksi) {
                $sanksi = RiwayatSanksi::lockForUpdate()->find($idSanksi);
                // dicek ulang: bisa saja banding baru masuk atau sudah diproses
                if (!$sanksi
                    || $sanksi->status_sanksi !== RiwayatSanksi::STATUS_MENUNGGU_BANDING
                    || $sanksi->bandingTurnamen()->exists()) {
                    return 0;
                }

                $this->berlakukanTindakan($sanksi->id_user, $sanksi);

                return 1;
            });
        }

        return $jumlah;
    }

    /**
     * SD Ajukan Banding Turnamen: informasiBanding(dataSanksi, dataBanding, batas_banding) — R17.15, R17.16, R17.19.
     * Dipakai lihatInformasiBandingTurnamen() dan respons login (pop up masa banding).
     * status_banding: 'Belum Diajukan' | 'Menunggu' (masih masa banding) atau 'Diterima' | 'Ditolak'
     * (banding turnamen terakhir yang sudah diputuskan), null jika tidak pernah ada masa banding.
     */
    public function ringkasanMasaBanding(int $idUser): array
    {
        // SD: getSanksiMenungguBanding(id_user)
        $sanksi = RiwayatSanksi::getSanksiMenungguBanding($idUser);

        if (!$sanksi) {
            $bandingTerakhir = BandingTurnamen::where('id_user', $idUser)->orderByDesc('id_banding_turnamen')->first();

            return [
                'ada_masa_banding' => false,
                'tampilkan_popup' => false,
                'status_banding' => $bandingTerakhir?->status_banding,
                'banding' => $bandingTerakhir?->formatStatus(),
                'sanksi' => null,
                'batas_banding' => null,
                'sisa_detik' => null,
            ];
        }

        // SD: where(id_riwayat_sanksi)->first() — banding turnamen atas sanksi ini
        $banding = $sanksi->bandingTurnamen;
        $sisaDetik = $sanksi->batas_banding ? (int) max(0, floor(now()->diffInSeconds($sanksi->batas_banding, false))) : null;
        $belumDiajukan = $banding === null;

        return [
            'ada_masa_banding' => true,
            // R17.19: pop up tiap login selama banding belum diajukan dan batas belum lewat
            'tampilkan_popup' => $belumDiajukan && $sisaDetik !== 0,
            'status_banding' => $belumDiajukan ? self::STATUS_BELUM_DIAJUKAN : $banding->status_banding,
            'banding' => $banding?->formatStatus(),
            'sanksi' => $sanksi->format(),
            'batas_banding' => $sanksi->batas_banding?->toDateTimeString(),
            // hitung mundur hanya selama banding belum diajukan (R17.16)
            'sisa_detik' => $belumDiajukan ? $sisaDetik : null,
        ];
    }

    /** Akun sedang dalam masa banding turnamen (sudah punya sanksi Menunggu Banding). */
    public function sedangMasaBanding(int $idUser): bool
    {
        return RiwayatSanksi::where('id_user', $idUser)
            ->where('status_sanksi', RiwayatSanksi::STATUS_MENUNGGU_BANDING)
            ->exists();
    }

    private function ringkasTurnamen(iterable $daftarTurnamen): array
    {
        return collect($daftarTurnamen)->map(fn (Turnamen $t) => [
            'id_turnamen' => $t->id_turnamen,
            'nama_turnamen' => $t->pengajuan?->nama_turnamen,
        ])->values()->all();
    }
}