import { useEffect, useState } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import Icon from "../../components/icon";
import Avatar from "../../components/user/Avatar";
import PageNumbers from "../../components/komunitas/PageNumbers";
import {
  getAppeals,
  getCommunityAppeals,
  getPendingAppealCounts,
  getTournamentAppeals,
  isAbort,
} from "../../services/appealApi";
import { shortDate } from "../../utils/shortDate";
import "../../styles/komunitas.css";
import "../../styles/report.css";

// R18.07: Inbox Banding 3 tab (Akun bawaan, Komunitas, Turnamen), paling lama di atas
const TABS = [
  ["akun", "Akun"],
  ["komunitas", "Komunitas"],
  ["turnamen", "Turnamen"],
];
const LOADERS = {
  akun: getAppeals,
  komunitas: getCommunityAppeals,
  turnamen: getTournamentAppeals,
};
const EMPTY = {
  akun: "Belum ada banding akun yang perlu ditinjau.",
  komunitas: "Belum ada banding komunitas yang perlu ditinjau.",
  turnamen: "Belum ada banding turnamen yang perlu ditinjau.",
};

function AdminAppeals() {
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const tab = TABS.some(([k]) => k === params.get("tab"))
    ? params.get("tab")
    : "akun";

  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [counts, setCounts] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);

  useEffect(() => {
    const ctrl = new AbortController();
    getPendingAppealCounts({ signal: ctrl.signal })
      .then(setCounts)
      .catch(() => {}); // badge gagal dimuat tidak menghalangi halaman
    return () => ctrl.abort();
  }, [reload]);

  useEffect(() => {
    const ctrl = new AbortController();
    setLoading(true);
    setError("");
    LOADERS[tab]({ page, signal: ctrl.signal })
      .then((res) => {
        setData(res);
        setLoading(false);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setError(err.message || "Daftar banding gagal dimuat.");
        setLoading(false);
      });
    return () => ctrl.abort();
  }, [tab, page, reload]);

  const switchTab = (key) => {
    if (key === tab) return;
    setParams(key === "akun" ? {} : { tab: key }, { replace: true });
    setPage(1);
    setData(null);
  };

  const open = (b) => {
    if (tab === "akun") navigate(`/admin/laporan/banding/${b.id}`);
    else navigate(`/admin/laporan/banding/${tab}/${b.id}`);
  };

  const head =
    tab === "komunitas" ? (
      <>
        <span>AKUN PENGAJU</span>
        <span>KOMUNITAS</span>
        <span>DIAJUKAN</span>
      </>
    ) : tab === "turnamen" ? (
      <>
        <span>PENYELENGGARA</span>
        <span>SUMBER</span>
        <span>DIAJUKAN</span>
      </>
    ) : (
      <>
        <span>AKUN</span>
        <span>DIAJUKAN</span>
      </>
    );

  return (
    <div className="lp-page">
      <button
        type="button"
        className="lp-back"
        onClick={() => navigate("/admin/laporan")}
      >
        <Icon name="arrow-left" size={14} /> Kembali ke Laporan
      </button>
      <h1 className="lp-title ab-title">Daftar Banding</h1>

      <div className="ab-tabs" role="tablist">
        {TABS.map(([key, label]) => (
          <button
            key={key}
            type="button"
            role="tab"
            aria-selected={tab === key}
            className={tab === key ? "on" : ""}
            onClick={() => switchTab(key)}
          >
            {label} <i>{counts?.[key] ?? 0}</i>
          </button>
        ))}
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
          {[0, 1, 2].map((n) => (
            <div
              key={n}
              className={`lp-row ab-row ${tab !== "akun" ? "three" : ""}`}
            >
              <span className="lp-skel" />
              <span className="lp-skel short" />
              {tab !== "akun" && <span className="lp-skel short" />}
              <span />
            </div>
          ))}
        </div>
      )}

      {data && data.items.length === 0 && !error && (
        <div className="lp-empty">
          <Icon name="inbox" size={30} />
          <b>{EMPTY[tab]}</b>
        </div>
      )}

      {data && data.items.length > 0 && (
        <div className={`lp-table ${loading ? "busy" : ""}`}>
          <div
            className={`lp-row ab-row head ${tab !== "akun" ? "three" : ""}`}
          >
            {head}
            <span />
          </div>
          {data.items.map((b) => (
            <div
              key={b.id}
              className={`lp-row ab-row ${tab !== "akun" ? "three" : ""}`}
            >
              <span className="lp-name">
                <Avatar src={null} name={b.username} size={32} />
                <b>{b.username}</b>
              </span>
              {tab === "komunitas" && <span>{b.communityName}</span>}
              {tab === "turnamen" && <span>{b.source || "-"}</span>}
              <span className="lp-date">{shortDate(b.submittedAt)}</span>
              <span className="lp-right">
                <button
                  type="button"
                  className="lp-btn small"
                  onClick={() => open(b)}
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

export default AdminAppeals;
