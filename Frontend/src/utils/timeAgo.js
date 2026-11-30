const MONTHS = [
  "Jan",
  "Feb",
  "Mar",
  "Apr",
  "Mei",
  "Jun",
  "Jul",
  "Agu",
  "Sep",
  "Okt",
  "Nov",
  "Des",
];

// "2026-11-30 19:12:00" (WIB) -> "Baru saja" / "20 menit lalu" / "2 jam lalu" / "Kemarin, 16.45" / "28 Nov 2026"
export function timeAgo(value, now = Date.now()) {
  const m = /^(\d{4})-(\d{2})-(\d{2})[ T](\d{2}):(\d{2})/.exec(
    String(value ?? ""),
  );
  if (!m) return "";
  const t = new Date(
    `${m[1]}-${m[2]}-${m[3]}T${m[4]}:${m[5]}:00+07:00`,
  ).getTime();
  if (Number.isNaN(t)) return "";
  const min = Math.floor(Math.max(0, now - t) / 60000);
  if (min < 1) return "Baru saja";
  if (min < 60) return `${min} menit lalu`;
  const hour = Math.floor(min / 60);
  if (hour < 24) return `${hour} jam lalu`;
  const day = (ms) => new Date(ms + 7 * 3600000).toISOString().slice(0, 10);
  if (day(t) === day(now - 86400000)) return `Kemarin, ${m[4]}.${m[5]}`;
  return `${Number(m[3])} ${MONTHS[Number(m[2]) - 1]} ${m[1]}`;
}
