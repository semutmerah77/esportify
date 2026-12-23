<?php

namespace App\Support;

class PermissionSistem
{
    public const DAFTAR = [
        'lihat_dashboard',

        'lihat_data_user',
        'tambah_data_user',
        'ubah_data_user',
        'hapus_data_user',

        'kelola_role',
        'kelola_permission',
        'atur_role_user',
        'atur_permission_role',
        'atur_permission_user',

        'lihat_profil',
        'ubah_profil',
        'ubah_password',

        'lihat_data_game',
        'tambah_data_game',
        'ubah_data_game',
        'hapus_data_game',

        'lihat_data_kategori',
        'tambah_data_kategori',
        'ubah_data_kategori',
        'hapus_data_kategori',

        'lihat_detail_turnamen',
        'ajukan_turnamen',
        'lihat_pengajuan_turnamen',
        'ubah_pengajuan_turnamen',

        'lihat_semua_pengajuan_turnamen',
        'setujui_pengajuan_turnamen',
        'tolak_pengajuan_turnamen',
        'berikan_revisi_pengajuan_turnamen',
        'verifikasi_pembatalan_turnamen',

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
        'kelola_bracket',
        'lihat_bracket',
        'update_bracket',
        'kirim_hasil_pertandingan',
        'verifikasi_hasil_pertandingan',
        'kelola_pengumuman',
        'lihat_pengumuman',
        'ajukan_pembatalan_turnamen',
        'isi_data_refund_turnamen',
        'kelola_refund_turnamen',
        'perpanjang_jadwal_turnamen',
        'chat_player',
        'lihat_home_player',
        'lihat_notifikasi',

        'ajukan_komunitas',
        'lihat_komunitas_diikuti',
        'verifikasi_pengajuan_komunitas',
        'gabung_komunitas',
        'keluar_komunitas',
        'lihat_anggota_komunitas',

        'lihat_beranda_komunitas',
        'buat_posting_komunitas',
        'tulis_komentar_komunitas',
        'kelola_komunitas',
        'laporkan_konten',
        'laporkan_objek',
        'tinjau_laporan_objek',
        'tinjau_banding',
        'lihat_dashboard_admin',
    ];

    public const WAJIB_ROLE_ADMIN = [
        'kelola_role',
        'kelola_permission',
        'atur_permission_role',
    ];

    public static function bawaan(string $nama): bool
    {
        return in_array($nama, self::DAFTAR, true);
    }
}