<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-12 — Sanksi dan Suspend Akun (R17.06, R17.11, R17.12).
 * PDM: users.status_akun ENUM('Aktif','Suspend') DEFAULT 'Aktif', users.suspend_berakhir TIMESTAMP NULL.
 * Kolom status ('aktif','nonaktif') dari Fase 1 (Kelola User) tidak diubah:
 * nonaktif = saklar manual Admin, Suspend = sanksi dari laporan.
 * suspend_berakhir NULL saat status_akun Suspend berarti Suspend Selamanya.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->enum('status_akun', ['Aktif', 'Suspend'])->default('Aktif')->after('status');
            $table->timestamp('suspend_berakhir')->nullable()->after('status_akun');
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['status_akun', 'suspend_berakhir']);
        });
    }
};