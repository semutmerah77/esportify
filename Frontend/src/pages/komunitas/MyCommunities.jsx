import { useCallback, useEffect, useMemo, useState } from "react";
import { useNavigate, useSearchParams } from "react-router-dom";
import Icon from "../../components/icon";
import MyCommunityCard from "../../components/komunitas/MyCommunityCard";
import PageNumbers from "../../components/komunitas/PageNumbers";
import SubmitCommunityModal from "../../components/komunitas/SubmitCommunityModal";
import CommunitySuccessDialog from "../../components/komunitas/CommunitySuccessDialog";
import CommunityRevisionModal from "../../components/komunitas/CommunityRevisionModal";
import RejectedSubmissionModal from "../../components/komunitas/RejectedSubmissionModal";
import {
  checkSubmitForm,
  getMyCommunities,
  getMySubmissions,
  isAbort,
} from "../../services/komunitasApi";
import { shortDate } from "../../utils/shortDate";
import "../../styles/komunitas.css";

const CARDS_PER_PAGE = 6;
const ROWS_PER_PAGE = 6;

const STATUS_CLASS = {
  Menunggu: "wait",
  "Perlu Revisi": "rev",
  Disetujui: "ok",
  Ditolak: "no",
};

function MyCommunities() {
  const navigate = useNavigate();
  const [params, setParams] = useSearchParams();
  const tab = params.get("tab") === "status-pengajuan" ? "status" : "diikuti";

  const [communities, setCommunities] = useState(null);
  const [submissions, setSubmissions] = useState(null);
  const [error, setError] = useState("");
  const [query, setQuery] = useState("");
  const [cardPage, setCardPage] = useState(1);
  const [rowPage, setRowPage] = useState(1);

  const [formOpen, setFormOpen] = useState(false);
  const [revising, setRevising] = useState(null); // pengajuan Perlu Revisi yang direvisi
  const [viewing, setViewing] = useState(null); // detail pengajuan Ditolak
  const [success, setSuccess] = useState(null);
  const [notice, setNotice] = useState(null); // pesan batas pengajuan / error cek form
  const [checking, setChecking] = useState(false);

  // R11.08: cek ke BE sebelum form pengajuan baru dibuka (Menunggu + Perlu Revisi maks 3)
  const openForm = async () => {
    if (checking) return;
    setChecking(true);
    try {
      const res = await checkSubmitForm();
      if (!res.canSubmit) {
        setNotice({
          title: "Batas pengajuan tercapai",
          message:
            res.message ||
            "Kamu sudah memiliki 3 pengajuan komunitas berstatus Menunggu atau Perlu Revisi.",
        });
        return;
      }
      setFormOpen(true);
    } catch (err) {
      setNotice({
        title: "Gagal membuka form",
        message: err.message || "Coba lagi beberapa saat.",
      });
    } finally {
      setChecking(false);
    }
  };

  const load = useCallback(async (signal) => {
    setError("");
    try {
      const [mine, subs] = await Promise.all([
        getMyCommunities({ signal }),
        getMySubmissions({ signal }),
      ]);
      setCommunities(mine.items);
      setSubmissions(subs.items);
    } catch (err) {
      if (isAbort(err)) return;
      setError(err.message || "Data komunitas gagal dimuat.");
      setCommunities((c) => c ?? []);
      setSubmissions((s) => s ?? []);
    }
  }, []);

  useEffect(() => {
    const ctrl = new AbortController();
    load(ctrl.signal);
    return () => ctrl.abort();
  }, [load]);

  // Tautan notifikasi Perlu Revisi: /komunitas-saya?tab=status-pengajuan&revisi={id}
  const revisiParam = params.get("revisi");
  useEffect(() => {
    if (!revisiParam || !submissions) return;
    const target = submissions.find((s) => String(s.id) === revisiParam);
    if (target?.canRevise) setRevising(target);
    else if (target?.status === "Ditolak") setViewing(target);
    setParams({ tab: "status-pengajuan" }, { replace: true });
  }, [revisiParam, submissions, setParams]);

  const setTab = (next) => {
    setParams(next === "status" ? { tab: "status-pengajuan" } : {}, {
      replace: true,
    });
  };

  const filtered = useMemo(() => {
    const k = query.trim().toLowerCase();
    if (!communities) return [];
    return k
      ? communities.filter((c) => c.name.toLowerCase().includes(k))
      : communities;
  }, [communities, query]);

  const cardLast = Math.max(1, Math.ceil(filtered.length / CARDS_PER_PAGE));
  const cards = filtered.slice(
    (cardPage - 1) * CARDS_PER_PAGE,
    cardPage * CARDS_PER_PAGE,
  );

  const rowLast = Math.max(
    1,
    Math.ceil((submissions?.length ?? 0) / ROWS_PER_PAGE),
  );
  const rows = (submissions ?? []).slice(
    (rowPage - 1) * ROWS_PER_PAGE,
    rowPage * ROWS_PER_PAGE,
  );

  const closeForm = () => setFormOpen(false);

  const onSubmitted = (res) => {
    closeForm();
    setSubmissions((list) => [res.item, ...(list ?? [])]);
    setRowPage(1);
    setSuccess({
      title: "Pengajuan terkirim",
      message: res.message || "Pengajuanmu akan ditinjau admin platform.",
    });
  };

  // PB-17: revisi terkirim -> status kembali Menunggu, tombol Revisi hilang
  const onRevised = (res) => {
    const id = revising.id;
    setRevising(null);
    setSubmissions((list) =>
      (list ?? []).map((s) =>
        s.id === id
          ? {
              ...s,
              ...(res.item ?? {}),
              id,
              status: "Menunggu",
              canRevise: false,
              revisionDeadline: "",
            }
          : s,
      ),
    );
    setSuccess({
      title: "Revisi berhasil dikirim",
      message:
        "Pengajuan komunitas kamu akan ditinjau kembali oleh Admin Platform.",
    });
  };

  // Batas revisi terlewati: pengajuan otomatis Ditolak (R11.11), muat ulang daftar
  const onRevisionExpired = (message) => {
    setRevising(null);
    setNotice({
      title: "Batas waktu revisi terlewati",
      message:
        message ||
        "Pengajuan ini otomatis ditolak karena tidak dikirim ulang sebelum batas waktu.",
    });
    load();
  };

  const closeSuccess = () => {
    setSuccess(null);
    setTab("status");
  };

  const loading = communities === null;

  return (
    <div className="cm-page">
      <h1 className="cm-title">Komunitas Saya</h1>

      <div className="cm-tabs" role="tablist">
        <button
          type="button"
          role="tab"
          aria-selected={tab === "diikuti"}
          className={tab === "diikuti" ? "on" : ""}
          onClick={() => setTab("diikuti")}
        >
          Komunitas diikuti
        </button>
        <button
          type="button"
          role="tab"
          aria-selected={tab === "status"}
          className={tab === "status" ? "on" : ""}
          onClick={() => setTab("status")}
        >
          Status pengajuan
        </button>
      </div>

      {error && (
        <div className="cm-banner" role="alert">
          <span>{error}</span>
          <button type="button" className="cm-btn" onClick={() => load()}>
            Coba lagi
          </button>
        </div>
      )}

      {tab === "diikuti" && (
        <>
          <div className="cm-toolbar">
            <label className="cm-search">
              <Icon name="search" size={16} />
              <input
                type="text"
                placeholder="Cari komunitas diikuti..."
                value={query}
                onChange={(e) => {
                  setQuery(e.target.value);
                  setCardPage(1);
                }}
              />
            </label>
            <button
              type="button"
              className="cm-btn outline"
              disabled={checking}
              onClick={() => openForm()}
            >
              <Icon name="plus" size={16} /> Buat komunitas
            </button>
          </div>

          <h2 className="cm-sub">Komunitas diikuti</h2>

          {loading ? (
            <div className="cm-grid">
              {[0, 1, 2].map((n) => (
                <div key={n} className="cm-card cm-skel" />
              ))}
            </div>
          ) : filtered.length === 0 ? (
            <div className="cm-empty">
              <Icon name="users-round" size={28} />
              <p>
                {query.trim()
                  ? "Komunitas tidak ditemukan."
                  : "Kamu belum mengikuti komunitas apa pun."}
              </p>
              {!query.trim() && (
                <button
                  type="button"
                  className="cm-btn primary"
                  onClick={() => navigate("/komunitas")}
                >
                  Cari komunitas
                </button>
              )}
            </div>
          ) : (
            <>
              <div className="cm-grid">
                {cards.map((c) => (
                  <MyCommunityCard
                    key={c.id}
                    community={c}
                    onOpen={() =>
                      c.status === "Dihentikan"
                        ? navigate(`/komunitas/${c.id}/penghentian`, {
                            state: { community: c },
                          })
                        : navigate(`/komunitas/${c.id}`, {
                            state: { communityFrom: "mine" },
                          })
                    }
                  />
                ))}
              </div>
              <PageNumbers
                page={cardPage}
                lastPage={cardLast}
                onChange={setCardPage}
              />
            </>
          )}
        </>
      )}

      {tab === "status" && (
        <>
          <h2 className="cm-sub">Status Pengajuan Komunitas</h2>

          <div className="cm-table">
            <div className="cm-row head">
              <span>NAMA KOMUNITAS</span>
              <span>TANGGAL DIAJUKAN</span>
              <span>STATUS</span>
              <span />
            </div>

            {loading &&
              [0, 1, 2, 3].map((n) => (
                <div key={n} className="cm-row">
                  <span className="cm-skel line" />
                  <span className="cm-skel line" />
                  <span className="cm-skel line short" />
                  <span />
                </div>
              ))}

            {!loading && rows.length === 0 && (
              <div className="cm-empty flat">
                <p>Belum ada pengajuan komunitas.</p>
              </div>
            )}

            {rows.map((s) => (
              <div key={s.id} className="cm-row">
                <b>{s.name}</b>
                <span>{shortDate(s.submittedAt)}</span>
                <span className="cm-status-cell">
                  <span className={`cm-status ${STATUS_CLASS[s.status] ?? ""}`}>
                    <i /> {s.status}
                  </span>
                  {s.status === "Perlu Revisi" && s.revisionDeadline && (
                    <small className="cm-rv-deadline">
                      Batas revisi: {shortDate(s.revisionDeadline)}
                    </small>
                  )}
                </span>
                <span className="cm-row-act">
                  {s.canRevise && (
                    <button
                      type="button"
                      className="cm-btn"
                      onClick={() => setRevising(s)}
                    >
                      Revisi
                    </button>
                  )}
                  {s.status === "Ditolak" && (
                    <button
                      type="button"
                      className="cm-btn"
                      onClick={() => setViewing(s)}
                    >
                      Detail
                    </button>
                  )}
                </span>
              </div>
            ))}
          </div>

          <PageNumbers
            page={rowPage}
            lastPage={rowLast}
            onChange={setRowPage}
          />
        </>
      )}

      {formOpen && (
        <SubmitCommunityModal onClose={closeForm} onSubmitted={onSubmitted} />
      )}

      {revising && (
        <CommunityRevisionModal
          submission={revising}
          onClose={() => setRevising(null)}
          onDone={onRevised}
          onExpired={onRevisionExpired}
          onFail={(message) => {
            setRevising(null);
            setNotice({ title: "Form revisi tidak dapat dibuka", message });
            load();
          }}
        />
      )}

      {viewing && (
        <RejectedSubmissionModal
          submission={viewing}
          busy={checking}
          onClose={() => setViewing(null)}
          onCreateNew={() => {
            setViewing(null);
            openForm();
          }}
        />
      )}

      {notice && (
        <CommunitySuccessDialog
          title={notice.title}
          message={notice.message}
          tone="error"
          onClose={() => setNotice(null)}
        />
      )}

      {success && (
        <CommunitySuccessDialog
          title={success.title}
          message={success.message}
          onClose={closeSuccess}
        />
      )}
    </div>
  );
}

export default MyCommunities;
