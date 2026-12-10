import { API_BASE_URL } from "../config/env";
import * as tokenStorage from "./tokenStorage";
import { homeCache } from "./homeCache";

export class ApiError extends Error {
  constructor(message, status = 0, fields = {}, data = null, code = null) {
    super(message);
    this.name = "ApiError";
    this.status = status; // 0 = tidak sampai ke server
    this.fields = fields; // format Laravel: { field: ["pesan"] }
    this.data = data; // isi "data" dari respons gagal (mis. 403/409)
    this.code = code; // isi "kode" dari respons gagal (mis. "akun_disuspend")
  }
}

// PB-12: sesi berakhir karena akun disuspend saat sedang login.
// BE mencabut token -> request berikutnya 401 (atau 403 kode "akun_disuspend").
// FE menghapus token lalu mengarahkan ke halaman login.
// Saat mencoba LOGIN dengan akun disuspend (belum ada token), Login.jsx yang
// menampilkan halaman informasi suspend.
const NOTICE_KEY = "esportify_suspend_notice";
const PUBLIC_PATHS = [
  "/",
  "/login",
  "/register",
  "/syarat-dan-ketentuan",
  "/akun-disuspend",
  "/akun-disuspend/banding",
];

function endSession(notice = "") {
  tokenStorage.clearToken();
  try {
    if (notice) sessionStorage.setItem(NOTICE_KEY, notice);
  } catch {
    /* abaikan */
  }
  if (!PUBLIC_PATHS.includes(window.location.pathname)) {
    window.location.assign("/login");
  }
}

// Pesan untuk halaman login: dibaca saat halaman dibuka, lalu dihapus
export function readSuspendNotice() {
  try {
    return sessionStorage.getItem(NOTICE_KEY) || "";
  } catch {
    return "";
  }
}
export function clearSuspendNotice() {
  try {
    sessionStorage.removeItem(NOTICE_KEY);
  } catch {
    /* abaikan */
  }
}

const isSuspended = (status, data) =>
  status === 403 && data?.kode === "akun_disuspend";

// authToken: token lain selain token sesi (PB-14: token_banding untuk POST /banding).
// Error dari request ber-authToken tidak mengakhiri sesi.
export async function apiRequest(
  path,
  { method = "GET", body, keepalive = false, signal, authToken } = {},
) {
  const token = authToken ?? tokenStorage.getToken();
  const sessionToken = !authToken && Boolean(token);
  const isForm = body instanceof FormData;
  let response;

  try {
    response = await fetch(`${API_BASE_URL}${path}`, {
      method,
      headers: {
        Accept: "application/json",
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
        // FormData: biarkan browser mengatur Content-Type (beserta boundary)
        ...(body && !isForm ? { "Content-Type": "application/json" } : {}),
      },
      body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
      keepalive,
      signal,
    });
  } catch (e) {
    if (e?.name === "AbortError") throw e; // dibatalkan sengaja, bukan error jaringan
    throw new ApiError("Tidak dapat terhubung ke server. Coba lagi nanti.");
  }

  const data = await response.json().catch(() => null);

  if (response.ok) {
    // Aksi yang mengubah data (POST/PUT/DELETE) membuat cache Home basi
    if (method !== "GET") homeCache.clear();
    return data;
  }

  if (isSuspended(response.status, data)) {
    if (sessionToken)
      endSession(data?.message || "Akun kamu sedang disuspend.");
    throw new ApiError(
      data?.message || "Akun kamu sedang disuspend.",
      403,
      {},
      data?.data ?? null,
      data?.kode,
    );
  }
  if (response.status === 401) {
    if (sessionToken) endSession(); // token dicabut (mis. akun disuspend) / kedaluwarsa
    throw new ApiError(data?.message || "Tidak terautentikasi.", 401);
  }
  if (response.status === 422) {
    throw new ApiError(
      data?.message || "Data tidak valid.",
      422,
      data?.errors || {},
      data?.data ?? null,
    );
  }
  if (response.status === 429) {
    throw new ApiError(
      "Terlalu banyak percobaan. Tunggu sebentar lalu coba lagi.",
      429,
    );
  }
  if (response.status >= 500) {
    throw new ApiError(
      "Terjadi kesalahan pada server. Coba lagi nanti.",
      response.status,
    );
  }
  throw new ApiError(
    data?.message || "Permintaan gagal.",
    response.status,
    data?.errors || {},
    data?.data ?? null,
    data?.kode ?? null,
  );
}

// Untuk file (gambar/PDF) yang butuh token. Mengembalikan Blob.
export async function apiBlob(path, accept = "image/*") {
  const token = tokenStorage.getToken();
  let response;

  try {
    response = await fetch(`${API_BASE_URL}${path}`, {
      headers: {
        Accept: accept,
        ...(token ? { Authorization: `Bearer ${token}` } : {}),
      },
    });
  } catch {
    throw new ApiError("Tidak dapat terhubung ke server. Coba lagi nanti.");
  }

  if (response.ok) return response.blob();

  // Error dari Laravel tetap berbentuk JSON
  const data = await response.json().catch(() => null);

  if (isSuspended(response.status, data)) {
    if (token) endSession(data?.message || "Akun kamu sedang disuspend.");
    throw new ApiError(data?.message || "Akun kamu sedang disuspend.", 403);
  }
  if (response.status === 401) {
    if (token) endSession();
    throw new ApiError(data?.message || "Tidak terautentikasi.", 401);
  }
  if (response.status === 403) {
    throw new ApiError(
      data?.message || "Kamu tidak punya izin melihat KTP ini.",
      403,
    );
  }
  if (response.status === 404) {
    throw new ApiError("File KTP tidak ditemukan.", 404);
  }
  if (response.status >= 500) {
    throw new ApiError(
      "Terjadi kesalahan pada server. Coba lagi nanti.",
      response.status,
    );
  }
  throw new ApiError(data?.message || "Permintaan gagal.", response.status);
}
