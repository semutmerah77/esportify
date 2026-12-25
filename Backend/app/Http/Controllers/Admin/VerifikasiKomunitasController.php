<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnggotaKomunitas;
use App\Models\Komunitas;
use App\Models\Notification;
use App\Models\PengajuanKomunitas;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Fase 3 PB-02 & PB-17 — Moderasi Pengajuan Komunitas oleh Admin Platform
 * (US33–US36, F3-US60, F3-US66; R11.05–R11.12, R16.03).
 * SD Verifikasi Pengajuan Komunitas (VerifikasiKomunitasController).
 */
class VerifikasiKomunitasController extends Controller
{
    private const PER_HALAMAN = 20;

    /**
     * GET /admin/pengajuan-komunitas?page=
     * Class Admin: lihatDaftarPengajuanKomunitas().
     * Revisi Sprint 3 (R11.05): hanya pengajuan berstatus Menunggu, diurutkan dari yang paling lama menunggu.
     * Pengajuan berstatus lain tampil di halaman Riwayat Pengajuan Komunitas (R11.12).
     */
    public function lihatDaftarPengajuanKomunitas(Request $request)
    {
        // SD: where(status_pengajuan_komunitas = 'Menunggu')->get() — ORDER BY tanggal_pengajuan ASC
        $daftarPengajuan = PengajuanKomunitas::with([
                'player.user:id_user,username',
                'komunitas:id_komunitas,id_pengajuan_komunitas',
            ])
            ->menunggu()
            ->orderBy('tanggal_pengajuan')
            ->orderBy('id_pengajuan_komunitas')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        return response()->json([
            'success' => true,
            'message' => $daftarPengajuan->total() > 0
                ? 'Daftar pengajuan komunitas berhasil diambil.'
                : 'Tidak ada pengajuan komunitas yang menunggu.',
            'data' => collect($daftarPengajuan->items())->map(fn ($p) => $this->format($p))->values(),
            'meta' => [
                'halaman' => $daftarPengajuan->currentPage(),
                'per_halaman' => $daftarPengajuan->perPage(),
                'total' => $daftarPengajuan->total(),
                'halaman_terakhir' => $daftarPengajuan->lastPage(),
                'jumlah_menunggu' => $daftarPengajuan->total(),
            ],
        ]);
    }

    /**
     * GET /admin/pengajuan-komunitas/riwayat?status=&keyword=&page=
     * Class Admin: lihatRiwayatPengajuanKomunitas(status, keyword) — PB-02 / PB-17 (F3-US66, R11.12).
     * Status Disetujui, Ditolak, Perlu Revisi; status & keyword opsional (keyword LIKE nama_komunitas, dicari di BE);
     * dipaginasi, urut tanggal_verifikasi DESC (tanggal diproses, termasuk saat Revisi diminta).
     */
    public function lihatRiwayatPengajuanKomunitas(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'status' => ['nullable', 'string', Rule::in(PengajuanKomunitas::STATUS_RIWAYAT)],
            'keyword' => ['nullable', 'string', 'max:100'],
        ], [
            'status.in' => 'Filter status hanya Disetujui, Ditolak, atau Perlu Revisi.',
            'keyword.max' => 'Kata kunci maksimal 100 karakter.',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        // Pengajuan Perlu Revisi yang batasnya sudah lewat ditolak otomatis dulu (jaring pengaman scheduler)
        PengajuanKomunitas::tolakOtomatisKedaluwarsa();

        $status = $request->query('status');
        $keyword = trim((string) $request->query('keyword', ''));
        // SD: where(status sesuai filter, nama_komunitas LIKE keyword)->paginate()
        $daftarPengajuan = PengajuanKomunitas::with([
                'player.user:id_user,username',
                'komunitas:id_komunitas,id_pengajuan_komunitas',
            ])
            ->when(
                $status,
                fn ($q) => $q->where('status_pengajuan_komunitas', $status),
                fn ($q) => $q->whereIn('status_pengajuan_komunitas', PengajuanKomunitas::STATUS_RIWAYAT)
            )
            ->when($keyword !== '', fn ($q) => $q->where('nama_komunitas', 'like', '%' . $keyword . '%'))
            // ORDER BY tanggal_verifikasi DESC (data Perlu Revisi lama tanpa tanggal_verifikasi memakai revisi_diminta_pada)
            ->orderByRaw('COALESCE(tanggal_verifikasi, revisi_diminta_pada) DESC')
            ->orderByDesc('id_pengajuan_komunitas')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        return response()->json([
            'success' => true,
            'message' => $daftarPengajuan->total() > 0
                ? 'Riwayat pengajuan komunitas berhasil diambil.'
                : 'Belum ada riwayat pengajuan komunitas.',
            'data' => collect($daftarPengajuan->items())->map(fn ($p) => $this->format($p))->values(),
            'meta' => [
                'halaman' => $daftarPengajuan->currentPage(),
                'per_halaman' => $daftarPengajuan->perPage(),
                'total' => $daftarPengajuan->total(),
                'halaman_terakhir' => $daftarPengajuan->lastPage(),
                'status' => $status,
                'keyword' => $keyword !== '' ? $keyword : null,
                // badge tab Pengajuan
                'jumlah_menunggu' => PengajuanKomunitas::hitungPengajuanKomunitasMenunggu(),
            ],
        ]);
    }

