import { apiRequest } from "./httpClient";

// PB-10/11/12: laporan komunitas, turnamen, dan akun + sanksi.
// Respons: { success, message, data, meta }. Tanggal dari BE sudah WIB.

export const isAbort = (e) => e?.name === "AbortError";

export const REPORT_CATEGORIES = {
  komunitas: [
    "Perjudian",
    "Penipuan",
    "Ujaran kebencian/SARA",
    "Konten tidak pantas",
    "Konten ilegal",
    "Lainnya",
  ],
  turnamen: [
    "Penipuan hadiah",
    "Turnamen fiktif",
    "Manipulasi hasil",
    "Lainnya",
  ],
  akun: [
    "Spam/promosi berlebihan",
    "Kata kasar/pelecehan",
    "Kecurangan pertandingan",
    "Ujaran kebencian/SARA",
    "Akun palsu/menyamar",
    "Konten tidak pantas",
    "Penipuan",
    "Promosi judi",
    "Lainnya",
  ],
};

export const SANCTION_LEVELS = [
  "Peringatan",
  "Suspend 7 Hari",
  "Suspend 30 Hari",
  "Suspend Selamanya",
];

// laporan: { bisa_melaporkan, dilaporkan_saya, status_laporan_saya, keterangan_laporan }
export const mapReportInfo = (l) =>
  l
    ? {
        canReport: l.bisa_melaporkan === true,
        reported: l.dilaporkan_saya === true,
        status: l.status_laporan_saya ?? null,
        note: l.keterangan_laporan ?? "",
      }
    : null;

// ---------- PB-10: Player melapor ----------

// POST /komunitas/{id}/laporkan | /turnamen/{id}/laporkan | /akun/{id_user}/laporkan (multipart)
export async function reportObject(
  kind,
  id,
  { category, note = "", files = [] },
) {
  const form = new FormData();
  form.append("kategori_laporan", category);
  if (note.trim()) form.append("keterangan", note.trim());
  files.forEach((f) => form.append("bukti[]", f));
  const res = await apiRequest(`/${kind}/${encodeURIComponent(id)}/laporkan`, {
    method: "POST",
    body: form,
  });
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    note: d.keterangan_laporan || res?.message || "",
  };
}

// ---------- PB-11: Admin Platform ----------

const mapPage = (res, page) => {
  const m = res?.meta ?? {};
  return {
    page: Number(m.halaman ?? page),
    lastPage: Number(m.halaman_terakhir ?? 1),
    total: Number(m.total ?? 0),
  };
};

const mapPerson = (p) =>
  p
    ? {
        id: p.id_player ?? p.id_user ?? null,
        username: p.username ?? "",
        avatar: p.avatar_url || null,
      }
    : null;

export function mapReportObject(jenis, o = {}) {
  if (jenis === "komunitas") {
    return {
      id: o.id_komunitas,
      name: o.nama_komunitas ?? "-",
      purpose: o.tujuan_komunitas ?? "",
      logo: o.logo_url || null,
      status: o.status_komunitas ?? "",
      members: Number(o.jumlah_anggota ?? 0),
      admins: (o.admin_komunitas ?? []).map((a) => ({
        id: a.id_user,
        username: a.username ?? "",
      })),
    };
  }
  if (jenis === "turnamen") {
    const p = o.penyelenggara;
    return {
      id: o.id_turnamen,
      submissionId: o.id_pengajuan ?? null,
      name: o.nama_turnamen ?? "-",
      poster: o.poster_url || null,
      game: o.nama_game ?? "",
      status: o.status ?? "",
      matchDate: o.jadwal_main ?? "",
      participants: Number(o.jumlah_peserta ?? 0),
      organizer: p
        ? {
            id: p.id_user,
            username: p.username ?? "",
            pic: p.nama_penanggung_jawab ?? "",
            phone: p.nomor_telepon ?? "",
          }
        : null,
    };
  }
  return {
    id: o.id_user,
    playerId: o.id_player ?? null,
    name: o.username ?? "-",
    username: o.username ?? "",
    avatar: o.avatar_url || null,
    status: o.status ?? "",
    accountStatus: o.status_akun ?? "",
    suspendUntil: o.suspend_berakhir ?? null,
  };
}

