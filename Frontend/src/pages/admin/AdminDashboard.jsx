import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import { getDashboardSummary } from "../../services/dashboardApi";
import "../../styles/dashboard.css";

// Ikon kartu (path lucide), lokal agar tidak menambah daftar ikon global
const svg = {
  width: 24,
  height: 24,
  viewBox: "0 0 24 24",
  fill: "none",
  stroke: "currentColor",
  strokeWidth: 2,
  strokeLinecap: "round",
  strokeLinejoin: "round",
  "aria-hidden": true,
};
const ICONS = {
  trophy: (
    <svg {...svg}>
      <path d="M6 9H4.5a2.5 2.5 0 0 1 0-5H6" />
      <path d="M18 9h1.5a2.5 2.5 0 0 0 0-5H18" />
      <path d="M4 22h16" />
      <path d="M10 14.66V17c0 .55-.47.98-.97 1.21C7.85 18.75 7 20.24 7 22" />
      <path d="M14 14.66V17c0 .55.47.98.97 1.21C16.15 18.75 17 20.24 17 22" />
      <path d="M18 2H6v7a6 6 0 0 0 12 0V2Z" />
    </svg>
  ),
  users: (
    <svg {...svg}>
      <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
      <circle cx="9" cy="7" r="4" />
      <path d="M22 21v-2a4 4 0 0 0-3-3.87" />
      <path d="M16 3.13a4 4 0 0 1 0 7.75" />
    </svg>
  ),
  checklist: (
    <svg {...svg}>
      <rect x="3" y="3" width="18" height="18" rx="2" />
      <path d="M7 8h10" />
      <path d="M7 12h4" />
      <path d="m13 15 2 2 3-4" />
    </svg>
  ),
  calendarX: (
    <svg {...svg}>
      <path d="M8 2v4" />
      <path d="M16 2v4" />
      <rect width="18" height="18" x="3" y="4" rx="2" />
      <path d="M3 10h18" />
      <path d="m14 14-4 4" />
      <path d="m10 14 4 4" />
    </svg>
  ),
  userPlus: (
    <svg {...svg}>
      <path d="M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2" />
      <circle cx="9" cy="7" r="4" />
      <path d="M19 8v6" />
      <path d="M22 11h-6" />
    </svg>
  ),
  flag: (
    <svg {...svg}>
      <path d="M4 15s1-1 4-1 5 2 8 2 4-1 4-1V3s-1 1-4 1-5-2-8-2-4 1-4 1z" />
      <path d="M4 22v-7" />
    </svg>
  ),
};

// Ringkasan Platform (kartu besar)
const PLATFORM = [
  {
    key: "tournaments",
    title: "Turnamen Aktif",
    caption: "Turnamen yang masih aktif",
    icon: "trophy",
    tone: "blue",
  },
  {
    key: "activeCommunities",
    title: "Komunitas Aktif",
    caption: "Komunitas yang masih aktif",
    icon: "users",
    tone: "green",
  },
];

// Perlu Ditindaklanjuti (kartu kecil 2 x 2)
const ACTIONS = [
  {
    key: "submissions",
    title: "Pengajuan Turnamen Menunggu",
    caption: "Menunggu verifikasi",
    to: "/admin/pengajuan",
    icon: "checklist",
    tone: "blue",
  },
  {
    key: "cancellations",
    title: "Pengajuan Pembatalan Menunggu",
    caption: "Menunggu persetujuan",
    to: "/admin/pengajuan?tab=pembatalan",
    icon: "calendarX",
    tone: "red",
  },
  {
    key: "communities",
    title: "Pengajuan Komunitas Menunggu",
    caption: "Menunggu persetujuan",
    to: "/admin/komunitas/pengajuan",
    icon: "userPlus",
    tone: "gray",
  },
  {
    key: "reports",
    title: "Laporan Menunggu Tinjauan",
    caption: "Belum ditinjau",
    to: "/admin/laporan",
    icon: "flag",
    tone: "green",
  },
];

// PB-15 (revisi asprak): Dashboard Admin 6 kartu
function AdminDashboard() {
  const navigate = useNavigate();
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);

  useEffect(() => {
    const ctrl = new AbortController();
    setError("");
    setData(null);
    getDashboardSummary({ signal: ctrl.signal })
      .then(setData)
      .catch((err) => {
        if (err?.name === "AbortError") return;
        setError(
          err.status === 403
            ? "Kamu tidak memiliki akses ke Dashboard Admin."
            : err.message || "Ringkasan dashboard gagal dimuat.",
        );
      });
    return () => ctrl.abort();
  }, [reload]);

  const card = (c, size) => {
    const body = (
      <>
        <span className="db-text">
          <span className="db-card-title">{c.title}</span>
          {data ? (
            <b className="db-num">{data[c.key].toLocaleString("id-ID")}</b>
          ) : (
            <span className="db-skel db-skel-num" aria-hidden="true" />
          )}
          <span className="db-cap">{c.caption}</span>
          {c.to && <span className="db-link">Lihat detail →</span>}
        </span>
        <span className={`db-ic ${c.tone}`}>{ICONS[c.icon]}</span>
      </>
    );

    // Ringkasan Platform: hanya informasi, tidak bisa diklik
    if (!c.to)
      return (
        <div key={c.key} className={`db-card ${size} static`}>
          {body}
        </div>
      );

    return (
      <button
        key={c.key}
        type="button"
        className={`db-card ${size}`}
        onClick={() => navigate(c.to)}
      >
        {body}
      </button>
    );
  };

  return (
    <div className="db-page">
      <h1 className="admin-title db-title">Dashboard Admin</h1>
      <p className="db-sub">Ringkasan aktivitas platform ESPORTIFY</p>

      {error ? (
        <div className="db-error" role="alert">
          <p>{error}</p>
          <button type="button" onClick={() => setReload((n) => n + 1)}>
            Coba lagi
          </button>
        </div>
      ) : (
        <>
          <h2 className="db-section">Ringkasan Platform</h2>
          <div className="db-grid">{PLATFORM.map((c) => card(c, "big"))}</div>

          <h2 className="db-section">Perlu Ditindaklanjuti</h2>
          <div className="db-grid">{ACTIONS.map((c) => card(c, "small"))}</div>
        </>
      )}
    </div>
  );
}

export default AdminDashboard;
