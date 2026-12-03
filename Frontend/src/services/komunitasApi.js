import { apiRequest, ApiError } from "./httpClient";

// PB-01/02/03 Komunitas. Respons: { success, message, data, meta }.
// Format tanggal BE: "YYYY-MM-DD HH:mm:ss" (sudah WIB, tidak perlu dikonversi).

export const isAbort = (e) => e?.name === "AbortError";

const FIELD_MAP = {
  nama_komunitas: "name",
  tujuan_komunitas: "purpose",
  alasan_penolakan: "reason",
  setuju_ketentuan: "agree",
};

// 422 Laravel -> Error dengan .errors = { name, purpose, reason, form }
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
    e.status = 422;
    return e;
  }
  return err;
}

// ---------- mapper ----------

export function mapCommunity(c) {
  return {
    id: c.id_komunitas,
    name: c.nama_komunitas ?? "",
    purpose: c.tujuan_komunitas ?? "",
    description: c.deskripsi ?? "",
    logo: c.logo_url || null,
    members: Number(c.jumlah_anggota ?? 0),
    publishedAt: c.tanggal_publikasi ?? "",
    status: c.status_komunitas ?? "",
    creatorId: c.id_player_pembuat ?? null,
    role: c.role_komunitas ?? null, // "Admin" | "Anggota"
    joinedAt: c.tanggal_bergabung ?? "",
    postsLast7Days: Number(c.jumlah_posting_7_hari ?? 0),
  };
}

const mapPerson = (p) =>
  p
    ? {
        id: p.id_player,
        username: p.username ?? "",
        avatar: p.avatar_url || null,
      }
    : null;

export function mapSubmission(s) {
  return {
    id: s.id_pengajuan_komunitas,
    name: s.nama_komunitas ?? "",
    purpose: s.tujuan_komunitas ?? "",
    status: s.status_pengajuan_komunitas ?? "", // Menunggu | Disetujui | Ditolak
    reason: s.alasan_penolakan ?? "",
    submittedAt: s.tanggal_pengajuan ?? "",
    reviewedAt: s.tanggal_verifikasi ?? "",
    communityId: s.id_komunitas ?? null,
    canResubmit: s.bisa_ajukan_ulang === true,
    submitter: mapPerson(s.pengaju), // hanya di sisi Admin Platform
  };
}

// ---------- PB-01: Player ----------

export async function submitCommunity({ name, purpose, agree }) {
  const form = new FormData();
  form.append("nama_komunitas", name.trim());
  form.append("tujuan_komunitas", purpose.trim());
  form.append("setuju_ketentuan", agree ? "1" : "0");
  try {
    const res = await apiRequest("/pengajuan-komunitas", {
      method: "POST",
      body: form,
    });
    return { message: res?.message || "", item: mapSubmission(res.data) };
  } catch (err) {
    throw toFormError(err);
  }
}

export async function getMySubmissions({ signal } = {}) {
  const res = await apiRequest("/pengajuan-komunitas", { signal });
  return {
    items: (res?.data ?? []).map(mapSubmission),
    message: res?.message || "",
  };
}

export async function getMyCommunities({ signal } = {}) {
  const res = await apiRequest("/komunitas-saya", { signal });
  return {
    items: (res?.data ?? []).map(mapCommunity),
    message: res?.message || "",
  };
}

// ---------- PB-03: Jelajah (Guest dan Player) ----------

const mapPage = (res, page) => {
  const m = res?.meta ?? {};
  return {
    page: Number(m.halaman ?? page),
    lastPage: Number(m.halaman_terakhir ?? 1),
    total: Number(m.total ?? 0),
    message: res?.message || "",
  };
};

export async function getCommunities(page = 1, { signal } = {}) {
  const res = await apiRequest(`/komunitas?page=${page}`, { signal });
  const d = res?.data ?? {};
  return {
    popular: Array.isArray(d.komunitas_populer)
      ? d.komunitas_populer.map(mapCommunity)
      : null,
    items: (d.komunitas ?? []).map(mapCommunity),
    ...mapPage(res, page),
  };
}

export async function searchCommunities(keyword, page = 1, { signal } = {}) {
  const k = String(keyword).trim().slice(0, 100);
  const res = await apiRequest(
    `/komunitas/cari?keyword=${encodeURIComponent(k)}&page=${page}`,
    { signal },
  );
  return {
    popular: null,
    items: (Array.isArray(res?.data) ? res.data : []).map(mapCommunity),
    ...mapPage(res, page),
  };
}

