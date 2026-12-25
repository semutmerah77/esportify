<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Notifications\DatabaseNotification;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * PB-30 & PB-31 — Notification (tabel notifications, Laravel Database Notifications).
 *
 * Atribut: id (uuid), type (jenis notifikasi), notifiable_type, notifiable_id,
 * data (JSON: judul, pesan, pengirim, terkait, tautan, kunci), read_at, created_at, updated_at.
 *
 * markAsRead() : void diwarisi dari DatabaseNotification (UPDATE read_at = NOW()).
 *
 * data.kunci = penanda kejadian (mis. "bracket_dipublikasikan:turnamen:7").
 * Satu kejadian hanya membuat satu notifikasi per penerima (R10.16).
 */
class Notification extends DatabaseNotification
{
    /** R10.04: notifikasi ditampilkan & disimpan 30 hari. */
    public const MASA_SIMPAN_HARI = 30;

    /** Notifikasi 30 hari terakhir (yang lebih lama tidak ditampilkan). */
    public function scopeMasihBerlaku(Builder $query): Builder
    {
        return $query->where('created_at', '>=', now()->subDays(self::MASA_SIMPAN_HARI));
    }

    /**
     * R10.04: pengelompokan Halaman Notifikasi.
     * hari_ini | 7_hari_terakhir | 30_hari_terakhir
     */
    public function kelompokWaktu(): string
    {
        if ($this->created_at->isToday()) {
            return 'hari_ini';
        }

        return $this->created_at->gte(now()->subDays(7)->startOfDay())
            ? '7_hari_terakhir'
            : '30_hari_terakhir';
    }

    /**
     * SD (Scheduler): hapusNotifikasiKedaluwarsa() : int
     * DELETE notifications WHERE created_at < NOW() - INTERVAL 30 DAY.
     */
    public static function hapusNotifikasiKedaluwarsa(): int
    {
        return static::where('created_at', '<', now()->subDays(self::MASA_SIMPAN_HARI))->delete();
    }

    // ==========================================
    // PB-31 — PEMBUAT NOTIFIKASI
    // ==========================================

    public const JENIS_PENGUMUMAN_BARU = 'pengumuman_baru';
    public const JENIS_TURNAMEN_DIBATALKAN = 'turnamen_dibatalkan';
    public const JENIS_BRACKET_DIPUBLIKASIKAN = 'bracket_dipublikasikan';
    public const JENIS_PENDAFTARAN_DITERIMA = 'pendaftaran_diterima';
    public const JENIS_PENDAFTARAN_DITOLAK = 'pendaftaran_ditolak';

    public const JENIS_JUARA_DITETAPKAN = 'juara_ditetapkan';
    public const JENIS_PERMINTAAN_BERGABUNG = 'permintaan_bergabung';
    public const JENIS_UNDANGAN_SQUAD = 'undangan_squad';
    public const JENIS_PENGAJUAN_DISETUJUI = 'pengajuan_disetujui';
    public const JENIS_PENGAJUAN_PERLU_REVISI = 'pengajuan_perlu_revisi';
    public const JENIS_PENGAJUAN_DITOLAK = 'pengajuan_ditolak';
    // Fase 3 PB-02 (R16.03)
    public const JENIS_PENGAJUAN_KOMUNITAS_DISETUJUI = 'pengajuan_komunitas_disetujui';
    public const JENIS_PENGAJUAN_KOMUNITAS_DITOLAK = 'pengajuan_komunitas_ditolak';
    // Revisi Sprint 3 PB-17 (R11.09, R16.03)
    public const JENIS_PENGAJUAN_KOMUNITAS_PERLU_REVISI = 'pengajuan_komunitas_perlu_revisi';
    // Fase 3 PB-07 (R16.01, R16.02, R16.04)
    public const JENIS_KOMENTAR_BARU = 'komentar_baru';
    public const JENIS_DITANDAI = 'ditandai';
    public const JENIS_KONTEN_DIHAPUS = 'konten_dihapus';
    public const JENIS_DIKELUARKAN_KOMUNITAS = 'dikeluarkan_komunitas';
    // Fase 3 PB-08 (R15.07)
    public const JENIS_LAPORAN_DITINDAKLANJUTI = 'laporan_ditindaklanjuti';
    // Fase 3 PB-11 & PB-12 (R16.05, R17.05, R17.11)
    public const JENIS_TURNAMEN_DIHENTIKAN = 'turnamen_dihentikan';
    public const JENIS_PERINGATAN_AKUN = 'peringatan_akun';
    // Revisi PB-18/PB-19 (R16.08–R16.10)
    public const JENIS_TURNAMEN_AKAN_DIHENTIKAN = 'turnamen_akan_dihentikan';
    public const JENIS_BANDING_TURNAMEN_DITERIMA = 'banding_turnamen_diterima';
    public const JENIS_KOMUNITAS_DIHENTIKAN = 'komunitas_dihentikan';
    public const JENIS_HASIL_BANDING_KOMUNITAS = 'hasil_banding_komunitas';
    // Revisi UAT — SD Perpanjang Jadwal
    public const JENIS_TURNAMEN_DIPERPANJANG = 'turnamen_diperpanjang';

    /** R10.15: peran pengirim. */
    public const PENGIRIM_PENYELENGGARA = 'Penyelenggara';
    public const PENGIRIM_LEADER = 'Leader';
    public const PENGIRIM_PLAYER = 'Player';
    public const PENGIRIM_ADMIN = 'Admin Platform';
    public const PENGIRIM_SISTEM = 'Sistem';
    public const PENGIRIM_ADMIN_KOMUNITAS = 'Admin Komunitas';

    /**
     * SD: cekNotifikasiSudahDibuat() : boolean
     * Apakah kejadian (kunci) ini sudah pernah dinotifikasikan ke user tersebut.
     */
    public static function cekNotifikasiSudahDibuat(string $kunci, int $idUser): bool
    {
        return static::where('notifiable_type', (new User())->getMorphClass())
            ->where('notifiable_id', $idUser)
            ->where('data->kunci', $kunci)
            ->exists();
    }

    /** R10.06 — anggota roster peserta (diterima) saat Penyelenggara menyimpan pengumuman baru. */
    public static function buatNotifikasiPengumumanBaru(Pengumuman $pengumuman): void
    {
        $turnamen = Turnamen::with('pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara')
            ->find($pengumuman->id_turnamen);
        if (!$turnamen) {
            return;
        }

        static::kirim(
            static::penerimaRosterPeserta($turnamen->id_turnamen),
            self::JENIS_PENGUMUMAN_BARU,
            [
                'judul' => 'Pengumuman baru',
                'pesan' => $pengumuman->judul,
                'pengirim' => static::pengirimPenyelenggara($turnamen),
                'terkait' => static::terkaitTurnamen($turnamen),
                'tautan' => "/turnamen/ikut/{$turnamen->id_turnamen}?tab=pengumuman&pengumuman={$pengumuman->id_pengumuman}",
                'id_pengumuman' => $pengumuman->id_pengumuman,
            ],
            "pengumuman_baru:pengumuman:{$pengumuman->id_pengumuman}"
        );
    }

