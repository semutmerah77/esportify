import { USE_MOCK } from "../config/env";
import { ApiError, apiRequest } from "./httpClient";
import { mockRegister } from "./mock/authMock";
import { getToken, setToken, clearToken } from "./tokenStorage";
import { clearLoginAppeal, saveLoginAppeal } from "./tournamentAppealApi";

export async function register({
  username,
  email,
  password,
  confirmPassword,
  agree,
}) {
  const payload = {
    username,
    email,
    password,
    password_confirmation: confirmPassword,
    setuju_ketentuan: agree === true,
  };
  if (USE_MOCK) return mockRegister(payload);
  return apiRequest("/register", { method: "POST", body: payload });
}

export async function login({ email, password }) {
  if (USE_MOCK) {
    throw new ApiError("Login membutuhkan backend. Set VITE_USE_MOCK=false.");
  }

  const response = await apiRequest("/login", {
    method: "POST",
    body: { email, password },
  });

  const token =
    response?.token ??
    response?.access_token ??
    response?.data?.token ??
    response?.data?.access_token;

  if (!token) {
    throw new ApiError(
      "Login berhasil tetapi token tidak ditemukan di response server.",
    );
  }
  setToken(token);
  saveLoginAppeal(response?.data?.masa_banding_turnamen ?? null);
  return response;
}

export async function logout() {
  try {
    if (!USE_MOCK && getToken()) {
      await apiRequest("/logout", { method: "POST" });
    }
  } finally {
    clearToken();
    clearLoginAppeal();
  }
}

const mapUser = (u) => ({
  id: u.id_user,
  username: u.username,
  email: u.email,
  roles: Array.isArray(u.roles) ? u.roles : [],
  permissions: Array.isArray(u.permissions) ? u.permissions : null,
});

export async function getCurrentUser() {
  if (USE_MOCK || !getToken()) return null;
  try {
    const response = await apiRequest("/user");
    return mapUser(response.data);
  } catch (err) {
    if (err.status === 401) {
      clearToken();
      return null;
    }
    throw err;
  }
}
