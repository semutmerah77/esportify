<?php

namespace App\Http\Middleware;

use App\Models\Player;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Revisi Asprak — Status Online / Terakhir dilihat di Chat.
 * Dipasang hanya di grup route Player (auth:sanctum + role:player).
 * Pembaruan dilakukan di terminate() (setelah respons dikirim) agar tidak menambah waktu respons,
 * dan dibatasi: tidak diperbarui bila terakhir_aktif belum lewat 60 detik.
 */
class UpdateTerakhirAktif
{
    public const JEDA_DETIK = 60;

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    public function terminate(Request $request, Response $response): void
    {
        $player = $request->user()?->player;
        if (!$player) {
            return;
        }

        if ($player->terakhir_aktif && $player->terakhir_aktif->gt(now()->subSeconds(self::JEDA_DETIK))) {
            return;
        }

        Player::updateTerakhirAktif($player->id_player);
    }
}