    /**
     * R10.07 — anggota roster peserta setelah Admin menyetujui pembatalan.
     * Turnamen berbayar: ajakan mengisi data refund + tab Refund.
     */
    public static function buatNotifikasiTurnamenDibatalkan(Turnamen $turnamen, bool $berbayar): void
    {
        $turnamen->loadMissing('pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara');
        $id = $turnamen->id_turnamen;

        static::kirim(
            static::penerimaRosterPeserta($id),
            self::JENIS_TURNAMEN_DIBATALKAN,
            [
                'judul' => 'Turnamen dibatalkan',
                'pesan' => $berbayar
                    ? 'Turnamen ini dibatalkan. Silakan isi data pengembalian dana pada tab Refund.'
                    : 'Turnamen ini dibatalkan.',
                'pengirim' => ['peran' => self::PENGIRIM_ADMIN, 'nama' => 'Admin ESPORTIFY'],
                'terkait' => static::terkaitTurnamen($turnamen),
                'tautan' => $berbayar ? "/turnamen/ikut/{$id}?tab=pengembalian" : "/turnamen/ikut/{$id}",
            ],
            "turnamen_dibatalkan:turnamen:{$id}"
        );
    }

    /**
     * Revisi UAT — SD Perpanjang Jadwal: buatNotifikasiTurnamenDiperpanjang(turnamen) : void.
     * Dipanggil setelah terapkanPerpanjangan() berhasil. Penerima: anggota roster Squad pendaftar
     * yang menunggu verifikasi dan yang sudah diterima. Setiap perpanjangan = notifikasi baru.
     */
    public static function buatNotifikasiTurnamenDiperpanjang(Turnamen $turnamen): void
    {
        $turnamen->loadMissing('pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara,jadwal_pendaftaran_tutup,jadwal_main');
        $id = $turnamen->id_turnamen;
        $tutupBaru = $turnamen->jadwalPendaftaranTutupAktif();
        $mainBaru = $turnamen->jadwalMainAktif();
        $format = fn ($waktu) => $waktu ? $waktu->translatedFormat('d F Y, H:i') : '-';

        static::kirim(
            static::penerimaPesertaDanPendaftar($id),
            self::JENIS_TURNAMEN_DIPERPANJANG,
            [
                'judul' => 'Jadwal turnamen diperpanjang',
                'pesan' => "Jadwal turnamen \"{$turnamen->pengajuan?->nama_turnamen}\" diperpanjang. "
                    . "Pendaftaran ditutup {$format($tutupBaru)}, jadwal main {$format($mainBaru)}.",
                'pengirim' => static::pengirimPenyelenggara($turnamen),
                'terkait' => static::terkaitTurnamen($turnamen) + [
                    'jadwal_pendaftaran_tutup_baru' => $tutupBaru?->toDateTimeString(),
                    'jadwal_main_baru' => $mainBaru?->toDateTimeString(),
                ],
                'tautan' => "/turnamen/{$id}",
            ],
            // kunci memuat jadwal baru → perpanjangan berikutnya tetap dinotifikasikan
            "turnamen_diperpanjang:turnamen:{$id}:" . $tutupBaru?->timestamp . ':' . $mainBaru?->timestamp
        );
    }

    /**
     * SD: buatNotifikasiBracketDipublikasikan() — R10.08.
     * Manual oleh Penyelenggara atau otomatis oleh sistem (scheduler turnamen:mulai).
     */
    public static function buatNotifikasiBracketDipublikasikan(Turnamen $turnamen, bool $otomatis = false): void
    {
        $turnamen->loadMissing('pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara');
        $id = $turnamen->id_turnamen;

        static::kirim(
            static::penerimaRosterPeserta($id),
            self::JENIS_BRACKET_DIPUBLIKASIKAN,
            [
                'judul' => 'Bracket dipublikasikan',
                'pesan' => 'Bracket turnamen sudah dipublikasikan. Cek jadwal dan lawan Squad kamu.',
                'pengirim' => $otomatis
                    ? ['peran' => self::PENGIRIM_SISTEM, 'nama' => 'ESPORTIFY']
                    : static::pengirimPenyelenggara($turnamen),
                'terkait' => static::terkaitTurnamen($turnamen),
                'tautan' => "/turnamen/ikut/{$id}?tab=bracket",
            ],
            "bracket_dipublikasikan:turnamen:{$id}"
        );
    }

    /**
     * R10.10 — anggota roster yang didaftarkan saat Penyelenggara memverifikasi
     * pendaftaran turnamen berbayar. Penolakan memuat alasan.
     */
    public static function buatNotifikasiHasilPendaftaran(PendaftaranTurnamen $pendaftaran): void
    {
        $diterima = $pendaftaran->status_pendaftaran === 'diterima';
        $turnamen = Turnamen::with('pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara')
            ->find($pendaftaran->id_turnamen);
        if (!$turnamen) {
            return;
        }

        $idUser = DB::table('anggota_pendaftaran_turnamen as a')
            ->join('players as pl', 'pl.id_player', '=', 'a.id_player')
            ->where('a.id_pendaftaran', $pendaftaran->id_pendaftaran)
            ->distinct()
            ->pluck('pl.id_user');

        static::kirim(
            $idUser,
            $diterima ? self::JENIS_PENDAFTARAN_DITERIMA : self::JENIS_PENDAFTARAN_DITOLAK,
            [
                'judul' => $diterima ? 'Pendaftaran diterima' : 'Pendaftaran ditolak',
                'pesan' => $diterima
                    ? 'Pendaftaran Squad kamu diterima. Squad kamu resmi menjadi peserta turnamen.'
                    : 'Pendaftaran Squad kamu ditolak. Alasan: ' . $pendaftaran->alasan_penolakan,
                'pengirim' => static::pengirimPenyelenggara($turnamen),
                'terkait' => static::terkaitTurnamen($turnamen),
                'tautan' => "/pendaftaran/{$pendaftaran->id_pendaftaran}",
                'alasan_penolakan' => $diterima ? null : $pendaftaran->alasan_penolakan,
            ],
            "pendaftaran_{$pendaftaran->status_pendaftaran}:pendaftaran:{$pendaftaran->id_pendaftaran}"
        );
    }

