<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi Sprint 3 Fase 3 — PB-17 Perlu Revisi Pengajuan Komunitas (R11.05, R11.09–R11.11).
 * PDM: status ditambah 'Perlu Revisi'; kolom revisi_diminta_pada, diajukan_ulang_pada, jumlah_revisi.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('pengajuan_komunitas', function (Blueprint $table) {
            $table->enum('status_pengajuan_komunitas', ['Menunggu', 'Perlu Revisi', 'Disetujui', 'Ditolak'])
                ->default('Menunggu')
                ->change();
            $table->timestamp('revisi_diminta_pada')->nullable()->after('tanggal_verifikasi');
            $table->timestamp('diajukan_ulang_pada')->nullable()->after('revisi_diminta_pada');
            $table->unsignedTinyInteger('jumlah_revisi')->default(0)->after('diajukan_ulang_pada');

            // Penolakan otomatis berkala: status 'Perlu Revisi' + revisi_diminta_pada lewat batas (R11.11)
            $table->index(['status_pengajuan_komunitas', 'revisi_diminta_pada'], 'pengajuan_komunitas_status_revisi_index');
        });
    }

    public function down(): void
    {
        Schema::table('pengajuan_komunitas', function (Blueprint $table) {
            $table->dropIndex('pengajuan_komunitas_status_revisi_index');
            $table->dropColumn(['revisi_diminta_pada', 'diajukan_ulang_pada', 'jumlah_revisi']);
        });
        // Data 'Perlu Revisi' dikembalikan ke Menunggu sebelum enum dipersempit
        \Illuminate\Support\Facades\DB::table('pengajuan_komunitas')
            ->where('status_pengajuan_komunitas', 'Perlu Revisi')
            ->update(['status_pengajuan_komunitas' => 'Menunggu']);
        Schema::table('pengajuan_komunitas', function (Blueprint $table) {
            $table->enum('status_pengajuan_komunitas', ['Menunggu', 'Disetujui', 'Ditolak'])
                ->default('Menunggu')
                ->change();
        });
    }
};