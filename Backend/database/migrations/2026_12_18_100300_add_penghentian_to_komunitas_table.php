<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi PB-19 (R18.08, R18.10) — informasi penghentian komunitas
 * (ditampilkan pada halaman informasi penghentian dan dipakai untuk banding komunitas).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('komunitas', function (Blueprint $table) {
            $table->string('alasan_penghentian', 500)->nullable()->after('status_komunitas');
            $table->timestamp('tanggal_dihentikan')->nullable()->after('alasan_penghentian');
        });
    }

    public function down(): void
    {
        Schema::table('komunitas', function (Blueprint $table) {
            $table->dropColumn(['alasan_penghentian', 'tanggal_dihentikan']);
        });
    }
};