// 404 -> null
export async function getCommunityProfile(id, { signal } = {}) {
  let res;
  try {
    res = await apiRequest(`/komunitas/${encodeURIComponent(id)}`, { signal });
  } catch (err) {
    if (err instanceof ApiError && err.status === 404) return null;
    throw err;
  }
  const d = res.data ?? {};
  const k = d.keanggotaan ?? {};
  return {
    id: d.id_komunitas,
    name: d.nama_komunitas ?? "",
    purpose: d.tujuan_komunitas ?? "",
    description: d.deskripsi ?? "",
    logo: d.logo_url || null,
    members: Number(d.jumlah_anggota ?? 0),
    createdAt: d.tanggal_dibuat ?? "",
    creator: mapPerson(d.pembuat),
    admins: (d.admin_komunitas ?? []).map(mapPerson),
    adminCount: Number(d.jumlah_admin ?? 0),
    adminMax: Number(d.maks_admin ?? 5),
    membership: {
      status: k.status ?? "tamu", // tamu | bukan_anggota | anggota | dikeluarkan
      role: k.role_komunitas ?? null,
      goToHome: k.arahkan_ke_beranda === true,
      canJoin: k.bisa_bergabung === true,
      message: k.pesan ?? "",
    },
  };
}

// ---------- PB-02: Admin Platform ----------

// status: "" (semua) | "Menunggu" | "Disetujui" | "Ditolak". BE: 20 data per halaman,
// jadi semua halaman diambil (maks 10 halaman) lalu dibagi per 7 baris di FE.
export async function getAdminSubmissions({ status = "", signal } = {}) {
  const items = [];
  let page = 1;
  let last = 1;
  let message = "";
  do {
    const query = new URLSearchParams({ page: String(page) });
    if (status) query.set("status", status);
    const res = await apiRequest(`/admin/pengajuan-komunitas?${query}`, {
      signal,
    });
    items.push(...(res?.data ?? []).map(mapSubmission));
    last = Number(res?.meta?.halaman_terakhir ?? 1);
    message = res?.message || message;
    page += 1;
  } while (page <= last && page <= 10);
  return { items, message };
}

export async function approveSubmission(id) {
  const res = await apiRequest(`/admin/pengajuan-komunitas/${id}/setujui`, {
    method: "POST",
  });
  return { message: res?.message || "", item: mapSubmission(res.data) };
}

export async function rejectSubmission(id, reason) {
  const form = new FormData();
  form.append("alasan_penolakan", reason.trim());
  try {
    const res = await apiRequest(`/admin/pengajuan-komunitas/${id}/tolak`, {
      method: "POST",
      body: form,
    });
    return { message: res?.message || "", item: mapSubmission(res.data) };
  } catch (err) {
    throw toFormError(err);
  }
}

// 422 "Pengajuan komunitas ini sudah diproses." -> daftar dimuat ulang
export const isAlreadyProcessed = (err) =>
  err?.status === 422 && /sudah diproses/i.test(err?.message || "");

// ---------- PB-04: Keanggotaan (Player) ----------

// POST /komunitas/{id}/gabung (tanpa body). Langsung jadi anggota (R12.06).
export async function joinCommunity(id) {
  const res = await apiRequest(`/komunitas/${encodeURIComponent(id)}/gabung`, {
    method: "POST",
  });
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    role: d.role_komunitas ?? "Anggota",
    members: Number(d.jumlah_anggota ?? 0),
    goToHome: d.arahkan_ke_beranda === true,
  };
}

// POST /komunitas/{id}/keluar (tanpa body).
// diarsipkan = true -> profil komunitas sudah 404, jangan dibuka lagi.
export async function leaveCommunity(id) {
  const res = await apiRequest(`/komunitas/${encodeURIComponent(id)}/keluar`, {
    method: "POST",
  });
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    archived: d.diarsipkan === true,
    replacement: d.admin_pengganti ? mapPerson(d.admin_pengganti) : null,
  };
}

// GET /komunitas/{id}/anggota?keyword=&page= (hanya anggota aktif, 20 per halaman)
export async function getCommunityMembers(
  id,
  { keyword = "", page = 1, signal } = {},
) {
  const query = new URLSearchParams({ page: String(page) });
  const k = String(keyword).trim().slice(0, 50);
  if (k) query.set("keyword", k);
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/anggota?${query}`,
    { signal },
  );
  const m = res?.meta ?? {};
  return {
    items: (res?.data ?? []).map((p) => ({
      id: p.id_player,
      username: p.username ?? "",
      avatar: p.avatar_url || null,
      role: p.role_komunitas ?? "Anggota", // "Admin" | "Anggota"
      memberId: p.id_anggota_komunitas ?? null, // dipakai untuk Jadikan Admin & Keluarkan
      joinedAt: p.tanggal_bergabung ?? "",
    })),
    page: Number(m.halaman ?? page),
    lastPage: Number(m.halaman_terakhir ?? 1),
    total: Number(m.total ?? 0),
    myRole: m.role_saya ?? null,
    adminCount: Number(m.jumlah_admin ?? 0),
    adminMax: Number(m.maks_admin ?? 5),
    message: res?.message || "",
  };
}

// ---------- PB-05: Posting & Komentar (hanya anggota aktif) ----------

export function mapPost(p) {
  return {
    id: p.id_posting,
    communityId: p.id_komunitas,
    text: p.isi_posting ?? "",
    photo: p.foto_url || null,
    author: mapPerson(p.penulis),
    tags: (p.tag_anggota ?? []).map(mapPerson),
    comments: Number(p.jumlah_komentar ?? 0),
    createdAt: p.created_at ?? "",
  };
}

export function mapComment(c) {
  return {
    id: c.id_komentar,
    postId: c.id_posting,
    text: c.isi_komentar ?? "",
    author: mapPerson(c.penulis),
    tags: (c.tag_anggota ?? []).map(mapPerson),
    createdAt: c.created_at ?? "",
  };
}

// GET /komunitas/{id}/beranda?page= (10 posting per halaman, terbaru di atas)
export async function getCommunityHome(id, { page = 1, signal } = {}) {
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/beranda?page=${page}`,
    { signal },
  );
  const d = res?.data ?? {};
  return {
    posts: (d.posting ?? []).map(mapPost).filter((p) => !p.deleted),
    role: d.keanggotaan?.role_komunitas ?? null,
    ...mapPage(res, page),
  };
}