     /**
     * SD: buatNotifikasiJuaraDitetapkan() — R10.09.
     * Anggota roster semua Squad peserta + Penyelenggara, setelah masa koreksi
     * berakhir dan turnamen berstatus Selesai. Mengarah ke tab Bracket.
     */
    public static function buatNotifikasiJuaraDitetapkan(Turnamen $turnamen): void
    {
        $turnamen->loadMissing('pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara', 'penyelenggara.player');
        $id = $turnamen->id_turnamen;

        $juara1 = DB::table('pendaftaran_turnamen as p')
            ->join('squad as s', 's.id_squad', '=', 'p.id_squad')
            ->where('p.id_turnamen', $id)
            ->where('p.peringkat_akhir', 1)
            ->value('s.nama_squad');
        if (!$juara1) {
            return; // belum ada hasil akhir
        }

        $data = [
            'judul' => 'Juara ditetapkan',
            'pesan' => "Hasil akhir turnamen sudah ditetapkan. Juara 1: {$juara1}.",
            'pengirim' => ['peran' => self::PENGIRIM_SISTEM, 'nama' => 'ESPORTIFY'],
            'terkait' => static::terkaitTurnamen($turnamen),
        ];
        $kunci = "juara_ditetapkan:turnamen:{$id}";

        static::kirim(static::penerimaRosterPeserta($id), self::JENIS_JUARA_DITETAPKAN,
            $data + ['tautan' => "/turnamen/ikut/{$id}?tab=bracket"], $kunci);

        $idPenyelenggara = $turnamen->penyelenggara?->player?->id_user;
        if ($idPenyelenggara) {
            static::kirim([$idPenyelenggara], self::JENIS_JUARA_DITETAPKAN,
                $data + ['tautan' => "/turnamen/{$id}/kelola?tab=bracket"], $kunci);
        }
    }

    /** R10.11 — ke Leader saat Player mengajukan permintaan bergabung. */
    public static function buatNotifikasiPermintaanBergabung(PermintaanBergabung $permintaan): void
    {
        $squad = Squad::with('leader.player')->find($permintaan->id_squad);
        $idLeader = $squad?->leader?->player?->id_user;
        if (!$idLeader) {
            return;
        }

        $pemohon = Player::with('user:id_user,username')->find($permintaan->id_player);

        static::kirim(
            [$idLeader],
            self::JENIS_PERMINTAAN_BERGABUNG,
            [
                'judul' => 'Permintaan bergabung',
                'pesan' => ($pemohon?->user?->username ?? 'Seorang Player') . " ingin bergabung ke Squad {$squad->nama_squad}.",
                'pengirim' => ['peran' => self::PENGIRIM_PLAYER, 'nama' => $pemohon?->user?->username],
                'terkait' => static::terkaitSquad($squad),
                'tautan' => "/squad/{$squad->id_squad}?tab=permintaan",
                'id_permintaan' => $permintaan->id_permintaan,
            ],
            "permintaan_bergabung:permintaan:{$permintaan->id_permintaan}"
        );
    }

    /** R10.12 — ke Player yang diundang saat Leader mengirim undangan. */
    public static function buatNotifikasiUndanganSquad(UndanganSquad $undangan): void
    {
        $squad = Squad::with('leader.player.user:id_user,username')->find($undangan->id_squad);
        $idDiundang = Player::whereKey($undangan->id_player)->value('id_user');
        if (!$squad || !$idDiundang) {
            return;
        }

        $namaLeader = $squad->leader?->player?->user?->username;

        static::kirim(
            [$idDiundang],
            self::JENIS_UNDANGAN_SQUAD,
            [
                'judul' => 'Undangan Squad',
                'pesan' => ($namaLeader ?? 'Leader') . " mengundang kamu bergabung ke Squad {$squad->nama_squad}.",
                'pengirim' => ['peran' => self::PENGIRIM_LEADER, 'nama' => $namaLeader],
                'terkait' => static::terkaitSquad($squad),
                'tautan' => "/squad/{$squad->id_squad}",
                'id_undangan' => $undangan->id_undangan,
            ],
            "undangan_squad:undangan:{$undangan->id_undangan}"
        );
    }

    /**
     * R10.14 — ke Player pengaju saat Admin menyetujui, menolak, atau meminta revisi.
     * Disetujui → Kelola Turnamen; lainnya → Detail Pengajuan.
     */
    public static function buatNotifikasiHasilVerifikasiPengajuan(PengajuanTurnamen $pengajuan): void
    {
        $idPengaju = Player::whereKey($pengajuan->id_player)->value('id_user');
        if (!$idPengaju) {
            return;
        }

        $id = $pengajuan->id_pengajuan;
        $tautanDetail = "/turnamen/pengajuan/{$id}";
        $admin = ['peran' => self::PENGIRIM_ADMIN, 'nama' => 'Admin ESPORTIFY'];

        switch ($pengajuan->status) {
            case 'Disetujui':
                $idTurnamen = Turnamen::where('id_pengajuan', $id)->value('id_turnamen');
                $jenis = self::JENIS_PENGAJUAN_DISETUJUI;
                $judul = 'Pengajuan turnamen disetujui';
                $pesan = 'Pengajuan turnamen kamu disetujui. Turnamen sudah dibuat dan siap dikelola.';
                $tautan = $idTurnamen ? "/turnamen/{$idTurnamen}/kelola" : '/turnamen/kelola';
                $kunci = "pengajuan_disetujui:pengajuan:{$id}";
                break;
            case 'Revisi':
                $batas = app(\App\Services\BatasWaktuPengajuan::class)->batasRevisi($pengajuan);
                $jenis = self::JENIS_PENGAJUAN_PERLU_REVISI;
                $judul = 'Pengajuan turnamen perlu revisi';
                $pesan = 'Pengajuan turnamen kamu perlu direvisi. Catatan Admin: ' . $pengajuan->alasan_admin
                    . ($batas ? '. Kirim revisi paling lambat ' . $batas->translatedFormat('d M Y H:i') . '.' : '');
                $tautan = $tautanDetail;
                $kunci = "pengajuan_perlu_revisi:pengajuan:{$id}:" . strtotime((string) $pengajuan->revisi_diminta_pada);
                break;
            case 'Ditolak':
                $jenis = self::JENIS_PENGAJUAN_DITOLAK;
                $judul = 'Pengajuan turnamen ditolak';
                $pesan = 'Pengajuan turnamen kamu ditolak. Alasan: ' . $pengajuan->alasan_admin;
                $tautan = $tautanDetail;
                $kunci = "pengajuan_ditolak:pengajuan:{$id}:" . strtotime((string) $pengajuan->updated_at);
                break;
            default:
                return;
        }

        static::kirim([$idPengaju], $jenis, [
            'judul' => $judul,
            'pesan' => $pesan,
            'pengirim' => $admin,
            'terkait' => static::terkaitPengajuan($pengajuan),
            'tautan' => $tautan,
        ], $kunci);
    }

