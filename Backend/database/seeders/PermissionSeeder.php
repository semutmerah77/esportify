<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\PermissionRegistrar;

class PermissionSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        $permissions = [
            // Dashboard
            'lihat_dashboard',

            // Modul 1: Manajemen User
            'lihat_data_user',
            'tambah_data_user',
            'ubah_data_user',
            'hapus_data_user',

            // Modul 1: Manajemen Role dan Permission
            'kelola_role',
            'kelola_permission',
            'atur_role_user',
            'atur_permission_role',
            'atur_permission_user',

            // Modul 1: Profil Player
            'lihat_profil',
            'ubah_profil',
            'ubah_password',

            // Modul 2: Game
            'lihat_data_game',
            'tambah_data_game',
            'ubah_data_game',
            'hapus_data_game',

            // Modul 2: Kategori
            'lihat_data_kategori',
            'tambah_data_kategori',
            'ubah_data_kategori',
            'hapus_data_kategori',

            // Modul 2: Player dan Publikasi Turnamen
            'lihat_turnamen',
            'lihat_detail_turnamen',
            'ajukan_turnamen',
            'lihat_pengajuan_turnamen',
            'ubah_pengajuan_turnamen',
            'ajukan_ulang_turnamen',
            'ubah_turnamen',

            // Modul 2: Moderasi Pengajuan oleh Admin
            'lihat_semua_pengajuan_turnamen',
            'setujui_pengajuan_turnamen',
            'tolak_pengajuan_turnamen',
            'berikan_revisi_pengajuan_turnamen',
            // Pembatalan Turnamen (PB-25)
            'verifikasi_pembatalan_turnamen',

            // Modul 3: Squad
            'lihat_squad',
            'buat_squad',
            'ubah_squad',
            'keluar_squad',
            'keluarkan_anggota_squad',
            'cari_player',
            'ajukan_permintaan_squad',
            'kelola_permintaan_squad',
            'undang_player_squad',
            'tanggapi_undangan_squad',
            'alihkan_leader_squad',
            'daftar_turnamen',
            'lihat_pendaftaran_turnamen',
            'kelola_pendaftaran_turnamen',
            'selesaikan_turnamen',
            'kelola_bracket',
            'lihat_bracket',
            'update_bracket',
            'kirim_hasil_pertandingan',
            'verifikasi_hasil_pertandingan',
            'kelola_pengumuman',
            'lihat_pengumuman',
            'ajukan_pembatalan_turnamen',
            // Refund Turnamen (PB-26)
            'isi_data_refund_turnamen',
            'kelola_refund_turnamen',
            // Perpanjangan Jadwal (PB-24)
            'perpanjang_jadwal_turnamen',
            // Chat Player (PB-27 & PB-28)
            'chat_player',
            'lihat_home_player',
            'lihat_notifikasi',

            // Fase 3: Komunitas (PB-01 & PB-02)
            'ajukan_komunitas',
            'lihat_komunitas_diikuti',
            'verifikasi_pengajuan_komunitas',
            // Fase 3: Keanggotaan Komunitas (PB-04)
            'gabung_komunitas',
            'keluar_komunitas',
            'lihat_anggota_komunitas',

            // Fase 3 PB-05: Posting & Komentar
            'lihat_beranda_komunitas',
            'buat_posting_komunitas',
            'tulis_komentar_komunitas',
            // Fase 3 PB-06: Pengelolaan oleh Admin Komunitas
            'kelola_komunitas',
            // Fase 3 PB-08: Laporan Konten
            'laporkan_konten',
            // Fase 3 PB-10: Pelaporan Komunitas, Turnamen, dan Akun
            'laporkan_objek',
            // Fase 3 PB-11 & PB-12: Tinjau Laporan & Sanksi (Admin Platform)
            'tinjau_laporan_objek',
            // Fase 3 PB-14 & PB-15: Banding & Dashboard Admin
            'tinjau_banding',
            'lihat_dashboard_admin',
        ];

        foreach ($permissions as $permission) {
            Permission::firstOrCreate([
                'name' => $permission,
                'guard_name' => 'web',
            ]);
        }

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