// POST /komunitas/{id}/posting (multipart). Wajib teks ATAU foto.
export async function createPost(id, { text = "", file = null } = {}) {
  const form = new FormData();
  if (text.trim()) form.append("isi_posting", text.trim());
  if (file) form.append("foto_posting", file);
  const res = await apiRequest(`/komunitas/${encodeURIComponent(id)}/posting`, {
    method: "POST",
    body: form,
  });
  return { message: res?.message || "", post: mapPost(res.data) };
}

// GET /posting/{id}?page= (komentar paling lama di atas, 20 per halaman)
export async function getPost(postId, { page = 1, signal } = {}) {
  const res = await apiRequest(
    `/posting/${encodeURIComponent(postId)}?page=${page}`,
    { signal },
  );
  const d = res?.data ?? {};
  return {
    post: d.posting ? mapPost(d.posting) : null,
    role: d.keanggotaan?.role_komunitas ?? null,
    comments: (d.komentar ?? []).map(mapComment).filter((c) => !c.deleted),
    ...mapPage(res, page),
  };
}

// POST /posting/{id}/komentar. Balas = isi "@username " di awal (endpoint sama).
export async function createComment(postId, text) {
  const res = await apiRequest(
    `/posting/${encodeURIComponent(postId)}/komentar`,
    {
      method: "POST",
      body: { isi_komentar: text.trim() },
    },
  );
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    comment: mapComment(d.komentar),
    count: Number(d.jumlah_komentar ?? 0),
  };
}

export const DELETE_REASONS = [
  "Spam",
  "Kata kasar/pelecehan",
  "Ujaran kebencian/SARA",
  "Konten tidak pantas",
  "Penipuan",
  "Lainnya",
];

// ---------- PB-06: Admin Komunitas ----------

// POST /komunitas/{id}/informasi (multipart). Kirim hanya field yang diubah.
// description "" = kosongkan deskripsi.
export async function updateCommunityInfo(id, { description, logo } = {}) {
  const form = new FormData();
  if (description !== undefined) form.append("deskripsi", description.trim());
  if (logo) form.append("logo_komunitas", logo);
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/informasi`,
    {
      method: "POST",
      body: form,
    },
  );
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    description: d.deskripsi ?? "",
    logo: d.logo_url || null,
    members: Number(d.jumlah_anggota ?? 0),
  };
}

// POST /komunitas/{id}/anggota/{id_anggota_komunitas}/jadikan-admin
export async function makeAdmin(id, memberId) {
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/anggota/${encodeURIComponent(memberId)}/jadikan-admin`,
    { method: "POST" },
  );
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    adminCount: Number(d.jumlah_admin ?? 0),
    adminMax: Number(d.maks_admin ?? 5),
  };
}

// POST /komunitas/{id}/anggota/{id_anggota_komunitas}/keluarkan
export async function kickMember(id, memberId) {
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/anggota/${encodeURIComponent(memberId)}/keluarkan`,
    { method: "POST" },
  );
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    members: Number(d.jumlah_anggota ?? 0),
    adminCount: Number(d.jumlah_admin ?? 0),
  };
}

// DELETE /posting/{id} dan /komentar/{id}, body JSON { kategori_pelanggaran }
export async function deletePost(postId, category) {
  const res = await apiRequest(`/posting/${encodeURIComponent(postId)}`, {
    method: "DELETE",
    body: { kategori_pelanggaran: category },
  });
  return { message: res?.message || "" };
}

export async function deleteComment(commentId, category) {
  const res = await apiRequest(`/komentar/${encodeURIComponent(commentId)}`, {
    method: "DELETE",
    body: { kategori_pelanggaran: category },
  });
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    count: Number(d.jumlah_komentar ?? 0),
  };
}

// ---------- PB-07: Tag @username ----------

// GET /komunitas/{id}/cek-tag?username=
export async function checkTag(id, username, { signal } = {}) {
  const name = String(username).replace(/^@/, "");
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/cek-tag?username=${encodeURIComponent(name)}`,
    { signal },
  );
  const d = res?.data ?? {};
  return {
    valid: d.valid === true,
    member: d.anggota ? mapPerson(d.anggota) : null,
  };
}
