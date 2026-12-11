// Aturan password (registrasi & lupa password): min 8, huruf kapital, angka, simbol
export const PASSWORD_RULE =
  "Password minimal 8 karakter, mengandung huruf kapital, angka, dan simbol.";

// Daftar syarat yang belum terpenuhi
export function passwordMissing(pw = "") {
  const miss = [];
  if (pw.length < 8) miss.push("minimal 8 karakter");
  if (!/[A-Z]/.test(pw)) miss.push("huruf kapital");
  if (!/[0-9]/.test(pw)) miss.push("angka");
  if (!/[^A-Za-z0-9]/.test(pw)) miss.push("simbol");
  return miss;
}

export const isStrongPassword = (pw) => passwordMissing(pw).length === 0;

// "" bila sudah memenuhi; pesan aturan lengkap bila masih kosong
export function passwordProblem(pw = "") {
  if (!pw) return PASSWORD_RULE;
  const miss = passwordMissing(pw);
  return miss.length ? `Password belum memenuhi: ${miss.join(", ")}.` : "";
}
