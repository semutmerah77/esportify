<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Revisi UAT — informasi penghentian turnamen (halaman suspend penyelenggara & Turnamen Saya peserta).
 * Tipe disamakan dengan komunitas. Diisi setiap turnamen diubah ke 'dihentikan'
 * (alasan = alasan sanksi penyelenggara, tanggal = waktu penghentian).
 * Turnamen yang sudah dihentikan sebelumnya diisi dari riwayat_sanksi penyelenggara.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('turnamen', function (Blueprint $table) {
            $table->string('alasan_penghentian', 500)->nullable()->after('status_sebelumnya');
            $table->timestamp('tanggal_dihentikan')->nullable()->after('alasan_penghentian');
        });

        // Data lama: turnamen 'dihentikan' → sanksi Suspend penyelenggara yang paling dekat (≤ waktu dihentikan)
        $daftar = DB::table('turnamen as t')
            ->join('penyelenggara as p', 'p.id_penyelenggara', '=', 't.id_penyelenggara')
            ->join('players as pl', 'pl.id_player', '=', 'p.id_player')
            ->where('t.status', 'dihentikan')
            ->get(['t.id_turnamen', 't.updated_at', 'pl.id_user']);

        foreach ($daftar as $t) {
            $sanksi = DB::table('riwayat_sanksi')
                ->where('id_user', $t->id_user)
                ->where('tingkat_sanksi', 'like', 'Suspend%')
                ->where('status_sanksi', 'Berlaku')
                ->orderByRaw('CASE WHEN COALESCE(tanggal_mulai, created_at) <= ? THEN 0 ELSE 1 END', [$t->updated_at])
                ->orderByDesc(DB::raw('COALESCE(tanggal_mulai, created_at)'))
                ->first(['alasan', 'tanggal_mulai', 'created_at']);

            DB::table('turnamen')->where('id_turnamen', $t->id_turnamen)->update([
                'alasan_penghentian' => mb_substr($sanksi->alasan ?? 'Dihentikan oleh Admin Platform.', 0, 500),
                'tanggal_dihentikan' => $sanksi->tanggal_mulai ?? $t->updated_at,
            ]);
        }
    }

    public function down(): void
    {
        Schema::table('turnamen', function (Blueprint $table) {
            $table->dropColumn(['alasan_penghentian', 'tanggal_dihentikan']);
        });
    }
};