// PB-12 (TSK-133): info suspend dari respons login 403 "akun_disuspend".
// Disimpan di sessionStorage agar halaman informasi suspend tetap tampil saat di-refresh.
// token_banding TIDAK disimpan (kontrak: hanya di memori, dipakai nanti di PB-14).
const KEY = "esportify_suspend_info";

export function saveSuspendInfo(message, data) {
  // eslint-disable-next-line no-unused-vars
  const { token_banding, token_banding_berakhir, ...rest } = data ?? {};
  try {
    sessionStorage.setItem(KEY, JSON.stringify({ message, ...rest }));
  } catch {
    /* penyimpanan tidak tersedia */
  }
  return { message, ...rest };
}

export function readSuspendInfo() {
  try {
    return JSON.parse(sessionStorage.getItem(KEY) || "null");
  } catch {
    return null;
  }
}

export function clearSuspendInfo() {
  try {
    sessionStorage.removeItem(KEY);
  } catch {
    /* abaikan */
  }
}