    /**
     * Fase 3 PB-02 — SD Verifikasi Pengajuan Komunitas: buatNotifikasiHasilPengajuanKomunitas(pengajuan) — R16.03.
     * Disetujui: mengarah ke beranda komunitas. Ditolak: memuat alasan penolakan.
     */
    public static function buatNotifikasiHasilPengajuanKomunitas(PengajuanKomunitas $pengajuan): void
    {
        $idPengaju = Player::whereKey($pengajuan->id_player)->value('id_user');
        if (!$idPengaju) {
            return;
        }

        $id = $pengajuan->id_pengajuan_komunitas;
        $nama = $pengajuan->nama_komunitas;
        $admin = ['peran' => self::PENGIRIM_ADMIN, 'nama' => 'Admin ESPORTIFY'];

        if ($pengajuan->status_pengajuan_komunitas === PengajuanKomunitas::STATUS_DISETUJUI) {
            $idKomunitas = Komunitas::where('id_pengajuan_komunitas', $id)->value('id_komunitas');
            static::kirim([$idPengaju], self::JENIS_PENGAJUAN_KOMUNITAS_DISETUJUI, [
                'judul' => 'Pengajuan komunitas disetujui',
                'pesan' => "Pengajuan komunitas \"{$nama}\" disetujui. Komunitas sudah dipublikasikan dan kamu menjadi Admin Komunitas.",
                'pengirim' => $admin,
                'terkait' => ['tipe' => 'komunitas', 'id' => $idKomunitas, 'nama' => $nama],
                'tautan' => "/komunitas/{$idKomunitas}",
            ], "pengajuan_komunitas_disetujui:pengajuan_komunitas:{$id}");

            return;
        }

        // Revisi Sprint 3 PB-17 (R16.03): memuat alasan revisi + batas waktu revisi, mengarah ke form revisi.
        // Kunci memuat jumlah_revisi agar setiap permintaan revisi (ke-1, ke-2, ...) mendapat notifikasinya sendiri.
        if ($pengajuan->status_pengajuan_komunitas === PengajuanKomunitas::STATUS_PERLU_REVISI) {
            $alasanRevisi = $pengajuan->riwayatRevisi()->reorder()->orderByDesc('revisi_ke')->value('alasan_revisi');
            $batas = $pengajuan->batasRevisi()?->format('d/m/Y H:i') . ' WIB';
            static::kirim([$idPengaju], self::JENIS_PENGAJUAN_KOMUNITAS_PERLU_REVISI, [
                'judul' => 'Pengajuan komunitas perlu revisi',
                'pesan' => "Pengajuan komunitas \"{$nama}\" perlu direvisi. Alasan: {$alasanRevisi}. "
                    . "Kirim ulang revisi sebelum {$batas}, atau pengajuan otomatis ditolak.",
                'pengirim' => $admin,
                'terkait' => ['tipe' => 'pengajuan_komunitas', 'id' => $id, 'nama' => $nama],
                'tautan' => "/komunitas-saya?tab=status-pengajuan&revisi={$id}",
                'batas_revisi' => $pengajuan->batasRevisi()?->toDateTimeString(),
            ], "pengajuan_komunitas_perlu_revisi:pengajuan_komunitas:{$id}:{$pengajuan->jumlah_revisi}");

            return;
        }

        if ($pengajuan->status_pengajuan_komunitas === PengajuanKomunitas::STATUS_DITOLAK) {
            static::kirim([$idPengaju], self::JENIS_PENGAJUAN_KOMUNITAS_DITOLAK, [
                'judul' => 'Pengajuan komunitas ditolak',
                'pesan' => "Pengajuan komunitas \"{$nama}\" ditolak. Alasan: {$pengajuan->alasan_penolakan}",
                'pengirim' => $admin,
                'terkait' => ['tipe' => 'pengajuan_komunitas', 'id' => $id, 'nama' => $nama],
                'tautan' => '/komunitas-saya?tab=status-pengajuan',
            ], "pengajuan_komunitas_ditolak:pengajuan_komunitas:{$id}");
        }
    }

    /**
     * Fase 3 PB-07 — SD Komentar Postingan: buatNotifikasiKomentarBaru(komentar) — R16.01.
     * Dikirim ke pemilik posting (bukan penulis komentar itu sendiri), mengarah ke detail posting.
     */
    public static function buatNotifikasiKomentarBaru(KomentarPosting $komentar): void
    {
        $posting = static::postingDari($komentar);
        if (!$posting || $posting->id_player === $komentar->id_player) {
            return;
        }
        $posting->loadMissing('komunitas.pengajuan:id_pengajuan_komunitas,nama_komunitas');

        $idPemilik = Player::whereKey($posting->id_player)->value('id_user');
        $pengomentar = static::userDariPlayer($komentar->id_player)?->username;
        $namaKomunitas = $posting->komunitas?->pengajuan?->nama_komunitas;

        static::kirim([$idPemilik], self::JENIS_KOMENTAR_BARU, [
            'judul' => 'Komentar baru di posting kamu',
            'pesan' => "{$pengomentar} mengomentari posting kamu di komunitas \"{$namaKomunitas}\".",
            'pengirim' => ['peran' => self::PENGIRIM_PLAYER, 'nama' => $pengomentar],
            'terkait' => static::terkaitPosting($posting, $namaKomunitas),
            'tautan' => static::tautanPosting($posting),
        ], "komentar_baru:komentar:{$komentar->id_komentar}");
    }

    /**
     * Fase 3 PB-07 — SD Mention: buatNotifikasiDitandai(konten, daftarAnggotaDitandai) — R16.02.
     * konten = PostingKomunitas atau KomentarPosting. Penanda tidak menerima notifikasi untuk dirinya sendiri.
     */
    public static function buatNotifikasiDitandai(PostingKomunitas|KomentarPosting $konten, iterable $daftarAnggotaDitandai): void
    {
        $diPosting = $konten instanceof PostingKomunitas;
        $posting = static::postingDari($konten);
        if (!$posting) {
            return;
        }
        $posting->loadMissing('komunitas.pengajuan:id_pengajuan_komunitas,nama_komunitas');

        $penandaUser = static::userDariPlayer($konten->id_player);
        $idUserPenanda = $penandaUser?->id_user;
        $penanda = $penandaUser?->username;
        $namaKomunitas = $posting->komunitas?->pengajuan?->nama_komunitas;

        $penerima = collect($daftarAnggotaDitandai)
            ->pluck('id_user')
            ->reject(fn ($id) => (int) $id === (int) $idUserPenanda);

        $tipe = $diPosting ? 'posting' : 'komentar';
        $id = $diPosting ? $konten->id_posting : $konten->id_komentar;

        static::kirim($penerima, self::JENIS_DITANDAI, [
            'judul' => 'Kamu ditandai',
            'pesan' => "{$penanda} menandai kamu di sebuah {$tipe} pada komunitas \"{$namaKomunitas}\".",
            'pengirim' => ['peran' => self::PENGIRIM_PLAYER, 'nama' => $penanda],
            'terkait' => static::terkaitPosting($posting, $namaKomunitas),
            'tautan' => static::tautanPosting($posting),
        ], "ditandai:{$tipe}:{$id}");
    }

