import { apiRequest } from "./httpClient";

// PB-19: Banding turnamen (masa banding 7 hari).
// Respons: { success, message, data, meta }. Tanggal dari BE sudah WIB.

export const isAbort = (e) => e?.name === "AbortError";
const lower = (v) =>
  String(v ?? "")
    .trim()
    .toLowerCase();

const mapTour = (t) => ({
  id: Number(t.id_turnamen),
  name: t.nama_turnamen ?? "-",
  status: t.status ?? "",
  prevStatus: lower(t.status_sebelumnya),
});

const mapSanction = (s = {}) => ({
  id: s.id_riwayat_sanksi ?? null,
  level: s.tingkat_sanksi ?? "",
  reason: s.alasan ?? "",
  source: s.sumber ?? "",
  deadline: s.batas_banding ?? null,
  status: s.status_sanksi ?? "",
});

// Bentuk data masa banding (GET /banding-turnamen & data.masa_banding_turnamen saat login)
export function mapAppealPeriod(d = {}) {
  const sanction = mapSanction(d.sanksi ?? {});
  const b = d.banding ?? null;
  return {
    active: d.ada_masa_banding === true,
    showPopup: d.tampilkan_popup === true,
    status: d.status_banding ?? null, // Belum Diajukan | Menunggu | Diterima | Ditolak | null
    action: d.tindakan ?? "",
    reason: d.alasan ?? sanction.reason,
    source: d.sumber ?? sanction.source,
    sanction,
    sanctionId: sanction.id ?? d.id_riwayat_sanksi ?? null,
    deadline: d.batas_banding ?? sanction.deadline,
    secondsLeft: d.sisa_detik == null ? null : Number(d.sisa_detik),
    tours: (d.turnamen_terdampak ?? []).map(mapTour),
    appeal: b
      ? {
          id: b.id_banding_turnamen ?? null,
          status: b.status_banding ?? "",
          submittedAt: b.tanggal_pengajuan ?? b.tanggal_banding ?? "",
          rejectReason: b.alasan_penolakan ?? "",
        }
      : null,
    canAppeal: d.boleh_banding === true,
    canCreate: d.boleh_buat_turnamen !== false,
    maxNote: Number(d.maks_keterangan ?? 1000),
    maxFiles: Number(d.maks_bukti ?? 3),
  };
}

// ---------- Player (penyelenggara) ----------

// GET /banding-turnamen
export async function getMyAppealPeriod({ signal } = {}) {
  const res = await apiRequest("/banding-turnamen", { signal });
  return mapAppealPeriod(res?.data ?? {});
}

// POST /banding-turnamen/{id_riwayat_sanksi} (multipart: keterangan, bukti[])
export async function submitTournamentAppeal(sanctionId, { note, files = [] }) {
  const form = new FormData();
  form.append("keterangan", note.trim());
  files.forEach((f) => form.append("bukti[]", f));
  const res = await apiRequest(
    `/banding-turnamen/${encodeURIComponent(sanctionId)}`,
    { method: "POST", body: form },
  );
  return { message: res?.message || "", data: res?.data ?? null };
}

// ---------- Pop up saat login (R17.19) ----------
// Disimpan di sessionStorage agar halaman login bisa menampilkan pop up setelah login.
const KEY = "esportify_masa_banding_turnamen";

export function saveLoginAppeal(info) {
  try {
    if (info?.tampilkan_popup === true) {
      sessionStorage.setItem(KEY, JSON.stringify({ info, at: Date.now() }));
    } else {
      sessionStorage.removeItem(KEY);
    }
  } catch {
    /* penyimpanan tidak tersedia */
  }
}

export function readLoginAppeal() {
  try {
    const raw = sessionStorage.getItem(KEY);
    if (!raw) return null;
    const { info, at } = JSON.parse(raw);
    const data = mapAppealPeriod(info);
    if (data.secondsLeft != null) {
      const passed = Math.floor((Date.now() - Number(at || 0)) / 1000);
      data.secondsLeft = Math.max(0, data.secondsLeft - passed);
    }
    return data;
  } catch {
    return null;
  }
}

export function clearLoginAppeal() {
  try {
    sessionStorage.removeItem(KEY);
  } catch {
    /* abaikan */
  }
}

// ---------- Admin Platform ----------

// GET /admin/banding-turnamen/{id}
export async function getTournamentAppealDetail(id, { signal } = {}) {
  const res = await apiRequest(
    `/admin/banding-turnamen/${encodeURIComponent(id)}`,
    { signal },
  );
  const d = res?.data ?? {};
  return {
    id: d.id_banding_turnamen ?? id,
    status: d.status_banding ?? "",
    username: d.username ?? "-",
    email: d.email ?? "",
    note: d.keterangan ?? "",
    proofs: (d.bukti ?? []).map((b, i) => ({ id: b.id ?? i, url: b.url })),
    submittedAt: d.tanggal_banding ?? "",
    rejectReason: d.alasan_penolakan ?? "",
    sanction: mapSanction(d.sanksi ?? {}),
    tours: (d.turnamen_terdampak ?? []).map(mapTour),
  };
}

// POST /admin/banding-turnamen/{id}/terima
export async function acceptTournamentAppeal(id) {
  const res = await apiRequest(
    `/admin/banding-turnamen/${encodeURIComponent(id)}/terima`,
    { method: "POST" },
  );
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    restored: (d.turnamen_dipulihkan ?? []).length,
  };
}

// POST /admin/banding-turnamen/{id}/tolak  body { alasan_penolakan }
export async function rejectTournamentAppeal(id, reason) {
  const res = await apiRequest(
    `/admin/banding-turnamen/${encodeURIComponent(id)}/tolak`,
    { method: "POST", body: { alasan_penolakan: reason.trim() } },
  );
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    stopped: (d.turnamen_dihentikan ?? []).length,
  };
}
