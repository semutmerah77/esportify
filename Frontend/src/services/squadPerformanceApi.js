import { apiRequest } from "./httpClient";

const count = (v) => Number(v ?? 0);
const ratio = (v) => (v === null || v === undefined ? null : Number(v));
const squadPath = (id, rest) => `/squad/${encodeURIComponent(id)}/${rest}`;

export const formatPercent = (value) =>
  value === null || value === undefined ? "-" : `${Number(value).toFixed(1)}%`;

const mapGame = (g = {}) => ({
  id: Number(g.id_game),
  name: g.nama_game ?? "-",
  avatar: g.avatar_url ?? null,
});

const isRep = (m) =>
  m.perwakilan === true ||
  m.is_perwakilan === true ||
  String(m.peran ?? "").toLowerCase() === "perwakilan";

const mapRosterMember = (m, item) => {
  const rep = isRep(m);
  return {
    id: Number(m.id_player),
    username: m.username ?? "-",
    avatar: m.avatar_url ?? null,
    nickname: m.nickname_game ?? (rep ? (item.nickname_game ?? "") : ""),
    isRep: rep,
  };
};

const mapWinRateGame = (g = {}) => ({
  id: Number(g.id_game ?? g.game?.id_game),
  name: g.nama_game ?? g.game?.nama_game ?? "-",
  avatar: g.avatar_url ?? g.game?.avatar_url ?? null,
  totalTournaments: count(g.total_turnamen),
  totalFirst: count(g.total_juara_1),
  winRate: ratio(g.win_rate),
});

export function mapWinRateGames(value) {
  const list = Array.isArray(value)
    ? value
    : Array.isArray(value?.daftar_game)
      ? value.daftar_game
      : [];
  return list.map(mapWinRateGame);
}

export async function getSquadBadge(id) {
  const d = (await apiRequest(squadPath(id, "badge")))?.data ?? {};
  return {
    first: count(d.juara_1),
    second: count(d.juara_2),
    third: count(d.juara_3),
  };
}

export async function getSquadWinRateDetail(id) {
  const d = (await apiRequest(squadPath(id, "win-rate/detail")))?.data ?? {};
  return {
    totalTournaments: count(d.total_turnamen),
    totalWins: count(d.total_kemenangan),
    winRate: ratio(d.win_rate),
    hasData: d.ada_data === true,
    games: mapWinRateGames(d.daftar_game),
  };
}

export async function getSquadAchievements(id) {
  const res = await apiRequest(squadPath(id, "pencapaian"));
  const list = Array.isArray(res?.data) ? res.data : [];
  return list.map((a) => {
    const members = (a.anggota ?? a.roster ?? []).map((m) =>
      mapRosterMember(m, a),
    );
    members.sort((x, y) => Number(y.isRep) - Number(x.isRep));
    return {
      id: Number(a.id_turnamen),
      name: a.nama_turnamen ?? "-",
      posterUrl: a.poster_url ?? null,
      playedAt: a.jadwal_main ?? null,
      game: mapGame(a.game),
      rank: a.peringkat_akhir ?? null,
      rankLabel: a.label_peringkat ?? "Peserta",
      members,
    };
  });
}
