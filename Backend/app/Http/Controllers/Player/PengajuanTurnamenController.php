<?php

namespace App\Http\Controllers\Player;

use App\Http\Controllers\Controller;
use App\Models\PengajuanTurnamen;
use App\Models\SumberPendanaan;
use App\Services\BatasWaktuPengajuan;
use App\Services\MasaBandingService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class PengajuanTurnamenController extends Controller
{
    private const MAKS_NOMINAL = 9999999999;

    private const MAKS_SLOT = 4294967295;

    private const MAKS_TEKS = 5000;

    private const PESAN_BATAS_MAKS = [
        'total_hadiah.max' => 'Total hadiah maksimal Rp9.999.999.999.',
        'rincian.*.nominal.max' => 'Nominal rincian pendanaan maksimal Rp9.999.999.999.',
        'biaya_pendaftaran.max' => 'Biaya pendaftaran maksimal Rp9.999.999.999.',
        'slot.max' => 'Slot maksimal 4.294.967.295.',
        'deskripsi_turnamen.max' => 'Deskripsi turnamen maksimal 5.000 karakter.',
        'deskripsi_lokasi.max' => 'Deskripsi lokasi maksimal 5.000 karakter.',
        'rincian_pendanaan.max' => 'Rincian pendanaan maksimal 5.000 karakter.',
    ];

    public function __construct(private BatasWaktuPengajuan $batasWaktu)
    {
    }

    /**
     * Menampilkan semua pengajuan milik Player yang sedang login.
     */
    public function index(Request $request)
    {
        $player = $request->user()->player;

        if (!$player) {
            return response()->json([
                'success' => false,
                'message' => 'Data Player tidak ditemukan.',
            ], 404);
        }

        // Bereskan pengajuan yang batas edit/revisinya sudah lewat.
        $this->batasWaktu->perbaruiSemua();

        $pengajuan = PengajuanTurnamen::with([
            'game',
            'kota.provinsi',
            'pendanaan',
            'sumberPendanaan',
            'turnamen',
        ])
            ->where('id_player', $player->id_player)
            ->latest()
            ->get();

        $pengajuan->makeHidden(['ktp']);

        $data = $pengajuan->map(fn ($item) => array_merge(
            $item->toArray(),
            $this->batasWaktu->info($item)
        ));

        return response()->json([
            'success' => true,
            'message' => 'Daftar pengajuan turnamen berhasil diambil.',
            'data' => $data,
        ]);
    }

    /**
     * Menampilkan detail pengajuan milik Player.
     */
    public function show(Request $request, $id)
    {
        $player = $request->user()->player;

        if (!$player) {
            return response()->json([
                'success' => false,
                'message' => 'Data Player tidak ditemukan.',
            ], 404);
        }

        // Bereskan pengajuan yang batas edit/revisinya sudah lewat.
        $this->batasWaktu->perbaruiSemua();

        $pengajuan = PengajuanTurnamen::with([
            'game',
            'kota.provinsi',
            'pendanaan',
            'pembayaran',
            'sponsor',
            'rincian',
            'hadiahLainnya',
            'sumberPendanaan',
            'turnamen',
        ])
            ->where('id_player', $player->id_player)
            ->where('id_pengajuan', $id)
            ->first();

        if (!$pengajuan) {
            return response()->json([
                'success' => false,
                'message' => 'Pengajuan turnamen tidak ditemukan.',
            ], 404);
        }

        $pengajuan->makeHidden(['ktp']);

        return response()->json([
            'success' => true,
            'message' => 'Detail pengajuan turnamen berhasil diambil.',
            'data' => array_merge(
                $pengajuan->toArray(),
                $this->batasWaktu->info($pengajuan)
            ),
        ]);
    }

    public function lihatKtp(Request $request, $id)
    {
        $player = $request->user()->player;

        if (!$player) {
            return response()->json([
                'success' => false,
                'message' => 'Profil player tidak ditemukan.'
            ], 404);
        }

        $pengajuan = PengajuanTurnamen::where('id_player', $player->id_player)
            ->where('id_pengajuan', $id)
            ->first();

        if (!$pengajuan) {
            return response()->json([
                'success' => false,
                'message' => 'Pengajuan turnamen tidak ditemukan.'
            ], 404);
        }

        $path = $pengajuan->ktp;

        if (!$path || !Storage::disk('local')->exists($path)) {
            return response()->json([
                'success' => false,
                'message' => 'File KTP tidak ditemukan.'
            ], 404);
        }

        return response()->file(
            Storage::disk('local')->path($path),
            [
                'Content-Type' => Storage::disk('local')->mimeType($path),
                'Cache-Control' => 'private, no-store',
                'X-Content-Type-Options' => 'nosniff',
            ]
        );
    }

    /**
     * Membuat pengajuan turnamen baru.
     */
    public function store(Request $request)
    {
        $player = $request->user()->player;

        if (!$player) {
            return response()->json([
                'success' => false,
                'message' => 'Data Player tidak ditemukan.',
            ], 404);
        }

        // Revisi PB-19 (TSK-265, R17.15): Buat Turnamen ditutup selama masa banding turnamen
        if (app(MasaBandingService::class)->sedangMasaBanding($request->user()->id_user)) {
            return response()->json([
                'success' => false,
                'message' => MasaBandingService::PESAN_BUAT_TURNAMEN_DITUTUP,
                'kode' => 'masa_banding_turnamen',
            ], 423);
        }

        $validated = $request->validate([
            'poster' => [
                'required',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'nama_turnamen' => ['required', 'string', 'max:150'],
            'nama_penyelenggara' => ['required', 'string', 'max:150'],
            'nomor_telepon_penyelenggara' => ['required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'perwakilan_instansi' => ['nullable', 'boolean'],
            'nama_instansi' => [
                'nullable',
                'required_if:perwakilan_instansi,1',
                'string',
                'max:150',
            ],
            'nomor_instansi' => [
                'nullable',
                'required_if:perwakilan_instansi,1',
                'string',
                'regex:/^\+?[0-9\s\-]{8,20}$/',
            ],
            'id_game' => ['required', 'exists:games,id_game'],
            'tipe_turnamen' => [
                'required',
                Rule::in(['online', 'offline']),
            ],
            'id_kota' => [
                'nullable',
                'required_if:tipe_turnamen,offline',
                'integer',
                'exists:kota,id_kota',
            ],
            'deskripsi_lokasi' => ['nullable', 'string', 'max:' . self::MAKS_TEKS],
            'min_roster' => ['required', 'integer', 'min:1', 'max:10'],
            'maks_roster' => ['required', 'integer', 'min:1', 'max:10'],
            'slot' => ['required', 'integer', 'min:1', 'max:' . self::MAKS_SLOT],
            'jadwal_pendaftaran_tutup' => ['required', 'date'],
            'jadwal_main' => [
                'required',
                'date',
                'after:jadwal_pendaftaran_tutup',
            ],
            'deskripsi_turnamen' => ['required', 'string', 'max:' . self::MAKS_TEKS],
            'total_hadiah' => ['required', 'numeric', 'min:0', 'max:' . self::MAKS_NOMINAL],
            'ktp' => [
                'required',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120',
            ],
            'setuju_pertanggungjawaban' => ['required', 'accepted'],

            // Kolom lama (narasi). Tidak lagi dikirim frontend, dibiarkan opsional.
            'rincian_pendanaan' => ['nullable', 'string', 'max:' . self::MAKS_TEKS],

            'sumber_pendanaan' => ['required', 'array', 'min:1'],
            'sumber_pendanaan.*' => [
                'required',
                'distinct',
                'exists:sumber_pendanaan,id_sumber',
            ],

            'sponsor' => ['nullable', 'array', 'min:1', 'max:20'],
            'sponsor.*.nama_sponsor' => ['required', 'string', 'max:255'],
            'sponsor.*.kontak_sponsor' => ['required', 'string', 'max:255'],

            'rincian' => ['required', 'array', 'min:2', 'max:20'],
            'rincian.*.peruntukanDana' => ['required', 'string', 'max:100'],
            'rincian.*.keterangan' => ['nullable', 'string', 'max:255'],
            'rincian.*.nominal' => ['required', 'numeric', 'min:1', 'max:' . self::MAKS_NOMINAL],

            'hadiah_lainnya' => ['nullable', 'array', 'max:20'],
            'hadiah_lainnya.*.nama_hadiah' => ['required', 'string', 'max:150'],
            'hadiah_lainnya.*.keterangan' => ['nullable', 'string', 'max:255'],

            'jenis_biaya' => [
                'required',
                Rule::in(['gratis', 'berbayar']),
            ],
            'biaya_pendaftaran' => [
                'nullable',
                'required_if:jenis_biaya,berbayar',
                'numeric',
                'min:0',
                'max:' . self::MAKS_NOMINAL,
            ],
            'metode_pembayaran' => [
                'nullable',
                'required_if:jenis_biaya,berbayar',
                Rule::in(['qris', 'transfer', 'qris_transfer']),
            ],
            'qris' => [
                'nullable',
                'required_if:metode_pembayaran,qris,qris_transfer',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],
            'no_rekening' => [
                'nullable',
                'required_if:metode_pembayaran,transfer,qris_transfer',
                'string',
                'max:50',
            ],
        ], self::PESAN_BATAS_MAKS);

        $this->validateSponsorSelection(
            $validated['sumber_pendanaan'],
            $validated['sponsor'] ?? []
        );

        $this->validateSchedule(
            $validated['jadwal_pendaftaran_tutup'],
            $validated['jadwal_main']
        );

        $this->validateRoster(
            $validated['min_roster'],
            $validated['maks_roster']
        );

        // Apakah penanggung jawab mewakili instansi.
        $perwakilan = filter_var(
            $validated['perwakilan_instansi'] ?? false,
            FILTER_VALIDATE_BOOLEAN
        );

        $posterPath = null;
        $ktpPath = null;
        $qrisPath = null;

        try {
            $posterPath = $request->file('poster')
                ->store('poster-turnamen', 'public');

            // KTP disimpan pada disk local yang tidak dapat diakses publik.
            $ktpPath = $request->file('ktp')
                ->store('ktp-pengajuan', 'local');

            // Foto QRIS merupakan gambar yang diunggah oleh Player.
            if ($request->hasFile('qris')) {
                $qrisPath = $request->file('qris')
                    ->store('qris-pengajuan', 'public');
            }

            $pengajuan = DB::transaction(function () use (
                $validated,
                $player,
                $posterPath,
                $ktpPath,
                $qrisPath,
                $perwakilan
            ) {
                /*
                 * Kunci baris Player agar dua request pengajuan
                 * bersamaan tidak melewati batas kuota.
                 */
                DB::table('players')
                    ->where('id_player', $player->id_player)
                    ->lockForUpdate()
                    ->first();

                $jumlahPengajuanAktif = PengajuanTurnamen::where(
                    'id_player',
                    $player->id_player
                )
                    ->whereIn('status', [
                        'Menunggu Verifikasi',
                        'Sedang diedit',
                        'Sedang ditinjau',
                        'Revisi',
                    ])
                    ->count();

                if ($jumlahPengajuanAktif >= 3) {
                    throw ValidationException::withMessages([
                        'pengajuan' => 'Kamu sudah mencapai batas maksimal 3 pengajuan turnamen aktif.',
                    ]);
                }

                $pengajuan = PengajuanTurnamen::create([
                    'id_player' => $player->id_player,
                    'id_game' => $validated['id_game'],
                    'poster' => $posterPath,
                    'nama_turnamen' => $validated['nama_turnamen'],
                    'nama_penyelenggara' => $validated['nama_penyelenggara'],
                    'nomor_telepon_penyelenggara' => $validated['nomor_telepon_penyelenggara'],
                    'nama_instansi' => $perwakilan
                        ? $validated['nama_instansi']
                        : null,
                    'nomor_instansi' => $perwakilan
                        ? $validated['nomor_instansi']
                        : null,
                    'tipe_turnamen' => $validated['tipe_turnamen'],
                    'id_kota' => $validated['tipe_turnamen'] === 'offline'
                        ? ($validated['id_kota'] ?? null)
                        : null,
                    'deskripsi_lokasi' => $validated['tipe_turnamen'] === 'offline'
                        ? ($validated['deskripsi_lokasi'] ?? null)
                        : null,
                    'min_roster' => $validated['min_roster'],
                    'maks_roster' => $validated['maks_roster'],
                    'slot' => $validated['slot'],
                    'jadwal_pendaftaran_tutup' => $validated['jadwal_pendaftaran_tutup'],
                    'jadwal_main' => $validated['jadwal_main'],
                    'deskripsi_turnamen' => $validated['deskripsi_turnamen'],
                    'total_hadiah' => $validated['total_hadiah'],
                    'ktp' => $ktpPath,
                    'setuju_pertanggungjawaban' => true,
                    'rincian_pendanaan' => $validated['rincian_pendanaan'] ?? null,
                    'status' => 'Menunggu Verifikasi',
                ]);

                $pengajuan->sumberPendanaan()->sync(
                    $validated['sumber_pendanaan']
                );

                foreach ($validated['sponsor'] ?? [] as $sponsor) {
                    $pengajuan->sponsor()->create([
                        'nama_sponsor' => $sponsor['nama_sponsor'],
                        'kontak_sponsor' => $sponsor['kontak_sponsor'],
                    ]);
                }

                foreach ($validated['rincian'] as $r) {
                    $pengajuan->rincian()->create([
                        'peruntukanDana' => $r['peruntukanDana'],
                        'keterangan' => $r['keterangan'] ?? null,
                        'nominal' => $r['nominal'],
                    ]);
                }

                foreach ($validated['hadiah_lainnya'] ?? [] as $h) {
                    $pengajuan->hadiahLainnya()->create([
                        'nama_hadiah' => $h['nama_hadiah'],
                        'keterangan' => $h['keterangan'] ?? null,
                    ]);
                }

                $pengajuan->pendanaan()->create([
                    'jenis_biaya' => $validated['jenis_biaya'],
                    'biaya_pendaftaran' => $validated['jenis_biaya'] === 'berbayar'
                        ? $validated['biaya_pendaftaran']
                        : null,
                ]);

                if ($validated['jenis_biaya'] === 'berbayar') {
                    $pengajuan->pembayaran()->create([
                        'metode_pembayaran' => $validated['metode_pembayaran'],
                        'qris' => $qrisPath,
                        'no_rekening' => $validated['no_rekening'] ?? null,
                    ]);
                }

                return $pengajuan;
            });

            return response()->json([
                'success' => true,
                'message' => 'Pengajuan turnamen berhasil dikirim dan menunggu verifikasi.',
                'data' => $pengajuan->load([
                    'game',
                    'kota.provinsi',
                    'pendanaan',
                    'pembayaran',
                    'sponsor',
                    'rincian',
                    'hadiahLainnya',
                    'sumberPendanaan',
                ])->makeHidden(['ktp']),
            ], 201);
        } catch (\Throwable $e) {
            $this->deleteStoredFile('public', $posterPath);
            $this->deleteStoredFile('local', $ktpPath);
            $this->deleteStoredFile('public', $qrisPath);

            throw $e;
        }
    }

    /**
     * Menandai bahwa Player mulai mengedit pengajuan.
     *
     * Edit biasa: batas_edit_menit sejak pengajuan terakhir dikirim
     * (diajukan_ulang_pada jika ada, jika belum created_at).
     * Revisi: batas_revisi_menit sejak revisi_diminta_pada.
     * Nilai menit diatur di config/pengajuan.php.
     */
    public function startEdit(Request $request, $id)
    {
        $player = $request->user()->player;

        if (!$player) {
            return response()->json([
                'success' => false,
                'message' => 'Data Player tidak ditemukan.',
            ], 404);
        }

        return DB::transaction(function () use ($player, $id) {
            $pengajuan = PengajuanTurnamen::where('id_player', $player->id_player)
                ->where('id_pengajuan', $id)
                ->lockForUpdate()
                ->first();

            if (!$pengajuan) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pengajuan turnamen tidak ditemukan.',
                ], 404);
            }

            if (
                $pengajuan->status === 'Revisi'
                && empty($pengajuan->revisi_diminta_pada)
            ) {
                return response()->json([
                    'success' => false,
                    'message' => 'Waktu permintaan revisi belum tercatat. Silakan hubungi Admin.',
                ], 422);
            }

            $statusAwal = $pengajuan->status;
            $pengajuan = $this->batasWaktu->perbarui($pengajuan);
            $info = $this->batasWaktu->info($pengajuan);

            if (!$info['bisa_edit'] && !$info['bisa_revisi']) {
                $pesan = match (true) {
                    $statusAwal !== $pengajuan->status && $pengajuan->status === 'Ditolak'
                        => $this->batasWaktu->alasanTolakOtomatis(),
                    $pengajuan->status === 'Sedang ditinjau'
                        => 'Pengajuan sedang ditinjau Admin dan tidak dapat diedit.',
                    $pengajuan->status === 'Disetujui'
                        => 'Pengajuan sudah disetujui dan tidak dapat diedit.',
                    $pengajuan->status === 'Ditolak'
                        => 'Pengajuan sudah ditolak dan tidak dapat diedit.',
                    default
                        => 'Waktu untuk mengedit pengajuan sudah habis.',
                };

                return response()->json([
                    'success' => false,
                    'message' => $pesan,
                    'data' => [
                        'id_pengajuan' => $pengajuan->id_pengajuan,
                        'status' => $pengajuan->status,
                    ],
                ], 422);
            }

            if ($pengajuan->status !== 'Sedang diedit') {
                $pengajuan->status = 'Sedang diedit';
                $pengajuan->save();
            }

            return response()->json([
                'success' => true,
                'message' => $info['is_revisi']
                    ? 'Pengajuan revisi berhasil masuk ke mode edit.'
                    : 'Pengajuan berhasil masuk ke mode edit.',
                'data' => [
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'status' => $pengajuan->status,
                    'batas_waktu_edit' => $info['batas_waktu_edit'],
                    'is_revisi' => $info['is_revisi'],
                    'alasan_admin' => $pengajuan->alasan_admin,
                ],
            ]);
        });
    }

    /**
     * Membatalkan mode edit tanpa menyimpan perubahan.
     *
     * Edit biasa -> kembali ke Menunggu Verifikasi.
     * Revisi     -> kembali ke Revisi (timer revisi tetap berjalan).
     * Aman dipanggil berkali-kali.
     */
    public function cancelEdit(Request $request, $id)
    {
        $player = $request->user()->player;

        if (!$player) {
            return response()->json([
                'success' => false,
                'message' => 'Data Player tidak ditemukan.',
            ], 404);
        }

        return DB::transaction(function () use ($player, $id) {
            $pengajuan = PengajuanTurnamen::where('id_player', $player->id_player)
                ->where('id_pengajuan', $id)
                ->lockForUpdate()
                ->first();

            if (!$pengajuan) {
                return response()->json([
                    'success' => false,
                    'message' => 'Pengajuan turnamen tidak ditemukan.',
                ], 404);
            }

            $pengajuan = $this->batasWaktu->perbarui($pengajuan);

            if ($pengajuan->status === 'Sedang diedit') {
                $pengajuan->status = !empty($pengajuan->revisi_diminta_pada)
                    ? 'Revisi'
                    : 'Menunggu Verifikasi';

                $pengajuan->save();
            }

            return response()->json([
                'success' => true,
                'message' => 'Mode edit dibatalkan.',
                'data' => array_merge(
                    [
                        'id_pengajuan' => $pengajuan->id_pengajuan,
                        'status' => $pengajuan->status,
                    ],
                    $this->batasWaktu->info($pengajuan)
                ),
            ]);
        });
    }

    /**
     * Memperbarui pengajuan yang sedang diedit oleh Player.
     */
    public function update(Request $request, $id)
    {
        $player = $request->user()->player;

        if (!$player) {
            return response()->json([
                'success' => false,
                'message' => 'Data Player tidak ditemukan.',
            ], 404);
        }

        $pengajuan = PengajuanTurnamen::where('id_player', $player->id_player)
            ->where('id_pengajuan', $id)
            ->first();

        if (!$pengajuan) {
            return response()->json([
                'success' => false,
                'message' => 'Pengajuan turnamen tidak ditemukan.',
            ], 404);
        }

        if ($pengajuan->status !== 'Sedang diedit') {
            return response()->json([
                'success' => false,
                'message' => 'Pengajuan tidak sedang dalam mode edit.',
            ], 422);
        }

        // Cek batas waktu. Jika lewat:
        // revisi -> otomatis Ditolak, edit biasa -> kembali Menunggu Verifikasi.
        $pengajuan = $this->batasWaktu->perbarui($pengajuan);

        if ($pengajuan->status !== 'Sedang diedit') {
            return response()->json([
                'success' => false,
                'message' => $pengajuan->status === 'Ditolak'
                    ? $this->batasWaktu->alasanTolakOtomatis()
                    : 'Waktu untuk mengedit pengajuan sudah habis. Perubahan tidak disimpan.',
                'data' => [
                    'id_pengajuan' => $pengajuan->id_pengajuan,
                    'status' => $pengajuan->status,
                ],
            ], 422);
        }

        $isRevisi = !empty($pengajuan->revisi_diminta_pada);

        $validated = $request->validate([
            'poster' => [
                'sometimes',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],

            'nama_turnamen' => ['sometimes', 'required', 'string', 'max:150'],
            'nama_penyelenggara' => ['sometimes', 'required', 'string', 'max:150'],
            'nomor_telepon_penyelenggara' => ['sometimes', 'required', 'string', 'max:20', 'regex:/^[0-9+\-\s()]+$/'],
            'perwakilan_instansi' => ['sometimes', 'boolean'],
            'nama_instansi' => [
                'nullable',
                'required_if:perwakilan_instansi,1',
                'string',
                'max:150',
            ],
            'nomor_instansi' => [
                'nullable',
                'required_if:perwakilan_instansi,1',
                'string',
                'regex:/^\+?[0-9\s\-]{8,20}$/',
            ],
            'id_game' => ['sometimes', 'required', 'exists:games,id_game'],

            'tipe_turnamen' => [
                'sometimes',
                'required',
                Rule::in(['online', 'offline']),
            ],

            'id_kota' => ['sometimes', 'nullable', 'integer', 'exists:kota,id_kota'],
            'deskripsi_lokasi' => ['nullable', 'string', 'max:' . self::MAKS_TEKS],
            'min_roster' => ['sometimes', 'required', 'integer', 'min:1', 'max:10'],
            'maks_roster' => ['sometimes', 'required', 'integer', 'min:1', 'max:10'],
            'slot' => ['sometimes', 'required', 'integer', 'min:1', 'max:' . self::MAKS_SLOT],
            'jadwal_pendaftaran_tutup' => ['sometimes', 'required', 'date'],
            'jadwal_main' => ['sometimes', 'required', 'date'],
            'deskripsi_turnamen' => ['sometimes', 'required', 'string', 'max:' . self::MAKS_TEKS],
            'total_hadiah' => ['sometimes', 'required', 'numeric', 'min:0', 'max:' . self::MAKS_NOMINAL],

            'ktp' => [
                'sometimes',
                'file',
                'mimes:jpg,jpeg,png,pdf',
                'max:5120',
            ],

            'setuju_pertanggungjawaban' => ['sometimes', 'accepted'],

            // Kolom lama (narasi). Tidak lagi dikirim frontend, dibiarkan opsional.
            'rincian_pendanaan' => ['nullable', 'string', 'max:' . self::MAKS_TEKS],

            'sumber_pendanaan' => ['sometimes', 'required', 'array', 'min:1'],
            'sumber_pendanaan.*' => [
                'required',
                'distinct',
                'exists:sumber_pendanaan,id_sumber',
            ],

            'sponsor' => ['sometimes', 'nullable', 'array', 'max:20'],
            'sponsor.*.nama_sponsor' => [
                'required_with:sponsor',
                'string',
                'max:255',
            ],
            'sponsor.*.kontak_sponsor' => [
                'required_with:sponsor',
                'string',
                'max:255',
            ],

            'rincian' => ['sometimes', 'required', 'array', 'min:2', 'max:20'],
            'rincian.*.peruntukanDana' => [
                'required_with:rincian',
                'string',
                'max:100',
            ],
            'rincian.*.keterangan' => ['nullable', 'string', 'max:255'],
            'rincian.*.nominal' => [
                'required_with:rincian',
                'numeric',
                'min:1',
                'max:' . self::MAKS_NOMINAL,
            ],

            'hadiah_lainnya' => ['sometimes', 'nullable', 'array', 'max:20'],
            'hadiah_lainnya.*.nama_hadiah' => ['required_with:hadiah_lainnya', 'string', 'max:150'],
            'hadiah_lainnya.*.keterangan' => ['nullable', 'string', 'max:255'],

            'jenis_biaya' => [
                'sometimes',
                'required',
                Rule::in(['gratis', 'berbayar']),
            ],

            'biaya_pendaftaran' => [
                'nullable',
                'required_if:jenis_biaya,berbayar',
                'numeric',
                'min:0',
                'max:' . self::MAKS_NOMINAL,
            ],

            'metode_pembayaran' => [
                'nullable',
                'required_if:jenis_biaya,berbayar',
                Rule::in(['qris', 'transfer', 'qris_transfer']),
            ],

            'qris' => [
                'nullable',
                'image',
                'mimes:jpg,jpeg,png,webp',
                'max:5120',
            ],

            'no_rekening' => ['nullable', 'string', 'max:50'],
        ], self::PESAN_BATAS_MAKS);

        $oldPoster = $pengajuan->poster;
        $oldKtp = $pengajuan->ktp;
        $oldQris = $pengajuan->pembayaran?->qris;

        $newPoster = null;
        $newKtp = null;
        $newQris = null;

        // Ambil nilai relasi yang sudah ada jika tidak dikirim ulang.
        $pendanaanLama = $pengajuan->pendanaan;
        $pembayaranLama = $pengajuan->pembayaran;

        $jenisBiaya = $validated['jenis_biaya']
            ?? $pendanaanLama?->jenis_biaya
            ?? 'gratis';

        $metodePembayaran = $validated['metode_pembayaran']
            ?? $pembayaranLama?->metode_pembayaran;

        $sumberPendanaan = $validated['sumber_pendanaan']
            ?? $pengajuan->sumberPendanaan()
                ->pluck('sumber_pendanaan.id_sumber')
                ->toArray();

        // array_key_exists membedakan "tidak dikirim" dan "dikirim kosong".
        $sponsor = array_key_exists('sponsor', $validated)
            ? ($validated['sponsor'] ?? [])
            : $pengajuan->sponsor()
                ->get()
                ->map(fn ($item) => [
                    'nama_sponsor' => $item->nama_sponsor,
                    'kontak_sponsor' => $item->kontak_sponsor,
                ])
                ->toArray();

        $tipeTurnamen = $validated['tipe_turnamen']
            ?? $pengajuan->tipe_turnamen;

        // Turnamen offline wajib memiliki kota. Saat berpindah dari online ke offline,
        // Player harus memilih kota; untuk online, lokasi akan dikosongkan.
        if (
            $tipeTurnamen === 'offline'
            && empty($validated['id_kota'] ?? $pengajuan->id_kota)
        ) {
            throw ValidationException::withMessages([
                'id_kota' => 'Kota wajib dipilih untuk turnamen offline.',
            ]);
        }

        $this->validateSponsorSelection(
            $sumberPendanaan,
            $sponsor
        );

        $jadwalTutup = $validated['jadwal_pendaftaran_tutup']
            ?? $pengajuan->jadwal_pendaftaran_tutup;

        $jadwalMain = $validated['jadwal_main']
            ?? $pengajuan->jadwal_main;

        $this->validateSchedule($jadwalTutup, $jadwalMain);

        $minRoster = $validated['min_roster']
            ?? $pengajuan->min_roster;

        $maksRoster = $validated['maks_roster']
            ?? $pengajuan->maks_roster;

        $this->validateRoster($minRoster, $maksRoster);

        try {
            if ($request->hasFile('poster')) {
                $newPoster = $request->file('poster')
                    ->store('poster-turnamen', 'public');
            }

            if ($request->hasFile('ktp')) {
                $newKtp = $request->file('ktp')
                    ->store('ktp-pengajuan', 'local');
            }

            if ($request->hasFile('qris')) {
                $newQris = $request->file('qris')
                    ->store('qris-pengajuan', 'public');
            }

            DB::transaction(function () use (
                $validated,
                $pengajuan,
                $tipeTurnamen,
                $jenisBiaya,
                $metodePembayaran,
                $sumberPendanaan,
                $newPoster,
                $newKtp,
                $newQris,
                $isRevisi
            ) {
                $fieldPengajuan = [
                    'nama_turnamen',
                    'nama_penyelenggara',
                    'nomor_telepon_penyelenggara',
                    'id_game',
                    'min_roster',
                    'maks_roster',
                    'slot',
                    'jadwal_pendaftaran_tutup',
                    'jadwal_main',
                    'deskripsi_turnamen',
                    'total_hadiah',
                    'rincian_pendanaan',
                ];

                $dataPengajuan = [];

                foreach ($fieldPengajuan as $field) {
                    if (array_key_exists($field, $validated)) {
                        $dataPengajuan[$field] = $validated[$field];
                    }
                }

                // Perwakilan instansi: isi kalau dicentang, kosongkan kalau tidak.
                if (array_key_exists('perwakilan_instansi', $validated)) {
                    $perwakilan = filter_var(
                        $validated['perwakilan_instansi'],
                        FILTER_VALIDATE_BOOLEAN
                    );

                    $dataPengajuan['nama_instansi'] = $perwakilan
                        ? ($validated['nama_instansi'] ?? null)
                        : null;
                    $dataPengajuan['nomor_instansi'] = $perwakilan
                        ? ($validated['nomor_instansi'] ?? null)
                        : null;
                }

                if (array_key_exists('tipe_turnamen', $validated)) {
                    $dataPengajuan['tipe_turnamen'] = $tipeTurnamen;
                }

                if ($tipeTurnamen === 'offline') {
                    if (array_key_exists('id_kota', $validated)) {
                        $dataPengajuan['id_kota'] = $validated['id_kota'];
                    }

                    if (array_key_exists('deskripsi_lokasi', $validated)) {
                        $dataPengajuan['deskripsi_lokasi'] = $validated['deskripsi_lokasi'];
                    }
                } else {
                    $dataPengajuan['id_kota'] = null;
                    $dataPengajuan['deskripsi_lokasi'] = null;
                }

                if ($newPoster) {
                    $dataPengajuan['poster'] = $newPoster;
                }

                if ($newKtp) {
                    $dataPengajuan['ktp'] = $newKtp;
                }

                if (array_key_exists('setuju_pertanggungjawaban', $validated)) {
                    $dataPengajuan['setuju_pertanggungjawaban'] = true;
                }

                // Setelah berhasil diedit, pengajuan kembali ke antrean verifikasi.
                $dataPengajuan['status'] = 'Menunggu Verifikasi';

                // Jika Player berhasil mengirim ulang revisi, catat waktu pengajuan ulang.
                // Jendela edit berikutnya dihitung dari waktu ini.
                // Edit biasa TIDAK mengubah kolom ini, supaya jendela edit tidak bisa diperpanjang terus.
                if ($isRevisi) {
                    $dataPengajuan['diajukan_ulang_pada'] = now();
                }

                // Penanda waktu revisi dibersihkan setelah revisi selesai.
                $dataPengajuan['revisi_diminta_pada'] = null;

                $pengajuan->update($dataPengajuan);

                if (array_key_exists('sumber_pendanaan', $validated)) {
                    $pengajuan->sumberPendanaan()->sync($sumberPendanaan);
                }

                if (array_key_exists('sponsor', $validated)) {
                    $pengajuan->sponsor()->delete();

                    foreach ($validated['sponsor'] ?? [] as $sponsor) {
                        $pengajuan->sponsor()->create([
                            'nama_sponsor' => $sponsor['nama_sponsor'],
                            'kontak_sponsor' => $sponsor['kontak_sponsor'],
                        ]);
                    }
                }

                if (array_key_exists('rincian', $validated)) {
                    $pengajuan->rincian()->delete();

                    foreach ($validated['rincian'] as $r) {
                        $pengajuan->rincian()->create([
                            'peruntukanDana' => $r['peruntukanDana'],
                            'keterangan' => $r['keterangan'] ?? null,
                            'nominal' => $r['nominal'],
                        ]);
                    }
                }

                if (array_key_exists('hadiah_lainnya', $validated)) {
                    $pengajuan->hadiahLainnya()->delete();

                    foreach ($validated['hadiah_lainnya'] ?? [] as $h) {
                        $pengajuan->hadiahLainnya()->create([
                            'nama_hadiah' => $h['nama_hadiah'],
                            'keterangan' => $h['keterangan'] ?? null,
                        ]);
                    }
                }

                if (
                    array_key_exists('jenis_biaya', $validated)
                    || array_key_exists('biaya_pendaftaran', $validated)
                ) {
                    $pengajuan->pendanaan()->updateOrCreate(
                        ['id_pengajuan' => $pengajuan->id_pengajuan],
                        [
                            'jenis_biaya' => $jenisBiaya,
                            'biaya_pendaftaran' => $jenisBiaya === 'berbayar'
                                ? ($validated['biaya_pendaftaran']
                                    ?? $pengajuan->pendanaan?->biaya_pendaftaran)
                                : null,
                        ]
                    );
                }

                if ($jenisBiaya === 'gratis') {
                    $pengajuan->pembayaran()->delete();
                } elseif (
                    array_key_exists('metode_pembayaran', $validated)
                    || array_key_exists('no_rekening', $validated)
                    || $newQris
                    || array_key_exists('jenis_biaya', $validated)
                ) {
                    $pembayaranLama = $pengajuan->pembayaran;

                    $gunakanQris = in_array(
                        $metodePembayaran,
                        ['qris', 'qris_transfer']
                    );

                    $gunakanTransfer = in_array(
                        $metodePembayaran,
                        ['transfer', 'qris_transfer']
                    );

                    $pengajuan->pembayaran()->updateOrCreate(
                        ['id_pengajuan' => $pengajuan->id_pengajuan],
                        [
                            'metode_pembayaran' => $metodePembayaran,
                            'qris' => $gunakanQris
                                ? ($newQris ?? $pembayaranLama?->qris)
                                : null,
                            'no_rekening' => $gunakanTransfer
                                ? ($validated['no_rekening']
                                    ?? $pembayaranLama?->no_rekening)
                                : null,
                        ]
                    );
                }
            });

            // Hapus file lama hanya setelah transaksi database berhasil.
            if ($newPoster && $oldPoster) {
                $this->deleteStoredFile('public', $oldPoster);
            }

            if ($newKtp && $oldKtp) {
                $this->deleteStoredFile('local', $oldKtp);
            }

            // QRIS lama dihapus jika diganti atau metode menjadi gratis/tidak menggunakannya.
            $qrisMasihDigunakan = $jenisBiaya === 'berbayar'
                && in_array($metodePembayaran, ['qris', 'qris_transfer']);

            if ($oldQris && ($newQris || !$qrisMasihDigunakan)) {
                $this->deleteStoredFile('public', $oldQris);
            }

            return response()->json([
                'success' => true,
                'message' => 'Pengajuan berhasil diperbarui dan kembali menunggu verifikasi.',
                'data' => $pengajuan->fresh()->load([
                    'game',
                    'kota.provinsi',
                    'pendanaan',
                    'pembayaran',
                    'sponsor',
                    'rincian',
                    'hadiahLainnya',
                    'sumberPendanaan',
                    'turnamen',
                ])->makeHidden(['ktp']),
            ]);
        } catch (\Throwable $e) {
            $this->deleteStoredFile('public', $newPoster);
            $this->deleteStoredFile('local', $newKtp);
            $this->deleteStoredFile('public', $newQris);

            throw $e;
        }
    }

    /**
     * Memastikan sumber Sponsor memiliki informasi sponsor.
     */
    private function validateSponsorSelection(
        array $sumberPendanaan,
        array $sponsor
    ): void {
        $idSponsor = SumberPendanaan::where('nama_sumber', 'Sponsor')
            ->value('id_sumber');

        if (!$idSponsor) {
            return;
        }

        $memilihSponsor = in_array(
            (int) $idSponsor,
            array_map('intval', $sumberPendanaan),
            true
        );

        if ($memilihSponsor && count($sponsor) === 0) {
            throw ValidationException::withMessages([
                'sponsor' => 'Informasi minimal satu sponsor wajib diisi jika sumber pendanaan Sponsor dipilih.',
            ]);
        }

        if (!$memilihSponsor && count($sponsor) > 0) {
            throw ValidationException::withMessages([
                'sponsor' => 'Data sponsor hanya boleh diisi jika sumber pendanaan Sponsor dipilih.',
            ]);
        }
    }

    /**
     * Memastikan jadwal main setelah jadwal penutupan pendaftaran.
     */
    private function validateSchedule($jadwalTutup, $jadwalMain): void
    {
        if (strtotime($jadwalMain) <= strtotime($jadwalTutup)) {
            throw ValidationException::withMessages([
                'jadwal_main' => 'Jadwal main harus setelah jadwal penutupan pendaftaran.',
            ]);
        }
    }

    /**
     * Memastikan minimal roster tidak melebihi maksimal roster.
     */
    private function validateRoster($minRoster, $maksRoster): void
    {
        if ((int) $minRoster > (int) $maksRoster) {
            throw ValidationException::withMessages([
                'maks_roster' => 'Maksimal pemain per squad tidak boleh lebih kecil dari minimal pemain.',
            ]);
        }
    }

    /**
     * Menghapus file dari disk jika path tersedia.
     */
    private function deleteStoredFile(string $disk, ?string $path): void
    {
        if ($path && Storage::disk($disk)->exists($path)) {
            Storage::disk($disk)->delete($path);
        }
    }
}