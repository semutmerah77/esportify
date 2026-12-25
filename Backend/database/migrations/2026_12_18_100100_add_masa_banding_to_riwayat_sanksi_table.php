<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi PB-18/PB-19 (R17.09, R17.14, R17.18) — riwayat sanksi dengan masa banding turnamen.
 * - status_sanksi + 'Menunggu Banding' (sanksi belum berlaku selama masa banding 7 hari)
 * - tanggal_mulai NULL selama Menunggu Banding (diisi saat sanksi berlaku)
 * - sumber: asal tindakan (Laporan Akun / Laporan Turnamen / Penghentian Komunitas)
 * - batas_banding: batas pengajuan banding turnamen (sekarang + 7 hari)
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('riwayat_sanksi', function (Blueprint $table) {
            $table->enum('status_sanksi', ['Menunggu Banding', 'Berlaku', 'Dibatalkan'])->default('Berlaku')->change();
            $table->timestamp('tanggal_mulai')->nullable()->change();
            $table->enum('sumber', ['Laporan Akun', 'Laporan Turnamen', 'Penghentian Komunitas'])->nullable()->after('status_sanksi');
            $table->timestamp('batas_banding')->nullable()->after('sumber');
            $table->index(['status_sanksi', 'batas_banding'], 'riwayat_sanksi_status_batas_index');
        });
    }

    public function down(): void
    {
        Schema::table('riwayat_sanksi', function (Blueprint $table) {
            $table->dropIndex('riwayat_sanksi_status_batas_index');
            $table->dropColumn(['sumber', 'batas_banding']);
            $table->enum('status_sanksi', ['Berlaku', 'Dibatalkan'])->default('Berlaku')->change();
        });
    }
};