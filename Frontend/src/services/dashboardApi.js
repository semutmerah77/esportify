import { apiRequest } from "./httpClient";

// PB-15 (F3-US53, R19.02): ringkasan Dashboard Admin.
// GET /admin/dashboard/ringkasan (403 bila bukan Admin Platform)
export async function getDashboardSummary({ signal } = {}) {
  const res = await apiRequest("/admin/dashboard/ringkasan", { signal });
  const d = res?.data ?? {};
  return {
    submissions: Number(d.pengajuan_turnamen_menunggu ?? 0),
    cancellations: Number(d.pengajuan_pembatalan_menunggu ?? 0),
    communities: Number(d.pengajuan_komunitas_menunggu ?? 0),
    reports: Number(d.laporan_menunggu ?? 0),
  };
}
