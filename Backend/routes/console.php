<?php

use Illuminate\Foundation\Inspiring;
use App\Services\BracketService;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// ==========================================
// MODUL 4: PROSES OTOMATIS BRACKET (keputusan SA/TL Sprint 2)
// - Bracket draft disesuaikan dengan peserta diterima.
// - Grace period 1 jam (mulai saat jadwal_main tiba, atau saat
//   verifikasi terakhir kalau lewat jadwal_main) → publikasi otomatis.
// - Bracket dipublikasikan & jadwal_main tiba → status "berlangsung".
// Lokal: php artisan schedule:work
// ==========================================

Artisan::command('turnamen:mulai', function (BracketService $bracket) {
    $hasil = $bracket->prosesSemuaTurnamen();
    $this->info("Dipublikasikan otomatis: {$hasil['dipublikasikan']} | Berlangsung: {$hasil['berlangsung']}");
})->purpose('Publikasi bracket otomatis dan memulai turnamen');

Schedule::command('turnamen:mulai')->everyMinute()->withoutOverlapping();


// ==========================================
// PB-21: PENETAPAN HASIL AKHIR TURNAMEN
// Masa koreksi Turnamen::MASA_KOREKSI_MENIT (5 menit) sejak hasil final & perebutan Juara 3 lengkap
// (waktu_mulai_koreksi). Setelah lewat → turnamen selesai: juara permanen,
// bracket terkunci, roster pemain dibuka.
// Lokal: php artisan schedule:work
// ==========================================

Artisan::command('turnamen:tetapkan-hasil', function (BracketService $bracket) {
    $jumlah = $bracket->prosesHasilAkhirSemuaTurnamen();
    $this->info("Turnamen selesai: {$jumlah}");
})->purpose('Menetapkan hasil akhir turnamen setelah masa koreksi berakhir');

Schedule::command('turnamen:tetapkan-hasil')->everyMinute()->withoutOverlapping();

// ==========================================
// PB-27/28 (R8.06): pesan chat disimpan 6 bulan, lebih dari itu dihapus otomatis.
// ==========================================

Artisan::command('chat:hapus-pesan-lama', function () {
    $jumlah = \App\Models\Pesan::hapusPesanLama();
    $this->info("Pesan dihapus: {$jumlah}");
})->purpose('Menghapus pesan chat yang lebih dari 6 bulan (R8.06)');

Schedule::command('chat:hapus-pesan-lama')->dailyAt('02:00')->withoutOverlapping();


// ==========================================
// PB-30 (R10.04): notifikasi disimpan 30 hari, lebih dari itu dihapus otomatis.
// ==========================================

Artisan::command('notifikasi:hapus-kedaluwarsa', function () {
    $jumlah = \App\Models\Notification::hapusNotifikasiKedaluwarsa();
    $this->info("Notifikasi dihapus: {$jumlah}");
})->purpose('Menghapus notifikasi yang lebih dari 30 hari (R10.04)');

Schedule::command('notifikasi:hapus-kedaluwarsa')->dailyAt('02:30')->withoutOverlapping();


// ==========================================
// PB-31 (R10.16): notifikasi otomatis — pengajuan ditolak otomatis (revisi lewat batas),
// jaring pengaman bracket dipublikasikan & juara ditetapkan. Setiap kejadian hanya 1x per penerima.
// ==========================================

Artisan::command('notifikasi:cek-otomatis', function () {
    $hasil = \App\Models\Notification::jalankanPengecekanNotifikasiOtomatis();
    $this->info("Pengajuan ditolak otomatis: {$hasil['pengajuan_ditolak']} | bracket dicek: {$hasil['bracket_dicek']} | juara dicek: {$hasil['juara_dicek']}");
})->purpose('Membuat notifikasi otomatis yang dipicu sistem (R10.16)');

Schedule::command('notifikasi:cek-otomatis')->everyMinute()->withoutOverlapping();

// ==========================================
// Revisi Sprint 3 PB-17 (R11.11): pengajuan komunitas berstatus Perlu Revisi yang tidak dikirim ulang
// sampai batas revisi (asli 30 hari, config pengajuan_komunitas.batas_revisi_menit) otomatis Ditolak
// dengan alasan "Batas waktu revisi terlewati" + notifikasi ke pengaju.
// ==========================================

Artisan::command('komunitas:tolak-revisi-kedaluwarsa', function () {
    $jumlah = \App\Models\PengajuanKomunitas::tolakOtomatisKedaluwarsa();
    $this->info("Pengajuan komunitas ditolak otomatis: {$jumlah}");
})->purpose('Menolak otomatis pengajuan komunitas Perlu Revisi yang melewati batas revisi');

Schedule::command('komunitas:tolak-revisi-kedaluwarsa')->everyMinute()->withoutOverlapping();

// ==========================================
// Revisi PB-18/PB-19 (R17.18): sanksi Menunggu Banding yang batas bandingnya terlewati (asli 7 hari,
// config banding.masa_banding_menit) tanpa banding turnamen → sanksi berlaku otomatis: akun disuspend,
// turnamen Dalam Peninjauan dihentikan, laporan ditindaklanjuti, notifikasi pelapor & peserta.
// ==========================================

Artisan::command('sanksi:berlakukan-kedaluwarsa', function (\App\Services\MasaBandingService $masaBanding) {
    $jumlah = $masaBanding->berlakukanSanksiKedaluwarsa();
    $this->info("Sanksi masa banding diberlakukan: {$jumlah}");
})->purpose('Memberlakukan sanksi yang masa banding turnamennya terlewati tanpa banding (R17.18)');

Schedule::command('sanksi:berlakukan-kedaluwarsa')->everyMinute()->withoutOverlapping();