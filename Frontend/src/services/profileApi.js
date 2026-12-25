import { API_BASE_URL, SKIP_AUTH } from "../config/env";
import { apiRequest } from "./httpClient";
import { mapReportInfo } from "./reportApi";

const wait = (ms = 400) => new Promise((resolve) => setTimeout(resolve, ms));
const API_ORIGIN = API_BASE_URL ? new URL(API_BASE_URL).origin : "";

const skipProfile = {
  id: 0,
  username: "James",
  email: "james123@gmail.com",
  avatar: null,
  bio: "Hallo Bruh!!",
  gender: "Laki-laki",
  trophies: { gold: 3, silver: 1, bronze: 0, won: [] },
};

const toAvatarUrl = (value) => {
  if (!value) return null;

  if (/^(https?:|data:|blob:)/.test(value)) {
    return value;
  }

  const path = String(value)
    .replace(/^\/+/, "")
    .replace(/^(public|storage)\//, "");

  return `${API_ORIGIN}/storage/${path}`;
};

const mapWonTournament = (t) => ({
  id: Number(t.id_turnamen),
  name: t.nama_turnamen ?? "-",
  game: t.game?.nama_game ?? "",
  gameAvatar: t.game?.avatar_url ? toAvatarUrl(t.game.avatar_url) : null,
  squad: t.nama_squad ?? "",
  rankLabel: t.label_peringkat ?? "",
  playedAt: t.jadwal_main ?? null,
});

const mapTrophies = (p) => ({
  gold: Number(p?.gold ?? 0),
  silver: Number(p?.silver ?? 0),
  bronze: Number(p?.bronze ?? 0),
  won: (p?.turnamen_dimenangkan ?? []).map(mapWonTournament),
});

const mapProfile = (d) => {
  const player = d.player ?? {};
  return {
    id: d.id_user ?? d.id,
    username: d.username,
    email: d.email,
    avatar: toAvatarUrl(
      player.avatar_url ?? player.avatar ?? d.avatar_url ?? d.avatar,
    ),
    bio: player.bio ?? d.bio ?? "",
    gender: player.jenis_kelamin ?? d.jenis_kelamin ?? "",
    trophies: mapTrophies(d.piala),
  };
};

export async function getProfile() {
  if (SKIP_AUTH) {
    await wait();
    return { ...skipProfile };
  }
  const response = await apiRequest("/profile");
  return mapProfile(response?.data ?? response);
}

const playerCache = new Map();

export async function getPlayerProfile(id) {
  const key = String(id);
  if (SKIP_AUTH) {
    await wait();
    return {
      id: Number(id),
      username: "Rizky Pratama",
      avatar: null,
      bio: "Bang, ayo mabar!",
      gender: "laki-laki",
      squads: [],
      trophies: { gold: 3, silver: 1, bronze: 2, won: [] },
      isSelf: false,
    };
  }

  const response = await apiRequest(`/players/${key}/profil`);
  const d = response?.data ?? response;
  const data = {
    id: d.id_player,
    username: d.username ?? "-",
    avatar: toAvatarUrl(d.avatar_url),
    bio: d.bio ?? "",
    gender: String(d.jenis_kelamin ?? "").toLowerCase(),
    squads: (d.squad ?? []).map((s) => ({
      id: s.id_squad,
      code: s.kode_squad ?? "",
      name: s.nama_squad ?? "-",
      logo: s.logo_url ?? "",
    })),
    trophies: mapTrophies(d.piala),
    isSelf: d.profil_sendiri === true,
    userId: d.id_user ?? null,
    report: mapReportInfo(d.laporan),
  };
  playerCache.set(key, data);
  return data;
}

export function updateCachedPlayer(id, patch) {
  const key = String(id);
  const cur = playerCache.get(key);
  if (cur) playerCache.set(key, { ...cur, ...patch });
}

async function putProfile(payload) {
  if (SKIP_AUTH) {
    await wait();
    return null;
  }
  return apiRequest("/profile", { method: "PUT", body: payload });
}

export const updateUsername = (username) => putProfile({ username });

export const updateBio = (bio) => putProfile({ bio });
export const updateGender = (gender) => putProfile({ jenis_kelamin: gender });

export const changePassword = ({
  currentPassword,
  password,
  confirmPassword,
}) =>
  putProfile({
    current_password: currentPassword,
    password,
    password_confirmation: confirmPassword,
  });

export async function uploadAvatar(file) {
  if (SKIP_AUTH) {
    await wait();
    return URL.createObjectURL(file);
  }
  const form = new FormData();
  form.append("_method", "PUT");
  form.append("avatar", file);
  await apiRequest("/profile", { method: "POST", body: form });
  return null;
}

export async function getAdminProfile() {
  if (SKIP_AUTH) {
    await wait();
    return {
      id: 1,
      username: "admin_esportify",
      email: "admin@esportify.com",
      avatar: null,
    };
  }
  const response = await apiRequest("/admin/profile");
  const d = response?.data ?? response;
  return {
    id: d.id_admin,
    userId: d.id_user,
    username: d.username,
    email: d.email,
    avatar: d.avatar_url ?? toAvatarUrl(d.avatar),
  };
}

export async function uploadAdminAvatar(file) {
  if (SKIP_AUTH) {
    await wait();
    return URL.createObjectURL(file);
  }
  const form = new FormData();
  form.append("_method", "PUT");
  form.append("avatar", file);
  await apiRequest("/admin/profile", { method: "POST", body: form });
  return null;
}

async function putAdminProfile(payload) {
  if (SKIP_AUTH) {
    await wait();
    return null;
  }
  return apiRequest("/admin/profile", { method: "PUT", body: payload });
}

export const updateAdminUsername = (username) => putAdminProfile({ username });

export const changeAdminPassword = ({
  currentPassword,
  password,
  confirmPassword,
}) =>
  putAdminProfile({
    current_password: currentPassword,
    password,
    password_confirmation: confirmPassword,
  });