    /**
     * Fase 3 PB-06 — SD Hapus Postingan/Komentar: buatNotifikasiKontenDihapus(konten, kategori_pelanggaran) — R16.04.
     * Dikirim ke penulis, selalu beserta kategori pelanggaran: alasan yang dipilih admin (hapus langsung)
     * atau kategori laporan terbanyak (tinjauan laporan, PB-08).
     */
    public static function buatNotifikasiKontenDihapus(PostingKomunitas|KomentarPosting $konten, string $kategoriPelanggaran, ?string $keteranganPelanggaran = null): void
    {
        $diPosting = $konten instanceof PostingKomunitas;
        $posting = static::postingDari($konten);
        if (!$posting) {
            return;
        }
        $posting->loadMissing('komunitas.pengajuan:id_pengajuan_komunitas,nama_komunitas');

        $idPenulis = Player::whereKey($konten->id_player)->value('id_user');
        $namaKomunitas = $posting->komunitas?->pengajuan?->nama_komunitas;
        $tipe = $diPosting ? 'posting' : 'komentar';
        $id = $diPosting ? $konten->id_posting : $konten->id_komentar;

        $pesan = ucfirst($tipe) . " kamu di komunitas \"{$namaKomunitas}\" dihapus oleh Admin Komunitas."
            . " Kategori pelanggaran: {$kategoriPelanggaran}.";
        // Keterangan kategori Lainnya (hapus langsung) ikut ditampilkan
        if ($keteranganPelanggaran !== null && $keteranganPelanggaran !== '') {
            $pesan .= " Keterangan: {$keteranganPelanggaran}";
        }

        static::kirim([$idPenulis], self::JENIS_KONTEN_DIHAPUS, [
            'judul' => ucfirst($tipe) . ' kamu dihapus',
            'pesan' => $pesan,
            'pengirim' => ['peran' => self::PENGIRIM_ADMIN_KOMUNITAS, 'nama' => $namaKomunitas],
            'terkait' => [
                'tipe' => $tipe,
                'id' => $id,
                'id_posting' => $posting->id_posting,
                'id_komunitas' => $posting->id_komunitas,
                'nama' => $namaKomunitas,
                'kategori_pelanggaran' => $kategoriPelanggaran,
                'keterangan_pelanggaran' => $keteranganPelanggaran,
            ],
            // Posting dihapus tidak bisa dibuka lagi (R14.07) → beranda komunitas; komentar dihapus → detail postingnya
            'tautan' => $diPosting ? "/komunitas/{$posting->id_komunitas}" : static::tautanPosting($posting),
        ], "konten_dihapus:{$tipe}:{$id}");
    }

    /**
     * Fase 3 PB-06 — SD Mengeluarkan Anggota: buatNotifikasiDikeluarkan(anggota) — R16.04.
     * Mengarah ke profil publik komunitas (status keanggotaan "dikeluarkan").
     */
    public static function buatNotifikasiDikeluarkan(AnggotaKomunitas $anggota): void
    {
        $idUser = Player::whereKey($anggota->id_player)->value('id_user');
        $komunitas = Komunitas::with('pengajuan:id_pengajuan_komunitas,nama_komunitas')->find($anggota->id_komunitas);
        $nama = $komunitas?->pengajuan?->nama_komunitas;

        static::kirim([$idUser], self::JENIS_DIKELUARKAN_KOMUNITAS, [
            'judul' => 'Kamu dikeluarkan dari komunitas',
            'pesan' => "Kamu dikeluarkan dari komunitas \"{$nama}\" oleh Admin Komunitas dan tidak dapat bergabung kembali.",
            'pengirim' => ['peran' => self::PENGIRIM_ADMIN_KOMUNITAS, 'nama' => $nama],
            'terkait' => ['tipe' => 'komunitas', 'id' => $anggota->id_komunitas, 'nama' => $nama],
            'tautan' => "/komunitas/{$anggota->id_komunitas}",
        ], "dikeluarkan_komunitas:anggota_komunitas:{$anggota->id_anggota_komunitas}");
    }

    /**
     * Fase 3 PB-08 — SD Tinjau Laporan / Hapus Postingan / Hapus Komentar:
     * buatNotifikasiLaporanDitindaklanjuti(daftarPelapor) — R15.07, R15.09.
     * daftarPelapor = hasil LaporanKonten::tindakLanjuti (id_user, jenis_konten, id_konten, id_komunitas).
     * Laporan yang ditolak tidak memicu notifikasi.
     */
    public static function buatNotifikasiLaporanDitindaklanjuti(iterable $daftarPelapor): void
    {
        $daftarPelapor = collect($daftarPelapor);
        $pertama = $daftarPelapor->first();
        if (!$pertama) {
            return;
        }
        
        // Fase 3 PB-11/PB-12: laporan komunitas, turnamen, atau akun yang ditindaklanjuti Admin Platform
        if (isset($pertama->jenis_objek)) {
            static::kirimLaporanObjekDitindaklanjuti($daftarPelapor, $pertama);
            return;
        }

        $nama = Komunitas::with('pengajuan:id_pengajuan_komunitas,nama_komunitas')
            ->find($pertama->id_komunitas)?->pengajuan?->nama_komunitas;
        $tipe = $pertama->jenis_konten;

        static::kirim($daftarPelapor->pluck('id_user'), self::JENIS_LAPORAN_DITINDAKLANJUTI, [
            'judul' => 'Laporan kamu ditindaklanjuti',
            'pesan' => "Laporan kamu terhadap sebuah {$tipe} di komunitas \"{$nama}\" telah ditindaklanjuti. "
                . 'Konten tersebut sudah dihapus oleh Admin Komunitas.',
            'pengirim' => ['peran' => self::PENGIRIM_ADMIN_KOMUNITAS, 'nama' => $nama],
            'terkait' => [
                'tipe' => $tipe,
                'id' => (int) $pertama->id_konten,
                'id_komunitas' => (int) $pertama->id_komunitas,
                'nama' => $nama,
            ],
            'tautan' => "/komunitas/{$pertama->id_komunitas}",
        ], "laporan_ditindaklanjuti:{$tipe}:{$pertama->id_konten}");
    }