    /**
     * GET /admin/pengajuan-komunitas/{id}
     * Class Admin: lihatDetailPengajuanKomunitas(id_pengajuan_komunitas) — nama, tujuan, pengaju (US34).
     */
    public function lihatDetailPengajuanKomunitas($id)
    {
        // SD: SELECT pengajuan_komunitas beserta pengaju dan riwayat revisi
        $pengajuan = PengajuanKomunitas::with([
            'player.user:id_user,username',
            'komunitas:id_komunitas,id_pengajuan_komunitas',
            'riwayatRevisi',
        ])->find($id);
        if (!$pengajuan) {
            return $this->tidakDitemukan();
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail pengajuan komunitas berhasil diambil.',
            'data' => $this->format($pengajuan) + [
                // R11.10: label "Revisi ke-n" + alasan revisi sebelumnya; R11.12: detail riwayat mode lihat saja
                'riwayat_revisi' => $this->formatRiwayatRevisi($pengajuan),
                // Panel detail riwayat (catatan SA PB-02): alasan revisi terakhir / alasan penolakan, kosong jika Disetujui
                'alasan_revisi_terakhir' => $pengajuan->riwayatRevisi->sortByDesc('revisi_ke')->first()?->alasan_revisi,
                'alasan' => match ($pengajuan->status_pengajuan_komunitas) {
                    PengajuanKomunitas::STATUS_DITOLAK => $pengajuan->alasan_penolakan,
                    PengajuanKomunitas::STATUS_PERLU_REVISI => $pengajuan->riwayatRevisi->sortByDesc('revisi_ke')->first()?->alasan_revisi,
                    default => null,
                },
                'bisa_diproses' => $pengajuan->status_pengajuan_komunitas === PengajuanKomunitas::STATUS_MENUNGGU,
            ],
        ]);
    }

    /**
     * POST /admin/pengajuan-komunitas/{id}/setujui
     * Class Admin: setujuiPengajuanKomunitas(id_pengajuan_komunitas) — R11.07.
     * Satu transaksi: status Disetujui → buat komunitas Aktif → pengaju jadi Admin Komunitas pertama → notifikasi.
     */
    public function setujuiPengajuanKomunitas(Request $request, $id)
    {
        $admin = $request->user()->admin;
        if (!$admin) {
            return response()->json(['success' => false, 'message' => 'Profil admin tidak ditemukan.'], 403);
        }

        $hasil = DB::transaction(function () use ($id, $admin) {
            $pengajuan = PengajuanKomunitas::lockForUpdate()->find($id);
            if (!$pengajuan) {
                return null;
            }
            if ($pengajuan->status_pengajuan_komunitas !== PengajuanKomunitas::STATUS_MENUNGGU) {
                return 'Pengajuan komunitas ini sudah diproses.';
            }

            // SD: setujui(admin)
            $pengajuan->setujui($admin);

            // SD: create(pengajuan) — komunitas dipublikasikan
            $komunitas = Komunitas::create([
                'id_pengajuan_komunitas' => $pengajuan->id_pengajuan_komunitas,
                'status_komunitas' => Komunitas::STATUS_AKTIF,
                'tanggal_publikasi' => now(),
            ]);

            // SD: create(id_komunitas, id_player, role_komunitas = 'Admin') — R11.07
            AnggotaKomunitas::create([
                'id_komunitas' => $komunitas->id_komunitas,
                'id_player' => $pengajuan->id_player,
                'role_komunitas' => AnggotaKomunitas::ROLE_ADMIN,
                'status_anggota' => AnggotaKomunitas::STATUS_AKTIF,
                'tanggal_bergabung' => now(),
            ]);

            // SD: buatNotifikasiHasilPengajuanKomunitas(pengajuan) — R16.03
            Notification::buatNotifikasiHasilPengajuanKomunitas($pengajuan);

            return $pengajuan;
        });

        if ($hasil === null) {
            return $this->tidakDitemukan();
        }
        if (is_string($hasil)) {
            return response()->json(['success' => false, 'message' => $hasil], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan komunitas disetujui. Komunitas sudah dipublikasikan.',
            'data' => $this->format($hasil->fresh(['player.user', 'komunitas'])),
        ]);
    }

    /**
     * POST /admin/pengajuan-komunitas/{id}/tolak     body: { alasan_penolakan, keterangan? }
     * Class Admin: tolakPengajuanKomunitas(id_pengajuan_komunitas, alasan_penolakan) — final (R11.05, R11.06).
     * Revisi Sprint 3: alasan_penolakan berupa kategori; kategori Lainnya wajib keterangan (maks 500)
     * dan keterangan itulah yang disimpan sebagai alasan_penolakan.
     */
    #[BodyParameter('alasan_penolakan', description: 'Kategori: Melanggar aturan ESPORTIFY | Mengarah ke kegiatan ilegal | Komunitas yang sama persis sudah ada | Pengajuan spam/tidak serius | Lainnya', required: true, type: 'string', example: 'Pengajuan spam/tidak serius')]
    #[BodyParameter('keterangan', description: 'Wajib jika kategori Lainnya, maksimal 500 karakter.', type: 'string', example: 'Nama mengandung iklan')]
    public function tolakPengajuanKomunitas(Request $request, $id)
    {
        $admin = $request->user()->admin;
        if (!$admin) {
            return response()->json(['success' => false, 'message' => 'Profil admin tidak ditemukan.'], 403);
        }

        // SD: validasiAlasan(alasan_penolakan)
        [$alasan, $gagal] = $this->validasiAlasan($request, 'alasan_penolakan', PengajuanKomunitas::KATEGORI_PENOLAKAN, 'penolakan');
        if ($gagal) {
            return $gagal;
        }

        $hasil = DB::transaction(function () use ($id, $admin, $alasan) {
            $pengajuan = PengajuanKomunitas::lockForUpdate()->find($id);
            if (!$pengajuan) {
                return null;
            }
            if ($pengajuan->status_pengajuan_komunitas !== PengajuanKomunitas::STATUS_MENUNGGU) {
                return 'Pengajuan komunitas ini sudah diproses.';
            }

            // SD: tolak(admin, alasan_penolakan)
            $pengajuan->tolak($admin, $alasan);

            // SD: buatNotifikasiHasilPengajuanKomunitas(pengajuan) — R16.03
            Notification::buatNotifikasiHasilPengajuanKomunitas($pengajuan);

            return $pengajuan;
        });

        if ($hasil === null) {
            return $this->tidakDitemukan();
        }
        if (is_string($hasil)) {
            return response()->json(['success' => false, 'message' => $hasil], 422);
        }

        return response()->json([
            'success' => true,
            'message' => 'Pengajuan komunitas ditolak.',
            'data' => $this->format($hasil->fresh(['player.user'])),
        ]);
    }

    /**
     * POST /admin/pengajuan-komunitas/{id}/revisi     body: { alasan_revisi, keterangan? }
     * Revisi Sprint 3 PB-17 — Class Admin: mintaRevisiPengajuanKomunitas(id_pengajuan_komunitas, alasan_revisi)
     * (F3-US60, R11.09, R16.03). Hanya untuk pengajuan Menunggu; alasan berupa kategori, Lainnya wajib keterangan.
     */
    #[BodyParameter('alasan_revisi', description: 'Kategori: Tujuan belum jelas | Nama kurang jelas atau tidak menggambarkan komunitas | Nama tidak pantas | Komunitas serupa sudah ada | Lainnya', required: true, type: 'string', example: 'Tujuan belum jelas')]
    #[BodyParameter('keterangan', description: 'Wajib jika kategori Lainnya, maksimal 500 karakter.', type: 'string', example: 'Tambahkan game yang dimainkan')]
    public function mintaRevisiPengajuanKomunitas(Request $request, $id)
    {
        $admin = $request->user()->admin;
        if (!$admin) {
            return response()->json(['success' => false, 'message' => 'Profil admin tidak ditemukan.'], 403);
        }

        // SD: tampilkanInformasiError("Alasan revisi wajib diisi")
        [$alasan, $gagal] = $this->validasiAlasan($request, 'alasan_revisi', PengajuanKomunitas::KATEGORI_REVISI, 'revisi');
        if ($gagal) {
            return $gagal;
        }

        $hasil = DB::transaction(function () use ($id, $admin, $alasan) {
            $pengajuan = PengajuanKomunitas::lockForUpdate()->find($id);
            if (!$pengajuan) {
                return null;
            }
            if ($pengajuan->status_pengajuan_komunitas !== PengajuanKomunitas::STATUS_MENUNGGU) {
                return 'Pengajuan komunitas ini sudah diproses.';
            }

            // SD: mintaRevisi(admin, alasan_revisi) — UPDATE status + INSERT riwayat_revisi
            $pengajuan->mintaRevisi($admin, $alasan);

            // SD: buatNotifikasiHasilPengajuanKomunitas(pengajuan) — alasan revisi + batas waktu revisi
            Notification::buatNotifikasiHasilPengajuanKomunitas($pengajuan);

            return $pengajuan;
        });

        if ($hasil === null) {
            return $this->tidakDitemukan();
        }
        if (is_string($hasil)) {
            return response()->json(['success' => false, 'message' => $hasil], 422);
        }

        $hasil = $hasil->fresh(['player.user', 'riwayatRevisi']);

        return response()->json([
            'success' => true,
            'message' => 'Permintaan revisi terkirim.',
            'data' => $this->format($hasil) + ['riwayat_revisi' => $this->formatRiwayatRevisi($hasil)],
        ]);
    }

    /**
     * Validasi kategori alasan (tolak R11.06 / revisi R11.09): Lainnya wajib keterangan maks 500.
     * Mengembalikan [alasan yang disimpan, null] atau [null, respons 422].
     * Yang disimpan: nama kategori, atau isi keterangan jika kategori Lainnya.
     */
    private function validasiAlasan(Request $request, string $field, array $kategori, string $jenis): array
    {
        $validator = Validator::make($request->all(), [
            $field => ['required', 'string', Rule::in($kategori)],
            'keterangan' => [
                'nullable',
                'string',
                'max:' . PengajuanKomunitas::MAKS_KETERANGAN,
                Rule::requiredIf(fn () => $request->input($field) === PengajuanKomunitas::KATEGORI_LAINNYA),
            ],
        ], [
            "{$field}.required" => "Alasan {$jenis} wajib diisi.",
            "{$field}.in" => "Kategori alasan {$jenis} tidak valid.",
            'keterangan.required' => 'Keterangan wajib diisi untuk kategori Lainnya.',
            'keterangan.max' => 'Keterangan maksimal ' . PengajuanKomunitas::MAKS_KETERANGAN . ' karakter.',
        ]);

        if ($validator->fails()) {
            return [null, response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422)];
        }

        $alasan = $request->input($field) === PengajuanKomunitas::KATEGORI_LAINNYA
            ? trim((string) $request->input('keterangan'))
            : $request->input($field);
        if ($alasan === '') {
            return [null, response()->json([
                'success' => false,
                'message' => 'Keterangan wajib diisi untuk kategori Lainnya.',
                'errors' => ['keterangan' => ['Keterangan wajib diisi untuk kategori Lainnya.']],
            ], 422)];
        }

        return [$alasan, null];
    }

    private function formatRiwayatRevisi(PengajuanKomunitas $p): array
    {
        return $p->riwayatRevisi->map(fn ($r) => [
            'revisi_ke' => $r->revisi_ke,
            'alasan_revisi' => $r->alasan_revisi,
            'tanggal_diminta' => $r->tanggal_diminta?->toDateTimeString(),
        ])->values()->all();
    }

    private function format(PengajuanKomunitas $p): array
    {
        $avatar = $p->player?->avatar;

        return [
            'id_pengajuan_komunitas' => $p->id_pengajuan_komunitas,
            'nama_komunitas' => $p->nama_komunitas,
            'tujuan_komunitas' => $p->tujuan_komunitas,
            'status_pengajuan_komunitas' => $p->status_pengajuan_komunitas,
            'alasan_penolakan' => $p->alasan_penolakan,
            'tanggal_pengajuan' => $p->tanggal_pengajuan?->toDateTimeString(),
            'tanggal_verifikasi' => $p->tanggal_verifikasi?->toDateTimeString(),
            // Revisi Sprint 3 PB-17 (R11.10, R11.12)
            'jumlah_revisi' => (int) $p->jumlah_revisi,
            'label_revisi' => $p->jumlah_revisi > 0 ? 'Revisi ke-' . $p->jumlah_revisi : null,
            'revisi_diminta_pada' => $p->revisi_diminta_pada?->toDateTimeString(),
            'diajukan_ulang_pada' => $p->diajukan_ulang_pada?->toDateTimeString(),
            'batas_revisi' => $p->status_pengajuan_komunitas === PengajuanKomunitas::STATUS_PERLU_REVISI
                ? $p->batasRevisi()?->toDateTimeString()
                : null,
            'tanggal_keputusan' => ($p->status_pengajuan_komunitas === PengajuanKomunitas::STATUS_PERLU_REVISI
                ? $p->revisi_diminta_pada
                : $p->tanggal_verifikasi)?->toDateTimeString(),
            'pengaju' => [
                'id_player' => $p->id_player,
                'username' => $p->player?->user?->username,
                'avatar_url' => $avatar ? asset('storage/' . $avatar) : null,
            ],
            'id_komunitas' => $p->relationLoaded('komunitas') ? $p->komunitas?->id_komunitas : null,
        ];
    }

    private function tidakDitemukan()
    {
        return response()->json(['success' => false, 'message' => 'Pengajuan komunitas tidak ditemukan.'], 404);
    }
}