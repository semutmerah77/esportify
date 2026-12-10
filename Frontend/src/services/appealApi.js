import { apiRequest } from "./httpClient";

// PB-14: Banding sanksi Suspend.
// Respons: { success, message, data, meta }. Tanggal dari BE sudah WIB.

export const isAbort = (e) => e?.name === "AbortError";

const mapPage = (res, page) => {
  const m = res?.meta ?? {};
  return {
    page: Number(m.halaman ?? page),
    lastPage: Number(m.halaman_terakhir ?? 1),
    total: Number(m.total ?? 0),
  };
};

// ---------- Player ----------

// POST /banding/{id_riwayat_sanksi} (multipart, Authorization: Bearer {token_banding})
// 201 -> data = info suspend terbaru (banding.status_banding "Menunggu", boleh_banding false)
export async function submitAppeal(
  sanctionId,
  appealToken,
  { name, note, files = [] },
) {
  const form = new FormData();
  form.append("nama_lengkap", name.trim());
  form.append("keterangan", note.trim());
  files.forEach((f) => form.append("bukti[]", f));
  const res = await apiRequest(`/banding/${encodeURIComponent(sanctionId)}`, {
    method: "POST",
    body: form,
    authToken: appealToken,
  });
  return { message: res?.message || "", info: res?.data ?? null };
}

// ---------- Admin Platform ----------

// GET /admin/banding/jumlah-menunggu
export async function getPendingAppealCount({ signal } = {}) {
  const res = await apiRequest("/admin/banding/jumlah-menunggu", { signal });
  return Number(res?.data?.jumlah_banding_menunggu ?? 0);
}

// GET /admin/banding?page= (paling lama di atas, 20 per halaman)
export async function getAppeals({ page = 1, signal } = {}) {
  const res = await apiRequest(`/admin/banding?page=${page}`, { signal });
  return {
    items: (res?.data ?? []).map((b) => ({
      id: b.id_banding,
      userId: b.id_user,
      username: b.username ?? "-",
      level: b.tingkat_sanksi ?? "",
      submittedAt: b.tanggal_banding ?? "",
    })),
    message: res?.message || "",
    ...mapPage(res, page),
  };
}

// GET /admin/banding/{id_banding}
export async function getAppealDetail(id, { signal } = {}) {
  const res = await apiRequest(`/admin/banding/${encodeURIComponent(id)}`, {
    signal,
  });
  const d = res?.data ?? {};
  const s = d.sanksi ?? {};
  return {
    id: d.id_banding,
    status: d.status_banding ?? "",
    userId: d.id_user,
    username: d.username ?? "-",
    email: d.email ?? "",
    fullName: d.nama_lengkap ?? "",
    note: d.keterangan ?? "",
    proofs: (d.bukti ?? []).map((b) => ({
      id: b.id_bukti_banding,
      url: b.url,
    })),
    submittedAt: d.tanggal_banding ?? "",
    rejectReason: d.alasan_penolakan ?? "",
    reviewedAt: d.tanggal_tinjau ?? null,
    sanction: {
      id: s.id_riwayat_sanksi,
      level: s.tingkat_sanksi ?? "",
      reason: s.alasan ?? "",
      start: s.tanggal_mulai ?? "",
      end: s.tanggal_berakhir ?? null,
      status: s.status_sanksi ?? "",
    },
  };
}

// POST /admin/banding/{id_banding}/terima
export async function acceptAppeal(id) {
  const res = await apiRequest(
    `/admin/banding/${encodeURIComponent(id)}/terima`,
    { method: "POST" },
  );
  return {
    message: res?.message || "",
    activated: res?.data?.akun_diaktifkan !== false,
  };
}

// POST /admin/banding/{id_banding}/tolak  body { alasan_penolakan }
export async function rejectAppeal(id, reason) {
  const res = await apiRequest(
    `/admin/banding/${encodeURIComponent(id)}/tolak`,
    { method: "POST", body: { alasan_penolakan: reason.trim() } },
  );
  return { message: res?.message || "" };
}
