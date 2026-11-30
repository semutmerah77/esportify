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

// "@username" di dalam teks ditampilkan sebagai chip (tautan profil = PB-07)
export function renderTagged(text) {
  return String(text ?? "")
    .split(/(@[A-Za-z0-9_.]+)/g)
    .map((part, i) =>
      /^@[A-Za-z0-9_.]+$/.test(part) ? (
        <span key={i} className="cm-mention">
          {part}
        </span>
      ) : (
        part
      ),
    );
}
