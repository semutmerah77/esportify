import { apiRequest } from "./httpClient";

// PB-15 (revisi asprak): ringkasan Dashboard Admin, 6 angka.
// GET /admin/dashboard/ringkasan (403 bila bukan Admin Platform)
export async function getDashboardSummary({ signal } = {}) {
  const res = await apiRequest("/admin/dashboard/ringkasan", { signal });
  const d = res?.data ?? {};
  return {
    tournaments: Number(d.jumlah_turnamen_aktif ?? 0),
    activeCommunities: Number(d.jumlah_komunitas_aktif ?? 0),
    submissions: Number(d.pengajuan_turnamen_menunggu ?? 0),
    cancellations: Number(d.pengajuan_pembatalan_menunggu ?? 0),
    communities: Number(d.pengajuan_komunitas_menunggu ?? 0),
    reports: Number(d.laporan_menunggu ?? 0),
  };
}
