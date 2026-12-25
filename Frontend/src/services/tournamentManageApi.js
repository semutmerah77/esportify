import { apiRequest } from "./httpClient";

const rowsOf = (res) => (Array.isArray(res?.data) ? res.data : []);
const num = (v) =>
  v === null || v === undefined || v === "" ? null : Number(v);

export function mapStopInfo(s) {
  if (!s) return null;
  return {
    reason: s.alasan_penghentian ?? "",
    stoppedAt: s.tanggal_dihentikan ?? "",
    contactName: s.nama_penanggung_jawab ?? "",
    contactPhone: s.nomor_telepon ?? "",
  };
}

export function mapRow(r) {
  return {
    id: Number(r.id_pendaftaran),
    status: String(r.status_pendaftaran ?? "").toLowerCase(),
    registeredAt: r.tanggal_daftar ?? "",
    verifiedAt: r.tanggal_verifikasi ?? "",
    reason: r.alasan_penolakan ?? "",
    hasProof: Boolean(r.ada_bukti_pembayaran),
    memberCount: Number(r.jumlah_anggota ?? 0),
    squad: {
      id: num(r.squad?.id_squad),
      code: r.squad?.kode_squad ?? "",
      name: r.squad?.nama_squad ?? "-",
      logo: r.squad?.logo_url ?? "",
    },
    rep: {
      id: num(r.perwakilan?.id_player),
      username: r.perwakilan?.username ?? "-",
      avatar: r.perwakilan?.avatar_url ?? "",
    },
    gameNickname: r.nickname_game ?? "",
    gameUid: r.uid_game ?? "",
  };
}

function mapDetail(d) {
  return {
    ...mapRow(d),
    rosterStatus: String(d.status_roster ?? "").toLowerCase(),
    canVerify: d.bisa_diverifikasi === true,
    feeType: String(d.turnamen?.jenis_biaya ?? "").toLowerCase(),
    members: (d.anggota ?? []).map((m) => ({
      id: num(m.id_player),
      username: m.username ?? "-",
      avatar: m.avatar_url ?? "",
      role: String(m.peran ?? "").toLowerCase(),
    })),
    proofUrl: d.bukti_pembayaran_url ?? null,
    gameNickname: d.nickname_game ?? "",
    gameUid: d.uid_game ?? "",
  };
}

export async function getManageHeader(id) {
  const res = await apiRequest(`/turnamen/${id}`);
  const t = res?.data ?? res;
  const p = t.pengajuan ?? {};
  return {
    id: Number(t.id_turnamen ?? id),
    name: p.nama_turnamen ?? "-",
    game: p.game?.nama_game ?? "-",
    status: String(t.status ?? "")
      .trim()
      .toLowerCase(),
    closed: t.pendaftaran_ditutup === true,
    delayed: t.persiapan_tertunda === true,
    delayReason: t.alasan_tertunda ?? "",
    closeDate: p.jadwal_pendaftaran_tutup ?? "",
    matchDate: p.jadwal_main ?? "",
    type: String(p.tipe_turnamen ?? "").toLowerCase(),
    city: p.kota?.nama_kota ?? "",
    province: p.kota?.provinsi?.nama_provinsi ?? "",
    slot: p.slot ?? null,
    filled: num(p.slot_terisi),
    feeType: String(p.pendanaan?.jenis_biaya ?? "").toLowerCase(),
    stopInfo: mapStopInfo(t.informasi_penghentian),
  };
}

export async function getRegistrations(id, { status = "", q = "" } = {}) {
  const params = new URLSearchParams();
  if (status) params.set("status", status);
  if (q.trim()) params.set("q", q.trim());
  const qs = params.toString();
  const res = await apiRequest(
    `/turnamen-kelolaan/${id}/pendaftaran${qs ? `?${qs}` : ""}`,
  );
  const meta = res?.meta ?? {};
  return {
    items: rowsOf(res).map(mapRow),
    message: res?.message ?? "",
    meta: {
      slot: num(meta.slot),
      filled: num(meta.slot_terisi),
      waiting: Number(meta.jumlah?.menunggu ?? 0),
      accepted: Number(meta.jumlah?.diterima ?? 0),
      rejected: Number(meta.jumlah?.ditolak ?? 0),
    },
  };
}

export async function getRegistrationReview(id, regId) {
  const res = await apiRequest(`/turnamen-kelolaan/${id}/pendaftaran/${regId}`);
  return mapDetail(res?.data ?? res);
}

export async function getProofFile(url) {
  const token = sessionStorage.getItem("esportify_token");
  const res = await fetch(url, {
    headers: {
      Authorization: `Bearer ${token}`,
      Accept: "application/json, */*",
    },
  });
  if (!res.ok) {
    let message = "Bukti pembayaran tidak dapat dimuat.";
    try {
      message = (await res.json())?.message || message;
    } catch {
      message = "Bukti pembayaran tidak dapat dimuat.";
    }
    throw new Error(message);
  }
  const blob = await res.blob();
  return { url: URL.createObjectURL(blob), type: blob.type, size: blob.size };
}

export async function acceptRegistration(id, regId) {
  const res = await apiRequest(
    `/turnamen-kelolaan/${id}/pendaftaran/${regId}/terima`,
    {
      method: "POST",
    },
  );
  return {
    message: res?.message ?? "Pendaftaran diterima.",
    item: mapDetail(res?.data ?? {}),
  };
}

export async function rejectRegistration(id, regId, reason) {
  const form = new FormData();
  form.append("alasan_penolakan", reason);
  const res = await apiRequest(
    `/turnamen-kelolaan/${id}/pendaftaran/${regId}/tolak`,
    {
      method: "POST",
      body: form,
    },
  );
  return {
    message: res?.message ?? "Pendaftaran ditolak.",
    item: mapDetail(res?.data ?? {}),
  };
}

export async function getParticipants(id) {
  const res = await apiRequest(`/turnamen-kelolaan/${id}/peserta`);
  return {
    items: rowsOf(res).map(mapRow),
    message: res?.message ?? "",
    meta: {
      count: Number(res?.meta?.jumlah_peserta ?? 0),
      slot: num(res?.meta?.slot),
    },
  };
}

export async function getParticipantDetail(id, regId) {
  const res = await apiRequest(`/turnamen-kelolaan/${id}/peserta/${regId}`);
  return mapDetail(res?.data ?? res);
}

export async function finishTournament(id) {
  const res = await apiRequest(`/turnamen-kelolaan/${id}/selesaikan`, {
    method: "POST",
  });
  const d = res?.data ?? {};
  return {
    message: res?.message ?? "Turnamen berhasil diselesaikan.",
    status: String(d.status ?? "selesai").toLowerCase(),
  };
}

export async function getRegistrationMeta(id) {
  try {
    const res = await apiRequest(
      `/turnamen-kelolaan/${id}/pendaftaran?status=menunggu`,
    );
    const m = res?.meta ?? {};
    return {
      filled: num(m.slot_terisi),
      waiting: Number(m.jumlah?.menunggu ?? 0),
    };
  } catch {
    return null;
  }
}

export async function isSquadRosterLocked(squadId) {
  const res = await apiRequest(`/squad/${squadId}/pendaftaran-turnamen`);
  return rowsOf(res).some((r) => {
    const st = String(r.status_pendaftaran ?? r.status ?? "").toLowerCase();
    const ts = String(
      r.turnamen?.status ?? r.status_turnamen ?? "",
    ).toLowerCase();
    return (st === "menunggu" || st === "diterima") && ts !== "selesai";
  });
}
