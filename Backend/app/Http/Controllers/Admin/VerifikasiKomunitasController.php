<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\AnggotaKomunitas;
use App\Models\Komunitas;
use App\Models\Notification;
use App\Models\PengajuanKomunitas;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;

/**
 * Fase 3 PB-02 — Moderasi Pengajuan Komunitas oleh Admin Platform (US33–US36, R11.05–R11.07, R16.03).
 * SD Verifikasi Pengajuan Komunitas (VerifikasiKomunitasController).
 */
class VerifikasiKomunitasController extends Controller
{
    private const PER_HALAMAN = 20;

    /**
     * GET /admin/pengajuan-komunitas?status=&page=
     * Class Admin: lihatDaftarPengajuanKomunitas().
     * status: Menunggu | Disetujui | Ditolak (kosong = semua).
     * Urutan: Menunggu dulu (paling lama diajukan di atas), lalu yang sudah diproses (verifikasi terbaru di atas).
     */
    public function lihatDaftarPengajuanKomunitas(Request $request)
    {
        $validator = Validator::make($request->query(), [
            'status' => ['nullable', 'in:' . implode(',', [
                PengajuanKomunitas::STATUS_MENUNGGU,
                PengajuanKomunitas::STATUS_DISETUJUI,
                PengajuanKomunitas::STATUS_DITOLAK,
            ])],
        ], [
            'status.in' => 'Status harus Menunggu, Disetujui, atau Ditolak.',
        ]);
        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $status = $request->query('status');

        $daftarPengajuan = PengajuanKomunitas::with([
                'player.user:id_user,username',
                'komunitas:id_komunitas,id_pengajuan_komunitas',
            ])
            ->when($status, fn ($q) => $q->where('status_pengajuan_komunitas', $status))
            ->orderByRaw('CASE WHEN status_pengajuan_komunitas = ? THEN 0 ELSE 1 END', [PengajuanKomunitas::STATUS_MENUNGGU])
            ->orderByRaw('CASE WHEN status_pengajuan_komunitas = ? THEN tanggal_pengajuan END ASC', [PengajuanKomunitas::STATUS_MENUNGGU])
            ->orderByRaw('CASE WHEN status_pengajuan_komunitas = ? THEN id_pengajuan_komunitas END ASC', [PengajuanKomunitas::STATUS_MENUNGGU])
            ->orderByDesc('tanggal_verifikasi')
            ->orderByDesc('id_pengajuan_komunitas')
            ->paginate(self::PER_HALAMAN)
            ->withQueryString();

        // Jumlah per status untuk badge/tab (1 query)
        $jumlah = PengajuanKomunitas::query()
            ->selectRaw('status_pengajuan_komunitas, COUNT(*) as total')
            ->groupBy('status_pengajuan_komunitas')
            ->pluck('total', 'status_pengajuan_komunitas');

        return response()->json([
            'success' => true,
            'message' => $daftarPengajuan->total() > 0
                ? 'Daftar pengajuan komunitas berhasil diambil.'
                : match ($status) {
                    PengajuanKomunitas::STATUS_MENUNGGU => 'Tidak ada pengajuan komunitas yang menunggu.',
                    null => 'Belum ada pengajuan komunitas.',
                    default => 'Tidak ada pengajuan komunitas dengan status ' . $status . '.',
                },
            'data' => collect($daftarPengajuan->items())->map(fn ($p) => $this->format($p))->values(),
            'meta' => [
                'halaman' => $daftarPengajuan->currentPage(),
                'per_halaman' => $daftarPengajuan->perPage(),
                'total' => $daftarPengajuan->total(),
                'halaman_terakhir' => $daftarPengajuan->lastPage(),
                'jumlah_menunggu' => (int) ($jumlah[PengajuanKomunitas::STATUS_MENUNGGU] ?? 0),
                'jumlah_disetujui' => (int) ($jumlah[PengajuanKomunitas::STATUS_DISETUJUI] ?? 0),
                'jumlah_ditolak' => (int) ($jumlah[PengajuanKomunitas::STATUS_DITOLAK] ?? 0),
            ],
        ]);
    }

    /**
     * GET /admin/pengajuan-komunitas/{id}
     * Class Admin: lihatDetailPengajuanKomunitas(id_pengajuan_komunitas) — nama, tujuan, pengaju (US34).
     */
    public function lihatDetailPengajuanKomunitas($id)
    {
        $pengajuan = PengajuanKomunitas::with([
            'player.user:id_user,username',
            'komunitas:id_komunitas,id_pengajuan_komunitas',
        ])->find($id);
        if (!$pengajuan) {
            return $this->tidakDitemukan();
        }

        return response()->json([
            'success' => true,
            'message' => 'Detail pengajuan komunitas berhasil diambil.',
            'data' => $this->format($pengajuan),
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
     * POST /admin/pengajuan-komunitas/{id}/tolak
     * Class Admin: tolakPengajuanKomunitas(id_pengajuan_komunitas, alasan_penolakan) — alasan wajib (R11.05).
     */
    public function tolakPengajuanKomunitas(Request $request, $id)
    {
        $admin = $request->user()->admin;
        if (!$admin) {
            return response()->json(['success' => false, 'message' => 'Profil admin tidak ditemukan.'], 403);
        }

        // SD: validasiAlasan(alasan_penolakan)
        $validator = Validator::make($request->all(), [
            'alasan_penolakan' => ['required', 'string', 'max:1000'],
        ], [
            'alasan_penolakan.required' => 'Alasan penolakan wajib diisi.',
            'alasan_penolakan.max' => 'Alasan penolakan maksimal 1000 karakter.',
        ]);

        if ($validator->fails()) {
            return response()->json([
                'success' => false,
                'message' => $validator->errors()->first(),
                'errors' => $validator->errors(),
            ], 422);
        }

        $alasan = trim((string) $request->input('alasan_penolakan'));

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