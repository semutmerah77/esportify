export const ADMIN_LOCKED_EVENT = "esportify:admin-locked";

const WAITING = ["menunggu verifikasi", "sedang ditinjau"];

export const isWaiting = (status) =>
  WAITING.includes(
    String(status ?? "")
      .trim()
      .toLowerCase(),
  );

export const toMs = (value) => {
  if (!value) return NaN;
  let text = String(value)
    .trim()
    .replace(/(\.\d{3})\d+/, "$1");
  if (/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}(:\d{2})?(\.\d+)?$/.test(text)) {
    text = `${text.replace(" ", "T")}+07:00`;
  }
  return Date.parse(text);
};

export const waitingSince = (s) => s.resubmittedAt || s.createdAt;

export const ageMinutes = (iso, now = Date.now()) => {
  const t = toMs(iso);
  return Number.isNaN(t) ? 0 : Math.max(0, Math.floor((now - t) / 60000));
};

export const deadlineMs = (s) =>
  s.secondsLeft == null || !s.receivedAt
    ? NaN
    : s.receivedAt + s.secondsLeft * 1000;

export const isPastDeadline = (s, now = Date.now()) => {
  const batas = deadlineMs(s);
  return !Number.isNaN(batas) && now >= batas;
};

export const isPriority = (s, now = Date.now()) =>
  isWaiting(s.status) && isPastDeadline(s, now);

let limitText = "";
let cancelLimitText = "";

export const setPriorityLimitText = (text) => {
  if (text) limitText = text;
};
export const priorityLimitText = () => limitText || "batas waktu verifikasi";

export const setCancelLimitText = (text) => {
  if (text) cancelLimitText = text;
};
export const cancellationLimitText = () =>
  cancelLimitText || "batas waktu verifikasi";

export const waitingText = (iso, now = Date.now()) => {
  const m = ageMinutes(iso, now);
  if (m < 60) return `Menunggu ${m} menit`;
  if (m < 1440) return `Menunggu ${Math.floor(m / 60)} jam`;
  return `Menunggu ${Math.floor(m / 1440)} hari`;
};