        /**
     * Fase 3 PB-11/PB-12 — dipanggil dari buatNotifikasiLaporanDitindaklanjuti(daftarPelapor) (R15.07).
     * daftarPelapor = hasil LaporanObjek::tindakLanjuti (id_user, jenis_objek, id_objek).
     * Tingkat sanksi tidak disebutkan kepada pelapor.
     */
    protected static function kirimLaporanObjekDitindaklanjuti($daftarPelapor, object $pertama): void
    {
        $jenis = $pertama->jenis_objek;
        $idObjek = (int) $pertama->id_objek;

        // Tautan (tabel notifikasi SA): komunitas & turnamen → tanpa tautan (objek sudah dihentikan),
        // akun → profil player tersebut (route FE /player/{id_player}).
        $idPlayer = null;
        [$nama, $tautan] = match ($jenis) {
            LaporanObjek::JENIS_KOMUNITAS => [
                '"' . Komunitas::with('pengajuan:id_pengajuan_komunitas,nama_komunitas')
                    ->find($idObjek)?->pengajuan?->nama_komunitas . '"',
                null,
            ],
            LaporanObjek::JENIS_TURNAMEN => [
                '"' . Turnamen::with('pengajuan:id_pengajuan,nama_turnamen')
                    ->find($idObjek)?->pengajuan?->nama_turnamen . '"',
                null,
            ],
            default => [
                '@' . User::whereKey($idObjek)->value('username'),
                ($idPlayer = Player::where('id_user', $idObjek)->value('id_player')) ? "/player/{$idPlayer}" : null,
            ],
        };

        static::kirim($daftarPelapor->pluck('id_user'), self::JENIS_LAPORAN_DITINDAKLANJUTI, [
            'judul' => 'Laporan kamu ditindaklanjuti',
            'pesan' => "Laporan kamu terhadap {$jenis} {$nama} telah ditindaklanjuti.",
            'pengirim' => ['peran' => self::PENGIRIM_ADMIN, 'nama' => 'Admin ESPORTIFY'],
            'terkait' => ['tipe' => $jenis, 'id' => $idObjek, 'nama' => trim($nama, '"@'), 'id_player' => $idPlayer],
            'tautan' => $tautan,
        ], "laporan_objek_ditindaklanjuti:{$jenis}:{$idObjek}");
    }

    /**
     * Fase 3 PB-11/PB-12 — SD Tinjau Laporan Turnamen/Akun:
     * buatNotifikasiTurnamenDihentikan(turnamen, daftarPeserta) — R17.05, R17.11.
     * Dikirim ke seluruh peserta (anggota roster Squad yang pendaftarannya diterima),
     * berisi nama penanggung jawab dan nomor telepon penyelenggara. Tanpa pengembalian dana melalui sistem.
     * daftarPeserta = id_user peserta; jika null diambil dari roster peserta yang diterima.
     */
    public static function buatNotifikasiTurnamenDihentikan(Turnamen $turnamen, ?iterable $daftarPeserta = null): void
    {
        $turnamen->loadMissing('pengajuan:id_pengajuan,nama_turnamen,nama_penyelenggara,nomor_telepon_penyelenggara');
        $pengajuan = $turnamen->pengajuan;
        $id = $turnamen->id_turnamen;

        $kontak = $pengajuan?->nama_penyelenggara
            . ($pengajuan?->nomor_telepon_penyelenggara ? " di {$pengajuan->nomor_telepon_penyelenggara}" : '');

        static::kirim(
            // R16.06: roster Squad peserta + Squad pendaftar yang masih menunggu verifikasi
            $daftarPeserta ?? static::penerimaPesertaDanPendaftar($id),
            self::JENIS_TURNAMEN_DIHENTIKAN,
            [
                'judul' => 'Turnamen dihentikan',
                // R16.06: tanpa pengembalian dana melalui sistem → peserta menghubungi penanggung jawab
                'pesan' => "Turnamen \"{$pengajuan?->nama_turnamen}\" dihentikan. "
                    . "Hubungi penanggung jawab {$kontak} terkait biaya pendaftaran.",
                'pengirim' => ['peran' => self::PENGIRIM_ADMIN, 'nama' => 'Admin ESPORTIFY'],
                'terkait' => static::terkaitTurnamen($turnamen) + [
                    'penanggung_jawab' => $pengajuan?->nama_penyelenggara,
                    'nomor_telepon' => $pengajuan?->nomor_telepon_penyelenggara,
                ],
                'tautan' => "/turnamen/ikut/{$id}",
            ],
            "turnamen_dihentikan:turnamen:{$id}"
        );
    }

    /**
     * Fase 3 PB-12 — SD Tinjau Laporan Akun: buatNotifikasiPeringatan(id_user, alasan) — R16.05.
     * Sanksi Peringatan: notifikasi berisi alasan, tanpa tombol Ajukan Banding (Peringatan tidak dapat dibanding, R18.01).
     */
    public static function buatNotifikasiPeringatan(int $idUser, string $alasan): void
    {
        static::kirim([$idUser], self::JENIS_PERINGATAN_AKUN, [
            'judul' => 'Peringatan dari Admin Platform',
            // alasan = kategori terbanyak, atau keterangan pelanggaran jika kategori Lainnya (R17.07)
            'pesan' => "Kamu mendapat Peringatan karena {$alasan}.",
            'pengirim' => ['peran' => self::PENGIRIM_ADMIN, 'nama' => 'Admin ESPORTIFY'],
            'terkait' => ['tipe' => 'akun', 'id' => $idUser, 'nama' => null],
            'tautan' => null,
        ], 'peringatan_akun:' . $idUser . ':' . Str::uuid());
    }

    /**
     * Revisi PB-18/PB-19 — SD Tinjau Laporan Turnamen/Komunitas/Akun: buatNotifikasiFormBanding(id_user, sanksi) — R16.08.
     * "Turnamen akan dihentikan": memuat tindakan, alasan, dan batas pengajuan banding turnamen,
     * mengarah ke halaman Turnamen Kelolaan yang berisi tombol Ajukan Banding Turnamen.
     */
    public static function buatNotifikasiFormBanding(int $idUser, RiwayatSanksi $sanksi): void
    {
        $batas = $sanksi->batas_banding?->format('d-m-Y H:i');

        static::kirim([$idUser], self::JENIS_TURNAMEN_AKAN_DIHENTIKAN, [
            'judul' => 'Turnamen akan dihentikan',
            'pesan' => "Akunmu akan mendapat sanksi {$sanksi->tingkat_sanksi} karena {$sanksi->alasan}, "
                . 'dan seluruh turnamen aktif yang kamu selenggarakan akan dihentikan. '
                . "Ajukan banding turnamen sebelum {$batas}.",
            'pengirim' => ['peran' => self::PENGIRIM_ADMIN, 'nama' => 'Admin ESPORTIFY'],
            'terkait' => [
                'tipe' => 'sanksi',
                'id' => $sanksi->id_riwayat_sanksi,
                'nama' => $sanksi->tingkat_sanksi,
                'alasan' => $sanksi->alasan,
                'batas_banding' => $sanksi->batas_banding?->toDateTimeString(),
            ],
            'tautan' => '/turnamen/kelola?banding=1',
        ], "turnamen_akan_dihentikan:{$sanksi->id_riwayat_sanksi}");
    }

