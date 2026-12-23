import { apiRequest, ApiError } from "./httpClient";
import { mapWinRateGames } from "./squadPerformanceApi";

export const SQUAD_CAPACITY = 10;
export const SEARCH_PAGE_SIZE = 8;
export const MY_PAGE_SIZE = 5;

const FIELD_MAP = {
  nama_squad: "name",
  deskripsi: "description",
  logo_squad: "logo",
};

export function mapSquad(s) {
  return {
    id: s.kode_squad,
    squadId: s.id_squad,
    name: s.nama_squad,
    description: s.deskripsi ?? "",
    logo: s.logo_url || null,
    icon: "shield",
    tone: "blue",
    members: s.jumlah_anggota,
    capacity: s.maks_anggota,
    full: s.is_full,
    role: s.peran === "anggota" ? "member" : (s.peran ?? null),
    status: s.status_squad,
    createdAt: s.created_at,
  };
}

function toFormError(err) {
  if (err instanceof ApiError && err.status === 422) {
    const errors = {};
    Object.entries(err.fields ?? {}).forEach(([beField, msgs]) => {
      errors[FIELD_MAP[beField] ?? "form"] = Array.isArray(msgs)
        ? msgs[0]
        : String(msgs);
    });
    const e = new Error(Object.values(errors)[0] || err.message);
    e.errors = Object.keys(errors).length ? errors : { form: err.message };
    return e;
  }
  return err;
}

export async function getMySquads() {
  const res = await apiRequest("/squad-saya");
  return (res?.data ?? []).map(mapSquad);
}

export async function getMySquadsOverview() {
  const res = await apiRequest("/squad-saya");
  const meta = res?.meta ?? {};
  const items = (res?.data ?? []).map(mapSquad);
  return {
    items,
    activeCount: Number(meta.jumlah_squad_aktif ?? items.length),
    maxSquads: Number(meta.maks_squad ?? 10),
    canCreate: meta.bisa_buat_squad !== false,
  };
}

export const SQUAD_LIMIT_MESSAGE =
  "Kamu sudah tergabung di 10 Squad. Keluar dari salah satu Squad untuk membuat Squad baru.";

export async function createSquad({ name, description, logoFile }) {
  const form = new FormData();
  form.append("nama_squad", name.trim());
  form.append("deskripsi", description.trim());
  if (logoFile) form.append("logo_squad", logoFile);
  try {
    const res = await apiRequest("/squad", { method: "POST", body: form });
    return mapSquad(res.data);
  } catch (err) {
    throw toFormError(err);
  }
}

export async function searchSquads(query = "") {
  const q = String(query).trim();
  const path = q ? `/squad?q=${encodeURIComponent(q)}` : "/squad";
  const res = await apiRequest(path);
  return {
    items: (res?.data ?? []).map(mapSquad),
    message: res?.message || "",
  };
}

export async function searchPlayers(query = "") {
  const q = String(query).trim();
  if (!q) return { items: [], message: "" };
  const res = await apiRequest(`/players?q=${encodeURIComponent(q)}`);
  return {
    items: (res?.data ?? []).map((p) => ({
      id: p.id_player,
      username: p.username,
      avatar: p.avatar_url,
    })),
    message: res?.message || "",
  };
}

const roleOf = (peran) => (peran === "leader" ? "leader" : "member");

function mapDetail(d) {
  return {
    ...mapSquad(d),
    viewerRole: d.is_leader ? "leader" : d.is_anggota ? "member" : "guest",
    myRosterLocked: d.roster_terkunci_saya === true,
    pendingRequests: d.jumlah_permintaan_menunggu ?? 0,
    myRequest: d.permintaan_saya
      ? {
          id: d.permintaan_saya.id_permintaan,
          status: d.permintaan_saya.status_permintaan,
        }
      : null,
    myInvite: d.undangan_saya
      ? {
          id: d.undangan_saya.id_undangan,
          status: d.undangan_saya.status_undangan,
        }
      : null,
    members: (d.anggota ?? []).map((a) => ({
      id: a.id_anggota_squad,
      playerId: a.id_player,
      username: a.username,
      avatar: a.avatar_url || null,
      joinedAt: a.tanggal_bergabung,
      role: roleOf(a.peran),
      isMe: false,
      rosterLocked: a.roster_terkunci === true,
      rosterTournaments: (a.turnamen_roster ?? []).map((t) => ({
        id: t.id_turnamen,
        name: t.nama_turnamen,
      })),
    })),
    winrates: mapWinRateGames(
      d.statistik ??
        d.win_rate ??
        d.winrate ??
        d.win_rate_squad ??
        d.daftar_win_rate,
    ).slice(0, 3),
    badges: { tier: "", verified: "0/0", items: [] },
  };
}

