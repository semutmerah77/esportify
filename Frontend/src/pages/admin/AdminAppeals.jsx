import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import Icon from "../../components/icon";
import Avatar from "../../components/user/Avatar";
import PageNumbers from "../../components/komunitas/PageNumbers";
import { getAppeals, isAbort } from "../../services/appealApi";
import { shortDate } from "../../utils/shortDate";
import "../../styles/komunitas.css";
import "../../styles/report.css";

// PB-14 (F3-US51, R18.07): Inbox Banding, banding Menunggu (paling lama di atas)
function AdminAppeals() {
  const navigate = useNavigate();
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);

  useEffect(() => {
    const ctrl = new AbortController();
    setLoading(true);
    setError("");
    getAppeals({ page, signal: ctrl.signal })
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
  }, [page, reload]);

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
            <div key={n} className="lp-row ab-row">
              <span className="lp-skel" />
              <span className="lp-skel short" />
              <span />
            </div>
          ))}
        </div>
      )}

      {data && data.items.length === 0 && !error && (
        <div className="lp-empty">
          <Icon name="inbox" size={30} />
          <b>{data.message || "Belum ada banding yang perlu ditinjau."}</b>
        </div>
      )}

      {data && data.items.length > 0 && (
        <div className={`lp-table ${loading ? "busy" : ""}`}>
          <div className="lp-row ab-row head">
            <span>AKUN</span>
            <span>DIAJUKAN</span>
            <span />
          </div>
          {data.items.map((b) => (
            <div key={b.id} className="lp-row ab-row">
              <span className="lp-name">
                <Avatar src={null} name={b.username} size={32} />
                <b>{b.username}</b>
              </span>
              <span className="lp-date">{shortDate(b.submittedAt)}</span>
              <span className="lp-right">
                <button
                  type="button"
                  className="lp-btn small"
                  onClick={() => navigate(`/admin/laporan/banding/${b.id}`)}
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
