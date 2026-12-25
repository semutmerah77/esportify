<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi UAT (SD Laporkan Turnamen/Komunitas/Akun) — Player boleh melaporkan objek yang sama lagi
 * setelah laporan sebelumnya diproses (Ditolak / Ditindaklanjuti). Selama masih ada laporan
 * Menunggu / Menunggu Banding, laporan baru ditolak di aplikasi (LaporanObjek::sudahMelaporkan).
 * laporan_konten (posting/komentar) tidak diubah.
 */
return new class extends Migration
{
    public function up(): void
    {
        // Index biasa dibuat dulu: FK id_pelapor memakai index ini setelah unique dilepas (MySQL)
        if (!Schema::hasIndex('laporan_objek', 'laporan_objek_pelapor_objek_index')) {
            Schema::table('laporan_objek', function (Blueprint $table) {
                $table->index(['id_pelapor', 'jenis_objek', 'id_objek'], 'laporan_objek_pelapor_objek_index');
            });
        }
        if (Schema::hasIndex('laporan_objek', 'laporan_objek_pelapor_objek_unique')) {
            Schema::table('laporan_objek', function (Blueprint $table) {
                $table->dropUnique('laporan_objek_pelapor_objek_unique');
            });
        }
    }

    public function down(): void
    {
        Schema::table('laporan_objek', function (Blueprint $table) {
            $table->unique(['id_pelapor', 'jenis_objek', 'id_objek'], 'laporan_objek_pelapor_objek_unique');
        });
        Schema::table('laporan_objek', function (Blueprint $table) {
            $table->dropIndex('laporan_objek_pelapor_objek_index');
        });
    }
};