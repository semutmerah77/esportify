// PB-12/14: info suspend dari respons login 403 "akun_disuspend".
// Info suspend disimpan di sessionStorage agar halaman informasi suspend tetap tampil saat di-refresh.
// token_banding hanya disimpan di MEMORI (kontrak: bukan token sesi, sekali pakai, 30 menit).
const KEY = "esportify_suspend_info";
let appealToken = null;

export function saveSuspendInfo(message, data) {
  const { token_banding, token_banding_berakhir, ...rest } = data ?? {};
  if (token_banding !== undefined) {
    appealToken = token_banding
      ? { token: token_banding, expiresAt: token_banding_berakhir ?? null }
      : null;
  }
  const info = { message, ...rest };
  try {
    sessionStorage.setItem(KEY, JSON.stringify(info));
  } catch {
    /* penyimpanan tidak tersedia */
  }
  return info;
}

export function readSuspendInfo() {
  try {
    return JSON.parse(sessionStorage.getItem(KEY) || "null");
  } catch {
    return null;
  }
}

export function clearSuspendInfo() {
  appealToken = null;
  try {
    sessionStorage.removeItem(KEY);
  } catch {
    /* abaikan */
  }
}

// token_banding yang masih ada di memori (null bila halaman di-refresh / sudah dipakai)
export const getAppealToken = () => appealToken?.token ?? null;
export const clearAppealToken = () => {
  appealToken = null;
};
