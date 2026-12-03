import { Link } from "react-router-dom";

const base = {
  width: 16,
  height: 16,
  viewBox: "0 0 24 24",
  fill: "none",
  stroke: "currentColor",
  strokeWidth: 2,
  strokeLinecap: "round",
  strokeLinejoin: "round",
  "aria-hidden": true,
};

export const ImageIcon = ({ size = 16 }) => (
  <svg {...base} width={size} height={size}>
    <rect x="3" y="3" width="18" height="18" rx="2" />
    <circle cx="9" cy="9" r="2" />
    <path d="m21 15-3.1-3.1a2 2 0 0 0-2.8 0L6 21" />
  </svg>
);

export const CommentIcon = ({ size = 15 }) => (
  <svg {...base} width={size} height={size}>
    <path d="M21 11.5a8.4 8.4 0 0 1-12.4 7.4L3 20.5l1.7-5A8.5 8.5 0 1 1 21 11.5Z" />
  </svg>
);

export const ReplyIcon = ({ size = 13 }) => (
  <svg {...base} width={size} height={size}>
    <path d="M4 5v5a4 4 0 0 0 4 4h11" />
    <path d="m15 10 4 4-4 4" />
  </svg>
);

export const MoreVerticalIcon = ({ size = 16 }) => (
  <svg {...base} width={size} height={size}>
    <circle cx="12" cy="5" r="1" />
    <circle cx="12" cy="12" r="1" />
    <circle cx="12" cy="19" r="1" />
  </svg>
);

export const TrashIcon = ({ size = 15 }) => (
  <svg {...base} width={size} height={size}>
    <path d="M3 6h18" />
    <path d="M8 6V4h8v2" />
    <path d="M19 6l-1 14H6L5 6" />
    <path d="M10 11v5M14 11v5" />
  </svg>
);

export const ShieldIcon = ({ size = 15 }) => (
  <svg {...base} width={size} height={size}>
    <path d="M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6Z" />
  </svg>
);

export const UserMinusIcon = ({ size = 15 }) => (
  <svg {...base} width={size} height={size}>
    <circle cx="9" cy="8" r="4" />
    <path d="M2 21a7 7 0 0 1 14 0" />
    <path d="M17 11h5" />
  </svg>
);

export const CameraIcon = ({ size = 12 }) => (
  <svg {...base} width={size} height={size}>
    <path d="M23 19a2 2 0 0 1-2 2H3a2 2 0 0 1-2-2V8a2 2 0 0 1 2-2h4l2-3h6l2 3h4a2 2 0 0 1 2 2Z" />
    <circle cx="12" cy="13" r="4" />
  </svg>
);

export const FileXIcon = ({ size = 28 }) => (
  <svg {...base} width={size} height={size}>
    <path d="M14 3H7a2 2 0 0 0-2 2v14a2 2 0 0 0 2 2h10a2 2 0 0 0 2-2V8Z" />
    <path d="M14 3v5h5" />
    <path d="m9.5 12.5 5 5m0-5-5 5" />
  </svg>
);

export const FlagIcon = ({ size = 15 }) => (
  <svg {...base} width={size} height={size}>
    <path d="M4 22V4" />
    <path d="M4 4h13l-2 4 2 4H4" />
  </svg>
);

export const ShieldCheckIcon = ({ size = 24 }) => (
  <svg {...base} width={size} height={size}>
    <path d="M12 3 5 6v6c0 4.5 3 7.5 7 9 4-1.5 7-4.5 7-9V6Z" />
    <path d="m9 12 2 2 4-4" />
  </svg>
);

// "@username" hanya menjadi tautan profil bila ada di tag_anggota (R14.08).
// @username lain dan email (a@b.com) tampil sebagai teks biasa.
const MENTION = /(^|[^A-Za-z0-9_.])@([A-Za-z0-9_]+(?:\.[A-Za-z0-9_]+)*)/g;

export function renderTagged(text, tags = []) {
  const src = String(text ?? "");
  const byName = new Map(
    (tags ?? []).map((t) => [String(t.username).toLowerCase(), t]),
  );
  if (byName.size === 0) return src;

  const out = [];
  let last = 0;
  let key = 0;
  let m;
  MENTION.lastIndex = 0;
  while ((m = MENTION.exec(src))) {
    const tag = byName.get(m[2].toLowerCase());
    if (!tag) continue;
    const start = m.index + m[1].length;
    if (start > last) out.push(src.slice(last, start));
    out.push(
      <Link
        key={key++}
        to={`/player/${tag.id}`}
        state={{ area: "komunitas" }}
        className="cm-mention"
      >
        @{m[2]}
      </Link>,
    );
    last = start + m[2].length + 1;
  }
  if (last < src.length) out.push(src.slice(last));
  return out;
}