const mapReport = (r) => ({
  id: r.id_laporan_objek,
  reporter: mapPerson(r.pelapor),
  category: r.kategori_laporan ?? "",
  note: r.keterangan ?? "",
  status: r.status_laporan ?? "",
  proofs: (r.bukti ?? []).map((b) => ({ id: b.id_bukti_laporan, url: b.url })),
  createdAt: r.created_at ?? "",
  actedAt: r.tanggal_tindakan ?? null,
});

// nama_game, jumlah_peserta, penyelenggara: opsional (tampil bila BE mengirim)
const mapTournament = (t) => ({
  id: t.id_turnamen,
  name: t.nama_turnamen ?? "-",
  status: t.status ?? "",
  game: t.nama_game ?? "",
  teams: t.jumlah_peserta ?? null,
  host: t.penyelenggara?.username ?? t.username ?? "",
  hostId: t.penyelenggara?.id_user ?? null,
});

// GET /admin/laporan-objek/{jenis}?page= (20 per halaman)
export async function getObjectReports(jenis, { page = 1, signal } = {}) {
  const res = await apiRequest(`/admin/laporan-objek/${jenis}?page=${page}`, {
    signal,
  });
  const c = res?.meta?.jumlah_per_jenis ?? {};
  return {
    items: (res?.data ?? []).map((g) => ({
      jenis: g.jenis_objek ?? jenis,
      id: g.id_objek,
      count: Number(g.jumlah_pelapor ?? 0),
      topCategory: g.kategori_terbanyak ?? "",
      firstAt: g.laporan_pertama ?? "",
      lastAt: g.laporan_terakhir ?? "",
      object: mapReportObject(jenis, g.objek),
    })),
    counts: {
      komunitas: Number(c.komunitas ?? 0),
      turnamen: Number(c.turnamen ?? 0),
      akun: Number(c.akun ?? 0),
    },
    message: res?.message || "",
    ...mapPage(res, page),
  };
}

// GET /admin/laporan-objek/{jenis}/{id}?page=
export async function getObjectReportDetail(
  jenis,
  id,
  { page = 1, signal } = {},
) {
  const res = await apiRequest(
    `/admin/laporan-objek/${jenis}/${encodeURIComponent(id)}?page=${page}`,
    { signal },
  );
  const d = res?.data ?? {};
  const summary = (d.ringkasan_kategori ?? []).map((s) => ({
    category: s.kategori_laporan,
    count: Number(s.jumlah ?? 0),
  }));
  const top = d.kategori_terbanyak ?? "";
  return {
    jenis,
    id: d.id_objek ?? id,
    object: mapReportObject(jenis, d.objek),
    count: Number(d.jumlah_pelapor ?? 0),
    topCategory: top,
    topCount: summary.find((s) => s.category === top)?.count ?? 0,
    needNote: d.wajib_keterangan === true,
    maxNote: Number(d.maks_keterangan ?? 500),
    summary,
    lastAt: d.laporan_terakhir ?? "",
    reports: (d.laporan ?? []).map(mapReport),
    activeTournaments: (d.turnamen_aktif_ikut_dihentikan ?? []).map(
      mapTournament,
    ),
    everActed: d.pernah_ditindak === true,
    sanctions: (d.riwayat_sanksi ?? []).map((s) => ({
      id: s.id_riwayat_sanksi,
      level: s.tingkat_sanksi ?? "",
      reason: s.alasan ?? "",
      start: s.tanggal_mulai ?? "",
      end: s.tanggal_berakhir ?? null,
      status: s.status_sanksi ?? "Berlaku", // "Berlaku" | "Dibatalkan" | "Menunggu Banding"
      source: s.sumber ?? "", // "Laporan Akun" | "Laporan Turnamen" | "Penghentian Komunitas"
      appealDeadline: s.batas_banding ?? null,
    })),
    // Komunitas: Admin Komunitas yang bisa dipilih untuk disuspend
    admins: (d.daftar_admin ?? []).map((a) => ({
      id: a.id_user,
      username: a.username ?? "",
      checked: a.tercentang !== false,
      activeCount: Number(a.jumlah_turnamen_aktif ?? 0),
      appealPeriod: a.masa_banding === true,
      inAppeal: a.sedang_masa_banding === true,
    })),
    hasAdminList: Array.isArray(d.daftar_admin),
    // Turnamen: masa_banding = penghentian masuk masa banding 7 hari; sedang = penyelenggara sedang masa banding
    appealPeriod: d.masa_banding === true,
    inAppeal: d.sedang_masa_banding === true,
    previousReports: (d.laporan_sebelumnya ?? []).map(mapReport),
    ...mapPage(res, page),
  };
}