    /**
     * Revisi PB-18 — SD Tinjau Banding Turnamen: buatNotifikasiBandingTurnamenDiterima(id_user) — R16.08.
     * Sanksi dibatalkan dan turnamen kembali ke status sebelumnya.
     */
    public static function buatNotifikasiBandingTurnamenDiterima(int $idUser, ?int $idBandingTurnamen = null): void
    {
        static::kirim([$idUser], self::JENIS_BANDING_TURNAMEN_DITERIMA, [
            'judul' => 'Banding turnamen diterima',
            'pesan' => 'Banding turnamenmu diterima. Sanksi dibatalkan dan turnamen yang kamu selenggarakan dapat dikelola kembali.',
            'pengirim' => ['peran' => self::PENGIRIM_ADMIN, 'nama' => 'Admin ESPORTIFY'],
            'terkait' => ['tipe' => 'banding_turnamen', 'id' => $idBandingTurnamen, 'nama' => null],
            'tautan' => '/turnamen/kelola',
        ], 'banding_turnamen_diterima:' . ($idBandingTurnamen ?? Str::uuid()));
    }

    /**
     * Revisi PB-19 — SD Tinjau Laporan Komunitas: buatNotifikasiKomunitasDihentikan(komunitas, daftarAnggota) — R16.10.
     * Dikirim ke seluruh anggota komunitas, mengarah ke halaman informasi penghentian.
     */
    public static function buatNotifikasiKomunitasDihentikan(Komunitas $komunitas, iterable $daftarAnggota): void
    {
        $nama = $komunitas->nama_komunitas
            ?? $komunitas->pengajuan?->nama_komunitas
            ?? PengajuanKomunitas::whereKey($komunitas->id_pengajuan_komunitas)->value('nama_komunitas');
        $id = $komunitas->id_komunitas;

        static::kirim($daftarAnggota, self::JENIS_KOMUNITAS_DIHENTIKAN, [
            'judul' => 'Komunitas dihentikan',
            'pesan' => "Komunitas \"{$nama}\" dihentikan oleh Admin Platform karena {$komunitas->alasan_penghentian}.",
            'pengirim' => ['peran' => self::PENGIRIM_ADMIN, 'nama' => 'Admin ESPORTIFY'],
            'terkait' => ['tipe' => 'komunitas', 'id' => $id, 'nama' => $nama],
            'tautan' => "/komunitas/{$id}/penghentian",
        ], "komunitas_dihentikan:{$id}:" . $komunitas->tanggal_dihentikan?->timestamp);
    }

    /**
     * Revisi PB-19 — SD Tinjau Banding Komunitas: buatNotifikasiHasilBandingKomunitas(banding) — R16.09.
     * Dikirim ke Admin Komunitas yang mengajukan banding. Diterima → beranda komunitas;
     * Ditolak → memuat alasan penolakan, mengarah ke halaman informasi penghentian.
     */
    public static function buatNotifikasiHasilBandingKomunitas(BandingKomunitas $banding): void
    {
        $idUser = Player::whereKey($banding->id_player)->value('id_user');
        $komunitas = Komunitas::with('pengajuan:id_pengajuan_komunitas,nama_komunitas')->find($banding->id_komunitas);
        $nama = $komunitas?->pengajuan?->nama_komunitas;
        $diterima = $banding->status_banding === BandingKomunitas::STATUS_DITERIMA;

        static::kirim([$idUser], self::JENIS_HASIL_BANDING_KOMUNITAS, [
            'judul' => $diterima ? 'Banding komunitas diterima' : 'Banding komunitas ditolak',
            'pesan' => $diterima
                ? "Banding penghentian komunitas \"{$nama}\" diterima. Komunitas aktif kembali."
                : "Banding penghentian komunitas \"{$nama}\" ditolak karena {$banding->alasan_penolakan}.",
            'pengirim' => ['peran' => self::PENGIRIM_ADMIN, 'nama' => 'Admin ESPORTIFY'],
            'terkait' => [
                'tipe' => 'komunitas',
                'id' => $banding->id_komunitas,
                'nama' => $nama,
                'status_banding' => $banding->status_banding,
                'alasan_penolakan' => $diterima ? null : $banding->alasan_penolakan,
            ],
            'tautan' => $diterima ? "/komunitas/{$banding->id_komunitas}" : "/komunitas/{$banding->id_komunitas}/penghentian",
        ], "hasil_banding_komunitas:{$banding->id_banding_komunitas}");
    }

    /** Posting dari konten (memakai relasi yang sudah dimuat jika ada). */
    protected static function postingDari(PostingKomunitas|KomentarPosting $konten): ?PostingKomunitas
    {
        if ($konten instanceof PostingKomunitas) {
            return $konten;
        }

        return $konten->relationLoaded('posting') ? $konten->posting : $konten->posting()->first();
    }

    /** id_user & username dari id_player (1 query). */
    protected static function userDariPlayer(int $idPlayer): ?object
    {
        return DB::table('players')
            ->join('users', 'users.id_user', '=', 'players.id_user')
            ->where('players.id_player', $idPlayer)
            ->first(['users.id_user', 'users.username']);
    }

    protected static function terkaitPosting(PostingKomunitas $posting, ?string $namaKomunitas): array
    {
        return [
            'tipe' => 'posting',
            'id' => $posting->id_posting,
            'id_komunitas' => $posting->id_komunitas,
            'nama' => $namaKomunitas,
        ];
    }

    /** Halaman detail posting di FE. */
    protected static function tautanPosting(PostingKomunitas $posting): string
    {
        return "/komunitas/{$posting->id_komunitas}/posting/{$posting->id_posting}";
    }

    /**
     * SD: buatNotifikasiPengajuanDitolak() — R10.14 & R10.16.
     * Pengajuan ditolak otomatis karena revisi tidak dikirim sampai batas waktu.
     */
    public static function buatNotifikasiPengajuanDitolak(PengajuanTurnamen $pengajuan): void
    {
        $idPengaju = Player::whereKey($pengajuan->id_player)->value('id_user');
        if (!$idPengaju) {
            return;
        }

        static::kirim([$idPengaju], self::JENIS_PENGAJUAN_DITOLAK, [
            'judul' => 'Pengajuan turnamen ditolak otomatis',
            'pesan' => $pengajuan->alasan_admin,
            'pengirim' => ['peran' => self::PENGIRIM_SISTEM, 'nama' => 'ESPORTIFY'],
            'terkait' => static::terkaitPengajuan($pengajuan),
            'tautan' => "/turnamen/pengajuan/{$pengajuan->id_pengajuan}",
        ], "pengajuan_ditolak_otomatis:pengajuan:{$pengajuan->id_pengajuan}:" . strtotime((string) $pengajuan->revisi_diminta_pada));
    }

