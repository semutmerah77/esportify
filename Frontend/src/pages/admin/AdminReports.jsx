import { useEffect, useMemo, useState } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import Icon from "../../components/icon";
import PageNumbers from "../../components/komunitas/PageNumbers";
import { FlagIcon, ObjectAvatar } from "../../components/report/ReportBits";
import { getObjectReports, isAbort } from "../../services/reportApi";
import { getPendingAppealCount } from "../../services/appealApi";
import { shortDate } from "../../utils/shortDate";
import "../../styles/komunitas.css";
import "../../styles/report.css";

const TABS = [
  ["turnamen", "Turnamen"],
  ["komunitas", "Komunitas"],
  ["akun", "Akun"],
];
const COLUMN = { turnamen: "TURNAMEN", komunitas: "KOMUNITAS", akun: "AKUN" };
const SEARCH = {
  turnamen: "Cari turnamen...",
  komunitas: "Cari komunitas...",
  akun: "Cari username...",
};

// PB-11: daftar laporan objek (Admin Platform), tab Turnamen / Komunitas / Akun
function AdminReports() {
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const jenis = TABS.some(([k]) => k === params.get("jenis"))
    ? params.get("jenis")
    : "turnamen";

  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [counts, setCounts] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [query, setQuery] = useState("");
  const [reload, setReload] = useState(0);
  const [appealCount, setAppealCount] = useState(0); // PB-14: indikator Inbox Banding

  useEffect(() => {
    const ctrl = new AbortController();
    getPendingAppealCount({ signal: ctrl.signal })
      .then(setAppealCount)
      .catch(() => {}); // indikator gagal dimuat tidak menghalangi halaman
    return () => ctrl.abort();
  }, []);

  useEffect(() => {
    const ctrl = new AbortController();
    setLoading(true);
    setError("");
    getObjectReports(jenis, { page, signal: ctrl.signal })
      .then((res) => {
        setData(res);
        setCounts(res.counts);
        setLoading(false);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setError(err.message || "Laporan gagal dimuat.");
        setLoading(false);
      });
    return () => ctrl.abort();
  }, [jenis, page, reload]);

  const switchTab = (key) => {
    if (key === jenis) return;
    setParams({ jenis: key }, { replace: true });
    setPage(1);
    setQuery("");
    setData(null);
  };

  // Pencarian di halaman yang sedang tampil (kontrak belum punya parameter cari)
  const rows = useMemo(() => {
    const k = query.trim().toLowerCase();
    const list = data?.items ?? [];
    return k
      ? list.filter((r) =>
          `${r.object.name} ${r.object.username ?? ""}`
            .toLowerCase()
            .includes(k),
        )
      : list;
  }, [data, query]);

  const open = (r) =>
    navigate(`/admin/laporan/${jenis}/${r.id}`, {
      state: { lastAt: r.lastAt },
    });

  return (
    <div className="lp-page">
      <h1 className="lp-title">Laporan</h1>
      <p className="lp-sub">
        Tinjau komunitas, turnamen, dan akun yang dilaporkan pengguna.
      </p>

      <div className="lp-toolbar">
        <div className="lp-tabs" role="tablist">
          {TABS.map(([key, label]) => (
            <button
              key={key}
              type="button"
              role="tab"
              aria-selected={jenis === key}
              className={jenis === key ? "on" : ""}
              onClick={() => switchTab(key)}
            >
              {label} <i>{counts?.[key] ?? 0}</i>
            </button>
          ))}
        </div>
        <div className="lp-tools">
          <button
            type="button"
            className="lp-inbox"
            onClick={() => navigate("/admin/laporan/banding")}
          >
            <Icon name="inbox" size={16} /> Inbox Banding
            {appealCount > 0 && <i>{appealCount > 99 ? "99+" : appealCount}</i>}
          </button>
          <label className="lp-search">
            <Icon name="search" size={15} />
            <input
              type="text"
              placeholder={SEARCH[jenis]}
              value={query}
              onChange={(e) => setQuery(e.target.value)}
            />
          </label>
        </div>
      </div>

      {error && (
        <div className="lp-banner" role="alert">
          <span>{error}</span>
          <button
            type="button"
            className="lp-btn ghost"
            onClick={() => setReload((n) => n + 1)}
          >
            Coba lagi
          </button>
        </div>
      )}

      {!data && loading && (
        <div className="lp-table" aria-hidden="true">
          {[0, 1, 2, 3].map((n) => (
            <div key={n} className="lp-row">
              <span className="lp-skel" />
              <span className="lp-skel" />
              <span className="lp-skel short" />
              <span className="lp-skel" />
              <span />
            </div>
          ))}
        </div>
      )}

      {data && rows.length === 0 && !error && (
        <div className="lp-empty">
          <Icon name="shield-check" size={30} />
          <b>
            {query.trim()
              ? "Laporan tidak ditemukan"
              : `Belum ada laporan ${jenis}`}
          </b>
          <p>
            {query.trim()
              ? "Coba gunakan kata kunci lain."
              : `${jenis[0].toUpperCase()}${jenis.slice(1)} akan muncul di sini setelah dilaporkan oleh pengguna.`}
          </p>
        </div>
      )}

      {data && rows.length > 0 && (
        <div className={`lp-table ${loading ? "busy" : ""}`}>
          <div className="lp-row head">
            <span>{COLUMN[jenis]}</span>
            <span>KATEGORI TERBANYAK</span>
            <span>PELAPOR</span>
            <span>LAPORAN TERAKHIR</span>
            <span />
          </div>
          {rows.map((r) => (
            <div key={r.id} className="lp-row">
              <span className="lp-name">
                <ObjectAvatar jenis={jenis} object={r.object} size={32} />
                <b>{r.object.name}</b>
              </span>
              <span>
                {r.topCategory ? (
                  <span className="lp-chip">{r.topCategory}</span>
                ) : (
                  <span className="lp-dash">—</span>
                )}
              </span>
              <span>
                <span className="lp-flag">
                  <FlagIcon /> {r.count}
                </span>
              </span>
              <span className="lp-date">{shortDate(r.lastAt)}</span>
              <span className="lp-right">
                <button
                  type="button"
                  className="lp-btn small"
                  onClick={() => open(r)}
                >
                  Tinjau
                </button>
              </span>
            </div>
          ))}
        </div>
      )}

      {data && (
        <div className="lp-pager">
          <PageNumbers
            page={data.page}
            lastPage={data.lastPage}
            onChange={setPage}
          />
        </div>
      )}
    </div>
  );
}

export default AdminReports;
