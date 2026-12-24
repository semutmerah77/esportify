import { API_BASE_URL } from "../config/env";
import * as tokenStorage from "./tokenStorage";
import { homeCache } from "./homeCache";
import { PERMISSION_DENIED_EVENT } from "../utils/permission";
import { ADMIN_LOCKED_EVENT } from "../utils/priority";

export class ApiError extends Error {
  constructor(message, status = 0, fields = {}, data = null, code = null) {
    super(message);
    this.name = "ApiError";
    this.status = status;
    this.fields = fields;
    this.data = data;
    this.code = code;
  }
}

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
    notice = "";
  }
  if (!PUBLIC_PATHS.includes(window.location.pathname)) {
    window.location.assign("/login");
  }
}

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
    return;
  }
}

const isSuspended = (status, data) =>
  status === 403 && data?.kode === "akun_disuspend";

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

        ...(body && !isForm ? { "Content-Type": "application/json" } : {}),
      },
      body: body ? (isForm ? body : JSON.stringify(body)) : undefined,
      keepalive,
      signal,
    });
  } catch (e) {
    if (e?.name === "AbortError") throw e;
    throw new ApiError("Tidak dapat terhubung ke server. Coba lagi nanti.");
  }

  const data = await response.json().catch(() => null);

  if (response.ok) {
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
    if (sessionToken) endSession();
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
  if (
    response.status === 403 &&
    data?.kode === "tidak_punya_permission" &&
    sessionToken
  ) {
    window.dispatchEvent(new CustomEvent(PERMISSION_DENIED_EVENT));
  }
  if (response.status === 423 && sessionToken) {
    window.dispatchEvent(new CustomEvent(ADMIN_LOCKED_EVENT));
  }
  throw new ApiError(
    data?.message || "Permintaan gagal.",
    response.status,
    data?.errors || {},
    data?.data ?? null,
    data?.kode ?? null,
  );
}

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