export async function getSquadDetail(id) {
  let res;
  try {
    res = await apiRequest(`/squad/${encodeURIComponent(id)}`);
  } catch (err) {
    if (err instanceof ApiError && err.status === 404) return null;
    throw err;
  }
  return mapDetail(res.data);
}

export async function updateSquad(id, { name, description, logoFile } = {}) {
  const form = new FormData();
  form.append("_method", "PUT");
  if (name !== undefined) form.append("nama_squad", name.trim());
  if (description !== undefined) form.append("deskripsi", description.trim());
  if (logoFile) form.append("logo_squad", logoFile);
  try {
    const res = await apiRequest(`/squad/${encodeURIComponent(id)}`, {
      method: "POST",
      body: form,
    });
    return mapSquad(res.data);
  } catch (err) {
    throw toFormError(err);
  }
}

export async function requestJoin(id) {
  const res = await apiRequest(`/squad/${encodeURIComponent(id)}/permintaan`, {
    method: "POST",
  });
  return { message: res.message, requestId: res.data?.id_permintaan };
}

export async function getJoinRequests(id) {
  const res = await apiRequest(`/squad/${encodeURIComponent(id)}/permintaan`);
  return {
    items: (res?.data ?? []).map((r) => ({
      id: r.id_permintaan,
      playerId: r.id_player,
      username: r.username,
      avatar: r.avatar_url || null,
      createdAt: r.created_at,
    })),
    message: res?.message || "",
  };
}

export async function acceptJoinRequest(id, requestId) {
  const res = await apiRequest(
    `/squad/${encodeURIComponent(id)}/permintaan/${encodeURIComponent(requestId)}/terima`,
    { method: "POST" },
  );
  return { message: res.message };
}
export async function rejectJoinRequest(id, requestId) {
  const res = await apiRequest(
    `/squad/${encodeURIComponent(id)}/permintaan/${encodeURIComponent(requestId)}/tolak`,
    { method: "POST" },
  );
  return { message: res.message };
}

export async function invitePlayer(id, playerId) {
  const form = new FormData();
  form.append("id_player", playerId);
  const res = await apiRequest(`/squad/${encodeURIComponent(id)}/undangan`, {
    method: "POST",
    body: form,
  });
  return { message: res.message };
}

export async function getSentInvitations(id) {
  const res = await apiRequest(`/squad/${encodeURIComponent(id)}/undangan`);
  return (res?.data ?? []).map((i) => i.id_player);
}

export function isRosterLocked(err) {
  return (
    err instanceof ApiError &&
    err.status === 422 &&
    /roster terkunci/i.test(err.message || "")
  );
}

export async function leaveSquad(id) {
  const res = await apiRequest(`/squad/${encodeURIComponent(id)}/keluar`, {
    method: "POST",
  });
  return {
    message: res.message,
    status: res.data?.status_squad,
    newLeader: res.data?.leader_baru ?? null,
  };
}

export async function kickMember(id, playerId) {
  const res = await apiRequest(
    `/squad/${encodeURIComponent(id)}/anggota/${encodeURIComponent(playerId)}`,
    { method: "DELETE" },
  );
  return { message: res.message, squad: mapDetail(res.data) };
}

export async function transferLeader(id, playerId) {
  const form = new FormData();
  form.append("id_player", playerId);
  const res = await apiRequest(`/squad/${encodeURIComponent(id)}/leader`, {
    method: "POST",
    body: form,
  });
  return { message: res.message, squad: mapDetail(res.data) };
}

export async function getInvitations() {
  const res = await apiRequest("/undangan-saya");
  return (res?.data ?? []).map((i) => ({
    id: i.id_undangan,
    invitedBy: i.diundang_oleh,
    createdAt: i.created_at,
    squad: mapSquad(i.squad),
  }));
}

export async function respondInvitation(id, accept) {
  const path = `/undangan/${encodeURIComponent(id)}/${accept ? "terima" : "tolak"}`;
  try {
    const res = await apiRequest(path, { method: "POST" });
    const d = res.data ?? {};
    return {
      message: res.message,
      squad: accept
        ? { id: d.kode_squad, squadId: d.id_squad, name: d.nama_squad }
        : null,
    };
  } catch (err) {
    if (
      err instanceof ApiError &&
      (err.status === 404 || /undangan dihapus/i.test(err.message || ""))
    ) {
      err.removed = true;
    }
    throw err;
  }
}
