<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;

class Game extends Model
{
    protected $table = 'games';

    protected $primaryKey = 'id_game';

    protected $fillable = [
        'id_admin',
        'avatar',
        'nama_game',
    ];

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'id_admin', 'id_admin');
    }

    public function kategoris(): BelongsToMany
    {
        return $this->belongsToMany(
            Kategori::class,
            'kategori_game',
            'id_game',
            'id_kategori',
            'id_game',
            'id_kategori'
        );
    }

    // ==========================================
    // PB-21: game yang pernah diikuti Squad (turnamen selesai)
    // ==========================================

    /** SD: getDaftarGameBySquad(id_squad) */
    public static function getDaftarGameBySquad(int $idSquad)
    {
        $turnamenTerakhir = PendaftaranTurnamen::hasilAkhirSquad($idSquad)
            ->selectRaw('pg.id_game')
            ->selectRaw('MAX(COALESCE(t.jadwal_main_baru, t.jadwal_main, pg.jadwal_main)) as jadwal_terakhir')
            ->selectRaw('MAX(t.id_turnamen) as id_turnamen_terakhir')
            ->groupBy('pg.id_game')
            ->toBase();

        return static::joinSub($turnamenTerakhir, 'tt', fn ($join) => $join->on('tt.id_game', '=', 'games.id_game'))
            ->orderByDesc('tt.jadwal_terakhir')
            ->orderByDesc('tt.id_turnamen_terakhir')
            ->get(['games.id_game', 'games.nama_game', 'games.avatar']);
    }

    /** SD: getGameById(id_game) */
    public static function getGameById(int $idGame): ?self
    {
        return static::find($idGame, ['id_game', 'nama_game', 'avatar']);
    }
}
?>