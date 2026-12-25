import { apiRequest, ApiError } from "./httpClient";
import { mapReportInfo } from "./reportApi";

// PB-01/02/03 Komunitas. Respons: { success, message, data, meta }.
// Format tanggal BE: "YYYY-MM-DD HH:mm:ss" (sudah WIB, tidak perlu dikonversi).

export const isAbort = (e) => e?.name === "AbortError";

const FIELD_MAP = {
  nama_komunitas: "name",
  tujuan_komunitas: "purpose",
  alasan_penolakan: "reason",
  keterangan: "note",
  alasan_revisi: "reason",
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
    newPosts: Number(c.jumlah_posting_baru ?? 0), // badge "N baru" di Komunitas diikuti
    isNew: c.baru === true, // R12.12: dipublikasikan <= 8 jam (dari BE)
    joined: c.sudah_bergabung === true, // R12.13: badge "Sudah bergabung" (tamu selalu false)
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
    // Menunggu | Perlu Revisi | Disetujui | Ditolak
    status: s.status_pengajuan_komunitas ?? s.status ?? "",
    // Detail riwayat: "alasan" = alasan penolakan (Ditolak) / alasan revisi terakhir (Perlu Revisi)
    reason:
      s.alasan_penolakan ??
      ((s.status_pengajuan_komunitas ?? s.status) === "Ditolak"
        ? s.alasan
        : null) ??
      "",
    submittedAt: s.tanggal_pengajuan ?? "",
    reviewedAt: s.tanggal_verifikasi ?? "",
    decidedAt: s.tanggal_keputusan ?? s.tanggal_verifikasi ?? "",
    communityId: s.id_komunitas ?? null,
    canResubmit: s.bisa_ajukan_ulang === true,
    submitter: mapPerson(s.pengaju), // hanya di sisi Admin Platform
    // PB-17: revisi pengajuan
    canRevise: s.bisa_revisi === true,
    canProcess: s.bisa_diproses !== false,
    revisionReason: s.alasan_revisi ?? s.alasan_revisi_terakhir ?? "",
    revisionDeadline: s.batas_revisi ?? "",
    revisionCount: Number(s.jumlah_revisi ?? 0),
    revisionLabel: s.label_revisi ?? null, // "Revisi ke-n" | null
    revisionRequestedAt: s.revisi_diminta_pada ?? "",
    resubmittedAt: s.diajukan_ulang_pada ?? "",
    revisionHistory: (s.riwayat_revisi ?? []).map((r) => ({
      no: Number(r.revisi_ke ?? 0),
      reason: r.alasan_revisi ?? "",
      requestedAt: r.tanggal_diminta ?? "",
    })),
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

// R12.11: urutan = populer (bawaan) | terbaru | terlama | anggota_terbanyak
export const COMMUNITY_SORTS = [
  ["populer", "Populer"],
  ["terbaru", "Terbaru"],
  ["terlama", "Terlama"],
  ["anggota_terbanyak", "Anggota terbanyak"],
];

export async function getCommunities(
  page = 1,
  { signal, urutan = "populer" } = {},
) {
  const query = new URLSearchParams({ urutan, page: String(page) });
  const res = await apiRequest(`/komunitas?${query}`, { signal });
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
    // PB-10: { canReport, reported, status, note } untuk menu "Laporkan Komunitas"
    report: mapReportInfo(d.laporan),
  };
}

// ---------- PB-02: Admin Platform ----------

// R11.05: BE hanya mengirim pengajuan Menunggu, urut paling lama menunggu.
// 20 data per halaman: semua halaman diambil (maks 10) lalu dibagi per 7 baris di FE.
export async function getAdminSubmissions({ signal } = {}) {
  const items = [];
  let page = 1;
  let last = 1;
  let message = "";
  let pendingCount = 0;
  do {
    const res = await apiRequest(`/admin/pengajuan-komunitas?page=${page}`, {
      signal,
    });
    items.push(...(res?.data ?? []).map(mapSubmission));
    last = Number(res?.meta?.halaman_terakhir ?? 1);
    pendingCount = Number(res?.meta?.jumlah_menunggu ?? items.length);
    message = res?.message || message;
    page += 1;
  } while (page <= last && page <= 10);
  return { items, message, pendingCount };
}

export async function approveSubmission(id) {
  const res = await apiRequest(`/admin/pengajuan-komunitas/${id}/setujui`, {
    method: "POST",
  });
  return { message: res?.message || "", item: mapSubmission(res.data) };
}

