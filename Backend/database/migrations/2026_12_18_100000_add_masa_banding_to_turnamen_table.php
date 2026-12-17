<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi PB-18/PB-19 (R17.14, R17.15, R17.17) — masa banding turnamen.
 * Status 'Dalam Peninjauan': turnamen aktif milik akun yang mendapat Suspend dibekukan selama masa banding.
 * status_sebelumnya: status sebelum dibekukan, dipakai saat banding turnamen diterima (pulihkanStatus).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turnamen', function (Blueprint $table) {
            $table->enum('status', ['pendaftaran', 'berlangsung', 'selesai', 'dibatalkan', 'dihentikan', 'Dalam Peninjauan'])->change();
            $table->enum('status_sebelumnya', ['pendaftaran', 'berlangsung'])->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('turnamen', function (Blueprint $table) {
            $table->dropColumn('status_sebelumnya');
            $table->enum('status', ['pendaftaran', 'berlangsung', 'selesai', 'dibatalkan', 'dihentikan'])->change();
        });
    }
};