    /**
     * SD (Scheduler): jalankanPengecekanNotifikasiOtomatis() — R10.16, tiap menit.
     * 1. Pengajuan yang revisinya lewat batas → Ditolak + notifikasi.
     * 2. Jaring pengaman: bracket dipublikasikan & juara ditetapkan dalam 24 jam terakhir
     *    yang notifikasinya belum terkirim (notifikasi utama dibuat saat prosesnya terjadi).
     * Notifikasi yang sudah ada tidak dibuat ulang.
     */
    public static function jalankanPengecekanNotifikasiOtomatis(): array
    {
        $ditolak = app(\App\Services\BatasWaktuPengajuan::class)->perbaruiSemua();

        $kemarin = now()->subDay();

        $bracket = 0;
        $idBracket = BracketTurnamen::where('status_bracket', BracketTurnamen::STATUS_DIPUBLIKASIKAN)
            ->where('tanggal_publikasi', '>=', $kemarin)
            ->pluck('id_turnamen');
        foreach (Turnamen::whereIn('id_turnamen', $idBracket)->get() as $turnamen) {
            static::buatNotifikasiBracketDipublikasikan($turnamen, true);
            $bracket++;
        }

        $juara = 0;
        foreach (Turnamen::where('status', Turnamen::STATUS_SELESAI)->where('updated_at', '>=', $kemarin)->get() as $turnamen) {
            static::buatNotifikasiJuaraDitetapkan($turnamen);
            $juara++;
        }

        return ['pengajuan_ditolak' => $ditolak, 'bracket_dicek' => $bracket, 'juara_dicek' => $juara];
    }

    /**
     * R10.13: label Diterima/Ditolak untuk notifikasi permintaan bergabung & undangan.
     * Dihitung sekaligus untuk satu halaman daftar (maks. 2 query).
     *
     * @param  iterable<Notification>  $daftar
     * @return array<string, string|null>  [id notifikasi => 'diterima'|'ditolak'|null]
     */
    public static function statusTanggapan(iterable $daftar): array
    {
        $daftar = collect($daftar);

        $idPermintaan = $daftar->where('type', self::JENIS_PERMINTAAN_BERGABUNG)
            ->map(fn ($n) => $n->data['id_permintaan'] ?? null)->filter()->unique();
        $idUndangan = $daftar->where('type', self::JENIS_UNDANGAN_SQUAD)
            ->map(fn ($n) => $n->data['id_undangan'] ?? null)->filter()->unique();

        $statusPermintaan = $idPermintaan->isEmpty() ? collect()
            : PermintaanBergabung::whereIn('id_permintaan', $idPermintaan)->pluck('status_permintaan', 'id_permintaan');
        $statusUndangan = $idUndangan->isEmpty() ? collect()
            : UndanganSquad::whereIn('id_undangan', $idUndangan)->pluck('status_undangan', 'id_undangan');

        $hasil = [];
        foreach ($daftar as $n) {
            $status = match ($n->type) {
                self::JENIS_PERMINTAAN_BERGABUNG => $statusPermintaan[$n->data['id_permintaan'] ?? 0] ?? null,
                self::JENIS_UNDANGAN_SQUAD => $statusUndangan[$n->data['id_undangan'] ?? 0] ?? null,
                default => null,
            };
            $hasil[$n->id] = in_array($status, ['diterima', 'ditolak'], true) ? $status : null;
        }

        return $hasil;
    }
    

    // ==========================================
    // HELPER
    // ==========================================

    /**
     * Membuat notifikasi untuk banyak user sekaligus (1 query cek + 1 query insert).
     * User yang sudah pernah menerima notifikasi untuk kejadian yang sama dilewati.
     */
    protected static function kirim(iterable $idUser, string $jenis, array $data, string $kunci): int
    {
        $idUser = collect($idUser)->map(fn ($id) => (int) $id)->filter()->unique()->values();
        if ($idUser->isEmpty()) {
            return 0;
        }

        $morph = (new User())->getMorphClass();

        $sudahAda = static::where('notifiable_type', $morph)
            ->whereIn('notifiable_id', $idUser)
            ->where('data->kunci', $kunci)
            ->pluck('notifiable_id')
            ->map(fn ($id) => (int) $id);

        $baru = $idUser->diff($sudahAda);
        if ($baru->isEmpty()) {
            return 0;
        }

        $sekarang = now();
        $json = json_encode($data + ['kunci' => $kunci], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);

        static::insert($baru->map(fn ($id) => [
            'id' => (string) Str::uuid(),
            'type' => $jenis,
            'notifiable_type' => $morph,
            'notifiable_id' => $id,
            'data' => $json,
            'read_at' => null,
            'created_at' => $sekarang,
            'updated_at' => $sekarang,
        ])->all());

        return $baru->count();
    }

    /** User anggota roster semua Squad peserta (pendaftaran diterima) suatu turnamen. */
    protected static function penerimaRosterPeserta(int $idTurnamen)
    {
        return DB::table('anggota_pendaftaran_turnamen as a')
            ->join('pendaftaran_turnamen as p', 'p.id_pendaftaran', '=', 'a.id_pendaftaran')
            ->join('players as pl', 'pl.id_player', '=', 'a.id_player')
            ->where('p.id_turnamen', $idTurnamen)
            ->where('p.status_pendaftaran', 'diterima')
            ->distinct()
            ->pluck('pl.id_user');
    }

    /** R16.06: id_user roster Squad peserta (diterima) + Squad pendaftar yang belum diverifikasi (menunggu). */
    protected static function penerimaPesertaDanPendaftar(int $idTurnamen)
    {
        return DB::table('anggota_pendaftaran_turnamen as a')
            ->join('pendaftaran_turnamen as p', 'p.id_pendaftaran', '=', 'a.id_pendaftaran')
            ->join('players as pl', 'pl.id_player', '=', 'a.id_player')
            ->where('p.id_turnamen', $idTurnamen)
            ->whereIn('p.status_pendaftaran', ['diterima', 'menunggu'])
            ->distinct()
            ->pluck('pl.id_user');
    }

    protected static function pengirimPenyelenggara(Turnamen $turnamen): array
    {
        return [
            'peran' => self::PENGIRIM_PENYELENGGARA,
            'nama' => $turnamen->pengajuan?->nama_penyelenggara,
        ];
    }

    protected static function terkaitSquad(Squad $squad): array
    {
        return ['tipe' => 'squad', 'id' => $squad->id_squad, 'nama' => $squad->nama_squad];
    }

    protected static function terkaitPengajuan(PengajuanTurnamen $pengajuan): array
    {
        return ['tipe' => 'pengajuan', 'id' => $pengajuan->id_pengajuan, 'nama' => $pengajuan->nama_turnamen];
    }

    protected static function terkaitTurnamen(Turnamen $turnamen): array
    {
        return [
            'tipe' => 'turnamen',
            'id' => $turnamen->id_turnamen,
            'nama' => $turnamen->pengajuan?->nama_turnamen,
        ];
    }
}