// R11.06: alasan_penolakan = kategori; "Lainnya" wajib keterangan (maks 500)
export async function rejectSubmission(id, category, note = "") {
  const body = { alasan_penolakan: category };
  if (category === "Lainnya") body.keterangan = String(note).trim();
  try {
    const res = await apiRequest(`/admin/pengajuan-komunitas/${id}/tolak`, {
      method: "POST",
      body,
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

// Format respons daftar anggota sama untuk versi Player & Admin Platform
const memberQuery = (keyword, page) => {
  const query = new URLSearchParams({ page: String(page) });
  const k = String(keyword).trim().slice(0, 50);
  if (k) query.set("keyword", k);
  return query;
};

const mapMembers = (res, page) => {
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
};

// GET /komunitas/{id}/anggota?keyword=&page= (hanya anggota aktif, 20 per halaman)
export async function getCommunityMembers(
  id,
  { keyword = "", page = 1, signal } = {},
) {
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/anggota?${memberQuery(keyword, page)}`,
    { signal },
  );
  return mapMembers(res, page);
}

// PB-11: GET /admin/laporan-objek/komunitas/{id}/anggota (read-only, role_saya selalu null)
export async function getAdminCommunityMembers(
  id,
  { keyword = "", page = 1, signal } = {},
) {
  const res = await apiRequest(
    `/admin/laporan-objek/komunitas/${encodeURIComponent(id)}/anggota?${memberQuery(keyword, page)}`,
    { signal },
  );
  return mapMembers(res, page);
}

// ---------- PB-05: Posting & Komentar (hanya anggota aktif) ----------

// PB-08: status laporan pada posting/komentar
const mapReportState = (o) => ({
  reported: o.dilaporkan_saya === true,
  reportNote: o.keterangan_laporan ?? null,
  canReport: o.bisa_dilaporkan === true,
  reportCount: o.jumlah_laporan_menunggu ?? null,
});

export function mapPost(p) {
  return {
    id: p.id_posting,
    communityId: p.id_komunitas,
    text: p.isi_posting ?? "",
    photo: p.foto_url || null,
    author: mapPerson(p.penulis),
    tags: (p.tag_anggota ?? []).map(mapPerson),
    comments: Number(p.jumlah_komentar ?? 0),
    ...mapReportState(p),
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
    ...mapReportState(c),
    createdAt: c.created_at ?? "",
  };
}

// GET /komunitas/{id}/beranda?page=&sorot= (10 posting per halaman, terbaru di atas).
// sorot (khusus Admin Komunitas): posting itu ditaruh paling atas di page 1.
// Saat "Muat lebih banyak", sorot yang sama tetap dikirim agar tidak dobel.
export async function getCommunityHome(
  id,
  { page = 1, sorot = null, signal } = {},
) {
  const query = new URLSearchParams({ page: String(page) });
  if (sorot) query.set("sorot", String(sorot));
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/beranda?${query}`,
    { signal },
  );
  const d = res?.data ?? {};
  return {
    posts: (d.posting ?? []).map(mapPost).filter((p) => !p.deleted),
    role: d.keanggotaan?.role_komunitas ?? null,
    highlightId: d.id_posting_disorot ?? null,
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

// POST /komunitas/{id}/anggota/{id_anggota_komunitas}/turunkan-admin (R13.07)
export async function demoteAdmin(id, memberId) {
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/anggota/${encodeURIComponent(memberId)}/turunkan-admin`,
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
export async function deletePost(postId, category, note = "") {
  const body = { kategori_pelanggaran: category };
  if (category === "Lainnya") body.keterangan = note;
  const res = await apiRequest(`/posting/${encodeURIComponent(postId)}`, {
    method: "DELETE",
    body,
  });
  return { message: res?.message || "" };
}

export async function deleteComment(commentId, category, note = "") {
  const body = { kategori_pelanggaran: category };
  if (category === "Lainnya") body.keterangan = note;
  const res = await apiRequest(`/komentar/${encodeURIComponent(commentId)}`, {
    method: "DELETE",
    body,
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

// ---------- PB-08: Laporan konten ----------

export const REPORT_REASONS = [...DELETE_REASONS];

const kindPath = (kind) => (kind === "komentar" ? "komentar" : "posting");

// POST /posting/{id}/laporkan | /komentar/{id}/laporkan
export async function reportContent(kind, id, { category, note = "" }) {
  const body = { kategori_laporan: category };
  if (category === "Lainnya") body.keterangan = note.trim();
  const res = await apiRequest(
    `/${kindPath(kind)}/${encodeURIComponent(id)}/laporkan`,
    { method: "POST", body },
  );
  return {
    message: res?.message || "",
    note: res?.data?.keterangan_laporan || "",
  };
}

const mapReportGroup = (g) => {
  // Kontrak: konten.posting / konten.komentar. Cadangan: konten langsung berisi field.
  const k = g.konten?.posting ?? g.konten?.komentar ?? g.konten ?? {};
  const isComment = g.jenis_konten === "komentar";
  return {
    kind: g.jenis_konten,
    contentId: g.id_konten,
    count: Number(g.jumlah_pelapor ?? 0),
    topCategory: g.kategori_terbanyak ?? "",
    topCount: Number(g.jumlah_kategori_terbanyak ?? 0),
    own: g.milik_sendiri === true,
    // PB-08 revisi: tombol yang boleh aktif ("hapus" | "hapus_keluarkan" | "tolak")
    actions: Array.isArray(g.tindakan_tersedia) ? g.tindakan_tersedia : null,
    ownNote: g.keterangan_milik_sendiri ?? "",
    // Kategori terbanyak "Lainnya" → admin wajib isi keterangan saat hapus
    needNote: g.wajib_keterangan === true,
    firstAt: g.laporan_pertama ?? "",
    lastAt: g.laporan_terakhir ?? "",
    content: {
      id: isComment
        ? (k.id_komentar ?? g.id_konten)
        : (k.id_posting ?? g.id_konten),
      // Untuk posting, id_konten = id_posting; untuk komentar wajib dari konten.id_posting
      postId: k.id_posting ?? (isComment ? null : g.id_konten),
      text: k.isi ?? k.isi_posting ?? k.isi_komentar ?? "",
      photo: k.foto_url || null,
      author: mapPerson(k.penulis),
      postAuthor: mapPerson(k.penulis_posting), // khusus komentar: "pada posting @x"
      createdAt: k.created_at ?? "",
    },
  };
};

// GET /komunitas/{id}/laporan?page= (Admin Komunitas, 20 per halaman)
export async function getReports(id, { page = 1, signal } = {}) {
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/laporan?page=${page}`,
    { signal },
  );
  return {
    items: (res?.data ?? []).map(mapReportGroup),
    ...mapPage(res, page),
  };
}

// GET /laporan-konten/{jenis}/{id}?page= (rincian pelapor, 20 per halaman)
export async function getReportDetail(
  kind,
  contentId,
  { page = 1, signal } = {},
) {
  const res = await apiRequest(
    `/laporan-konten/${kind}/${encodeURIComponent(contentId)}?page=${page}`,
    { signal },
  );
  const d = res?.data ?? {};
  return {
    communityId: d.id_komunitas,
    count: Number(d.jumlah_pelapor ?? 0),
    topCategory: d.kategori_terbanyak ?? "",
    topCount: Number(d.jumlah_kategori_terbanyak ?? 0),
    needNote: d.wajib_keterangan === true,
    maxNote: Number(d.maks_keterangan ?? 500),
    actions: Array.isArray(d.tindakan_tersedia) ? d.tindakan_tersedia : null,
    ownNote: d.keterangan_milik_sendiri ?? "",
    summary: (d.ringkasan_kategori ?? []).map((s) => ({
      category: s.kategori_laporan,
      count: Number(s.jumlah ?? 0),
    })),
    reports: (d.laporan ?? []).map((r) => ({
      id: r.id_laporan_konten,
      reporter: mapPerson(r.pelapor),
      category: r.kategori_laporan ?? "",
      note: r.keterangan ?? "",
      createdAt: r.created_at ?? "",
    })),
    ...mapPage(res, page),
  };
}

// action: "hapus" | "hapus-keluarkan" | "tolak". Semua laporan konten ikut selesai.
// note: keterangan pelanggaran, hanya dikirim bila wajib_keterangan (kategori Lainnya).
export async function resolveReport(kind, contentId, action, note = "") {
  const text = action === "tolak" ? "" : String(note).trim();
  const res = await apiRequest(
    `/laporan-konten/${kind}/${encodeURIComponent(contentId)}/${action}`,
    text ? { method: "POST", body: { keterangan: text } } : { method: "POST" },
  );
  return {
    message: res?.message || "",
    kickedAuthor: res?.data?.penulis_dikeluarkan === true,
    category: res?.data?.kategori_pelanggaran ?? "",
    note: res?.data?.keterangan_pelanggaran ?? null,
  };
}

// GET /pengajuan-komunitas/form — dipanggil sebelum form pengajuan dibuka (R11.08)
export async function checkSubmitForm({ signal } = {}) {
  const res = await apiRequest("/pengajuan-komunitas/form", { signal });
  const d = res?.data ?? {};
  return {
    canSubmit: d.bisa_mengajukan !== false,
    message: res?.message || "",
    pending: Number(d.jumlah_menunggu ?? 0),
    max: Number(d.maks_menunggu ?? 3),
  };
}

// ---------- PB-17: Revisi pengajuan komunitas ----------

// R11.09: kategori alasan revisi (nilai dikirim apa adanya ke BE)
export const REVISION_REASONS = [
  "Tujuan belum jelas",
  "Nama kurang jelas atau tidak menggambarkan komunitas",
  "Nama tidak pantas",
  "Komunitas serupa sudah ada",
  "Lainnya",
];

// POST /admin/pengajuan-komunitas/{id}/revisi  body { alasan_revisi, keterangan? }
export async function requestRevision(id, category, note = "") {
  const body = { alasan_revisi: category };
  if (category === "Lainnya") body.keterangan = String(note).trim();
  try {
    const res = await apiRequest(`/admin/pengajuan-komunitas/${id}/revisi`, {
      method: "POST",
      body,
    });
    return {
      message: res?.message || "",
      label: res?.data?.label_revisi ?? null,
    };
  } catch (err) {
    throw toFormError(err);
  }
}

// GET /admin/pengajuan-komunitas/{id} (detail + riwayat revisi, bisa_diproses)
export async function getAdminSubmissionDetail(id, { signal } = {}) {
  const res = await apiRequest(`/admin/pengajuan-komunitas/${id}`, { signal });
  return mapSubmission(res?.data ?? {});
}

// GET /admin/pengajuan-komunitas/riwayat?status=&keyword=&page= (urut keputusan terbaru)
export async function getAdminSubmissionHistory({
  status = "",
  keyword = "",
  page = 1,
  signal,
} = {}) {
  const query = new URLSearchParams({ page: String(page) });
  if (status) query.set("status", status);
  const k = String(keyword).trim();
  if (k) query.set("keyword", k);
  const res = await apiRequest(`/admin/pengajuan-komunitas/riwayat?${query}`, {
    signal,
  });
  return {
    items: (res?.data ?? []).map(mapSubmission),
    ...mapPage(res, page),
  };
}

// GET /pengajuan-komunitas/{id}/revisi (data form revisi Player)
// 422 "Batas waktu revisi terlewati" -> err.data.status "Ditolak"
export async function getRevisionForm(id, { signal } = {}) {
  const res = await apiRequest(
    `/pengajuan-komunitas/${encodeURIComponent(id)}/revisi`,
    { signal },
  );
  return mapSubmission({ id_pengajuan_komunitas: id, ...(res?.data ?? {}) });
}

// PUT /pengajuan-komunitas/{id}/revisi  body { nama_komunitas, tujuan_komunitas, setuju_ketentuan }
export async function resubmitRevision(id, { name, purpose, agree }) {
  try {
    const res = await apiRequest(
      `/pengajuan-komunitas/${encodeURIComponent(id)}/revisi`,
      {
        method: "PUT",
        body: {
          nama_komunitas: name.trim(),
          tujuan_komunitas: purpose.trim(),
          setuju_ketentuan: agree === true,
        },
      },
    );
    return {
      message: res?.message || "",
      item: res?.data ? mapSubmission(res.data) : null,
    };
  } catch (err) {
    throw toFormError(err);
  }
}

// ---------- PB-18: Komunitas dihentikan & banding komunitas (Player) ----------

const mapCommunityAppeal = (b) =>
  b
    ? {
        id: b.id_banding_komunitas ?? null,
        status: b.status_banding ?? "",
        submittedAt: b.tanggal_banding ?? b.tanggal_pengajuan ?? "",
        by: b.username_pengaju ?? b.username ?? b.pengaju?.username ?? "",
        rejectReason: b.alasan_penolakan ?? "",
      }
    : null;

// GET /komunitas/{id}/penghentian (403 bila bukan anggota aktif)
export async function getCommunityStop(id, { signal } = {}) {
  const res = await apiRequest(
    `/komunitas/${encodeURIComponent(id)}/penghentian`,
    { signal },
  );
  const d = res?.data ?? {};
  return {
    id: d.id_komunitas ?? id,
    name: d.nama_komunitas ?? "",
    purpose: d.tujuan_komunitas ?? "",
    members: d.jumlah_anggota != null ? Number(d.jumlah_anggota) : null,
    logo: d.logo_url || null,
    status: d.status_komunitas ?? "",
    stopped: d.dihentikan !== false,
    reason: d.alasan_penghentian ?? "",
    stoppedAt: d.tanggal_dihentikan ?? "",
    role: d.peran ?? "anggota", // "admin" | "anggota"
    appeal: mapCommunityAppeal(d.banding),
    canAppeal: d.boleh_banding === true,
    maxNote: Number(d.maks_keterangan ?? 1000),
    maxFiles: Number(d.maks_bukti ?? 3),
  };
}

// POST /komunitas/{id}/banding (multipart: keterangan, bukti[])
export async function submitCommunityAppeal(id, { note, files = [] }) {
  const form = new FormData();
  form.append("keterangan", note.trim());
  files.forEach((f) => form.append("bukti[]", f));
  const res = await apiRequest(`/komunitas/${encodeURIComponent(id)}/banding`, {
    method: "POST",
    body: form,
  });
  return {
    message: res?.message || "",
    appeal: mapCommunityAppeal(res?.data),
  };
}
