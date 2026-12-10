import { useEffect, useState } from "react";
import { useNavigate, useOutletContext } from "react-router-dom";
import { useAuth } from "../../context/AuthContext";
import { getDashboardSummary } from "../../services/dashboardApi";
import "../../styles/dashboard.css";

// Ikon kartu (path lucide), lokal agar tidak menambah daftar ikon global
const svg = {
  width: 22,
  height: 22,
  viewBox: "0 0 24 24",
  fill: "none",
  stroke: "currentColor",
  strokeWidth: 2,
  strokeLinecap: "round",
  strokeLinejoin: "round",
  "aria-hidden": true,
};
const ICONS = {
  file: (
    <svg {...svg}>
      <path d="M15 2H6a2 2 0 0 0-2 2v16a2 2 0 0 0 2 2h12a2 2 0 0 0 2-2V7Z" />
      <path d="M14 2v4a2 2 0 0 0 2 2h4" />
      <path d="M10 9H8" />
      <path d="M16 13H8" />
      <path d="M16 17H8" />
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
  community: (
    <svg {...svg}>
      <circle cx="12" cy="7" r="3" />
      <path d="M5 21v-2a4 4 0 0 1 4-4h6a4 4 0 0 1 4 4v2" />
      <path d="M3 21h18" />
    </svg>
  ),
  flag: (
    <svg {...svg}>
      <path d="M4 22V4" />
      <path d="M4 4h13l-2 4 2 4H4" />
    </svg>
  ),
};

const CARDS = [
  {
    key: "submissions",
    tone: "blue",
    title: "Pengajuan Turnamen",
    caption: "Menunggu verifikasi",
    link: "Lihat pengajuan",
    to: "/admin/pengajuan",
    icon: "file",
  },
  {
    key: "cancellations",
    tone: "amber",
    title: "Pengajuan Pembatalan",
    caption: "Menunggu keputusan",
    link: "Lihat pembatalan",
    to: "/admin/pengajuan?tab=pembatalan",
    icon: "calendarX",
  },
  {
    key: "communities",
    tone: "purple",
    title: "Pengajuan Komunitas",
    caption: "Menunggu persetujuan",
    link: "Lihat pengajuan",
    to: "/admin/komunitas/pengajuan",
    icon: "community",
  },
  {
    key: "reports",
    tone: "red",
    title: "Laporan Menunggu",
    caption: "Menunggu tinjauan",
    link: "Lihat laporan",
    to: "/admin/laporan",
    icon: "flag",
  },
];

// "Rabu, 10 Desember 2026" (WIB)
const todayText = () =>
  new Date().toLocaleDateString("id-ID", {
    weekday: "long",
    day: "numeric",
    month: "long",
    year: "numeric",
    timeZone: "Asia/Jakarta",
  });

// PB-15 (F3-US53, R19.02): Dashboard Admin, 4 angka yang menunggu tindak lanjut
function AdminDashboard() {
  const navigate = useNavigate();
  const { user } = useAuth();
  const { adminProfile } = useOutletContext() ?? {};
  const [data, setData] = useState(null);
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);

  useEffect(() => {
    const ctrl = new AbortController();
    setError("");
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

  const name = adminProfile?.username || user?.username || "Admin";
  const total = data
    ? data.submissions + data.cancellations + data.communities + data.reports
    : null;

  return (
    <div className="db-page">
      <h1 className="admin-title db-title">Dashboard</h1>

      <section className="db-hero">
        <div>
          <h2>Selamat datang, {name}</h2>
          <p>{todayText()}</p>
        </div>
        <div className="db-hero-total">
          {total === null && !error ? (
            <span className="db-skel db-skel-total" aria-hidden="true" />
          ) : (
            <b>{total === null ? "-" : total.toLocaleString("id-ID")}</b>
          )}
          <small>perlu ditindaklanjuti</small>
        </div>
      </section>

      <p className="db-label">PERLU DITINDAKLANJUTI</p>

      {error && (
        <div className="db-error" role="alert">
          <span>{error}</span>
          <button type="button" onClick={() => setReload((n) => n + 1)}>
            Coba lagi
          </button>
        </div>
      )}

      <div className="db-grid">
        {CARDS.map((c) => (
          <button
            key={c.key}
            type="button"
            className={`db-card ${c.tone}`}
            onClick={() => navigate(c.to)}
          >
            <span className="db-card-ic">{ICONS[c.icon]}</span>
            <span className="db-card-title">{c.title}</span>
            {data || error ? (
              <b className="db-card-num">
                {data ? data[c.key].toLocaleString("id-ID") : "-"}
              </b>
            ) : (
              <span className="db-skel db-skel-num" aria-hidden="true" />
            )}
            <span className="db-card-cap">{c.caption}</span>
            <span className="db-card-link">{c.link} →</span>
          </button>
        ))}
      </div>
    </div>
  );
}

export default AdminDashboard;