// GET /admin/laporan-objek/{jenis}/{id}/objek (mode lihat saja)
export async function getReportedObjectView(
  jenis,
  id,
  { page = 1, signal } = {},
) {
  const res = await apiRequest(
    `/admin/laporan-objek/${jenis}/${encodeURIComponent(id)}/objek?page=${page}`,
    { signal },
  );
  return { data: res?.data ?? {}, ...mapPage(res, page) };
}

// POST /admin/laporan-objek/{jenis}/{id}/tolak
export async function rejectObjectReports(jenis, id) {
  const res = await apiRequest(
    `/admin/laporan-objek/${jenis}/${encodeURIComponent(id)}/tolak`,
    { method: "POST" },
  );
  return { message: res?.message || "" };
}

// POST /admin/laporan-objek/{komunitas|turnamen}/{id}/hentikan
// adminIds (komunitas): undefined = tidak dikirim (semua admin), [] = tidak ada yang disuspend
export async function stopObject(jenis, id, note = "", adminIds) {
  const body = {};
  const text = String(note).trim();
  if (text) body.keterangan_pelanggaran = text;
  if (jenis === "komunitas" && Array.isArray(adminIds)) {
    body.daftar_id_admin_disuspend = adminIds;
  }
  const res = await apiRequest(
    `/admin/laporan-objek/${jenis}/${encodeURIComponent(id)}/hentikan`,
    Object.keys(body).length ? { method: "POST", body } : { method: "POST" },
  );
  return { message: res?.message || "", data: res?.data ?? {} };
}

// ---------- PB-12: Sanksi akun ----------

// GET /admin/laporan-objek/akun/{id_user}/form-sanksi
export async function getSanctionForm(userId, { signal } = {}) {
  const res = await apiRequest(
    `/admin/laporan-objek/akun/${encodeURIComponent(userId)}/turnamen-aktif`,
    { signal },
  );
  const d = res?.data ?? {};
  return {
    username: d.username ?? "",
    levels: Array.isArray(d.tingkat_sanksi)
      ? d.tingkat_sanksi
      : SANCTION_LEVELS,
    topCategory: d.kategori_terbanyak ?? "",
    needNote: d.wajib_keterangan === true,
    maxNote: Number(d.maks_keterangan ?? 500),
    activeCount: Number(d.jumlah_turnamen_aktif ?? 0),
    activeTournaments: (d.turnamen_aktif ?? []).map(mapTournament),
    warning: d.peringatan_turnamen ?? null,
    inAppeal: d.sedang_masa_banding === true, // Suspend ditolak BE (422) selama masa banding
  };
}

// POST /admin/laporan-objek/akun/{id_user}/sanksi
// 409 -> perlu konfirmasi hentikan turnamen (kirim ulang dengan confirm: true)
export async function applySanction(
  userId,
  { level, note = "", confirm = false },
) {
  const body = { tingkat_sanksi: level };
  if (String(note).trim()) body.keterangan_pelanggaran = String(note).trim();
  if (confirm) body.konfirmasi_hentikan_turnamen = true;
  const res = await apiRequest(
    `/admin/laporan-objek/akun/${encodeURIComponent(userId)}/sanksi`,
    { method: "POST", body },
  );
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    username: d.username ?? "",
    level: d.sanksi?.tingkat_sanksi ?? level,
    appealPeriod: d.masa_banding === true, // "Akun masuk masa banding 7 hari"
  };
}
