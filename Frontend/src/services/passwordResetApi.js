import { apiRequest } from "./httpClient";

// PB-16: Lupa password dengan kode OTP. Endpoint publik (tanpa token).

// POST /lupa-password/kirim-kode -> pesan selalu sama (email terdaftar maupun tidak)
// 429 -> err.data.sisa_detik
export async function sendResetCode(email) {
  const res = await apiRequest("/lupa-password/kirim-kode", {
    method: "POST",
    body: { email: email.trim() },
  });
  const d = res?.data ?? {};
  return {
    message: res?.message || "",
    resendIn: Number(d.jeda_kirim_ulang_detik ?? 60),
    validMinutes: Number(d.berlaku_menit ?? 10),
  };
}

// POST /lupa-password/verifikasi-kode
// 422 "Kode OTP tidak valid" -> err.data.sisa_percobaan / err.data.kode_hangus (bila BE mengirim)
export async function verifyResetCode(email, code) {
  const res = await apiRequest("/lupa-password/verifikasi-kode", {
    method: "POST",
    body: { email: email.trim(), kode: code },
  });
  return { message: res?.message || "" };
}

// POST /lupa-password/reset
export async function resetPassword(email, code, password, confirmation) {
  const res = await apiRequest("/lupa-password/reset", {
    method: "POST",
    body: {
      email: email.trim(),
      kode: code,
      password_baru: password,
      konfirmasi_password: confirmation,
    },
  });
  return { message: res?.message || "" };
}
