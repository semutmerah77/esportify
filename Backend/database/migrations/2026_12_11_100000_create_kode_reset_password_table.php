<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Fase 3 PB-16 — Kode Reset Password (PDM: kode_reset_password).
 * Kode OTP disimpan dalam bentuk hash; berlaku 10 menit, sekali pakai, hangus setelah 5 kali salah (R19.06).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('kode_reset_password', function (Blueprint $table) {
            $table->id('id_kode_reset');
            $table->unsignedBigInteger('id_user');
            $table->string('kode_hash', 255);
            $table->timestamp('kedaluwarsa');
            $table->unsignedTinyInteger('jumlah_percobaan')->default(0);
            $table->enum('status', ['Aktif', 'Hangus', 'Digunakan'])->default('Aktif');
            $table->timestamps();

            $table->foreign('id_user')->references('id_user')->on('users')->cascadeOnDelete();
            $table->index(['id_user', 'status'], 'kode_reset_password_user_status_index');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('kode_reset_password');
    }
};