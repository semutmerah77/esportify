import { useCallback, useEffect, useMemo, useState } from "react";
import { useSearchParams } from "react-router-dom";
import Icon from "../../components/icon";
import PageNumbers from "../../components/komunitas/PageNumbers";
import CommunitySuccessDialog from "../../components/komunitas/CommunitySuccessDialog";
import CommunitySubmissionHistory from "../../components/komunitas/CommunitySubmissionHistory";
import {
  getAdminSubmissions,
  getAdminSubmissionDetail,
  approveSubmission,
  rejectSubmission,
  requestRevision,
  REVISION_REASONS,
  isAlreadyProcessed,
  isAbort,
} from "../../services/komunitasApi";
import { shortDate } from "../../utils/shortDate";
import "../../styles/komunitas.css";

const ROWS = 7;
const NOTE_MAX = 500;
// R11.06: kategori alasan penolakan (nilai dikirim apa adanya ke BE)
const REJECT_REASONS = [
  "Melanggar aturan ESPORTIFY",
  "Mengarah ke kegiatan ilegal",
  "Komunitas yang sama persis sudah ada",
  "Pengajuan spam/tidak serius",
  "Lainnya",
];
const STATUS_CLASS = {
  Menunggu: "wait",
  "Perlu Revisi": "rev",
  Disetujui: "ok",
  Ditolak: "no",
};

// PB-02 + PB-17: tab Pengajuan (hanya Menunggu) dan tab Riwayat
function AdminCommunitySubmissions() {
  const [params, setParams] = useSearchParams();
  const tab = params.get("tab") === "riwayat" ? "riwayat" : "pengajuan";

  const [items, setItems] = useState(null);
  const [pendingCount, setPendingCount] = useState(null);
  const [error, setError] = useState("");
  const [query, setQuery] = useState("");
  const [page, setPage] = useState(1);
  const [selectedId, setSelectedId] = useState(null);
  const [details, setDetails] = useState({}); // id -> detail (riwayat revisi, bisa_diproses)

  const [mode, setMode] = useState(null); // null | "tolak" | "revisi"
  const [chip, setChip] = useState("");
  const [other, setOther] = useState("");
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [formError, setFormError] = useState("");
  const [success, setSuccess] = useState(null);

  const load = useCallback(async (signal) => {
    setError("");
    try {
      // R11.05: BE hanya mengirim pengajuan Menunggu (paling lama di atas)
      const res = await getAdminSubmissions({ signal });
      setItems(res.items);
      setPendingCount(res.pendingCount);
      setSelectedId((cur) =>
        res.items.some((i) => i.id === cur) ? cur : null,
      );
    } catch (err) {
      if (isAbort(err)) return;
      setError(err.message || "Pengajuan gagal dimuat.");
      setItems((cur) => cur ?? []);
    }
  }, []);

  useEffect(() => {
    const ctrl = new AbortController();
    setItems(null);
    load(ctrl.signal);
    return () => ctrl.abort();
  }, [load]);

  const filtered = useMemo(() => {
    const k = query.trim().toLowerCase();
    return (items ?? []).filter((i) => !k || i.name.toLowerCase().includes(k));
  }, [items, query]);

  const lastPage = Math.max(1, Math.ceil(filtered.length / ROWS));
  // Halaman terakhir bisa kosong setelah pengajuan diputuskan
  useEffect(() => {
    if (page > lastPage) setPage(lastPage);
  }, [page, lastPage]);
  const rows = filtered.slice((page - 1) * ROWS, page * ROWS);
  const index = filtered.findIndex((i) => i.id === selectedId);
  const base = index >= 0 ? filtered[index] : null;
  const selected = base ? { ...base, ...(details[base.id] ?? {}) } : null;

  // Detail (riwayat revisi & bisa_diproses) dimuat saat pengajuan dipilih
  useEffect(() => {
    if (!selectedId || details[selectedId]) return undefined;
    const ctrl = new AbortController();
    getAdminSubmissionDetail(selectedId, { signal: ctrl.signal })
      .then((d) => setDetails((all) => ({ ...all, [selectedId]: d })))
      .catch(() => {});
    return () => ctrl.abort();
  }, [selectedId, details]);

  const setTab = (next) => {
    setParams(next === "riwayat" ? { tab: "riwayat" } : {}, { replace: true });
  };

  const resetDecision = () => {
    setMode(null);
    setChip("");
    setOther("");
    setConfirmOpen(false);
    setFormError("");
  };

  const select = (id) => {
    if (busy) return;
    resetDecision();
    setSelectedId(id);
  };

  const move = (dir) => {
    const next = filtered[index + dir];
    if (next) {
      select(next.id);
      setPage(Math.floor((index + dir) / ROWS) + 1);
    }
  };

  const note = other.trim();
  const canSend = chip !== "" && (chip !== "Lainnya" || note !== "");

  // Daftar hanya berisi Menunggu: pengajuan yang sudah diproses dikeluarkan
  const removeLocal = (id) => {
    setItems((list) => (list ?? []).filter((i) => i.id !== id));
    setPendingCount((n) => (n === null ? n : Math.max(0, n - 1)));
    setSelectedId(null);
  };

  const handleError = (err) => {
    if (isAlreadyProcessed(err)) {
      resetDecision();
      setSuccess({
        title: "Pengajuan sudah diproses",
        message: "Pengajuan ini sudah diproses admin lain. Daftar diperbarui.",
        tone: "info",
      });
      load();
      return;
    }
    setFormError(
      err.errors?.reason ||
        err.errors?.note ||
        err.message ||
        "Gagal memproses pengajuan.",
    );
    setConfirmOpen(false);
  };

  const run = async (action) => {
    if (!selected || busy) return;
    setBusy(true);
    setFormError("");
    try {
      let res;
      let title;
      let fallback;
      if (action === "setujui") {
        res = await approveSubmission(selected.id);
        title = "Pengajuan disetujui";
        fallback = "Komunitas berhasil dibuat.";
      } else if (action === "tolak") {
        res = await rejectSubmission(selected.id, chip, note);
        title = "Pengajuan ditolak";
        fallback = "Pengaju akan menerima alasan penolakan.";
      } else {
        res = await requestRevision(selected.id, chip, note);
        title = "Permintaan revisi terkirim";
        fallback =
          "Pengaju akan menerima alasan revisi beserta batas waktunya.";
      }
      removeLocal(selected.id);
      resetDecision();
      setSuccess({ title, message: res.message || fallback });
    } catch (err) {
      handleError(err);
    } finally {
      setBusy(false);
    }
  };

  const loading = items === null;
  const actionable = selected?.status === "Menunggu" && selected.canProcess;
  const reasons = mode === "revisi" ? REVISION_REASONS : REJECT_REASONS;
  const history = selected?.revisionHistory ?? [];

  return (
    <div className="cm-page adm">
      <h1 className="cm-title">Pengajuan Komunitas</h1>

      <div className="cm-adm-tabs" role="tablist">
        <button
          type="button"
          role="tab"
          aria-selected={tab === "pengajuan"}
          className={tab === "pengajuan" ? "on" : ""}
          onClick={() => setTab("pengajuan")}
        >
          Pengajuan
          {pendingCount > 0 && <i className="cm-adm-count">{pendingCount}</i>}
        </button>
        <button
          type="button"
          role="tab"
          aria-selected={tab === "riwayat"}
          className={tab === "riwayat" ? "on" : ""}
          onClick={() => setTab("riwayat")}
        >
          Riwayat
        </button>
      </div>

      {tab === "riwayat" ? (
        <CommunitySubmissionHistory />
      ) : (
        <>
          {error && (
            <div className="cm-banner" role="alert">
              <span>{error}</span>
              <button type="button" className="cm-btn" onClick={() => load()}>
                Coba lagi
              </button>
            </div>
          )}

          <div className="cm-admin-grid">
            <div>
              <div className="cm-table dark">
                <div className="cm-table-tools">
                  <label className="cm-search small">
                    <Icon name="search" size={16} />
                    <input
                      type="text"
                      placeholder="Cari komunitas..."
                      value={query}
                      onChange={(e) => {
                        setQuery(e.target.value);
                        setPage(1);
                      }}
                    />
                  </label>
                </div>

                <div className="cm-row head adm">
                  <span>NAMA KOMUNITAS</span>
                  <span>TANGGAL PENGAJUAN</span>
                  <span className="right">STATUS</span>
                </div>

                {loading &&
                  [0, 1, 2, 3, 4].map((n) => (
                    <div key={n} className="cm-row adm">
                      <span className="cm-skel line" />
                      <span className="cm-skel line" />
                      <span className="cm-skel line short" />
                    </div>
                  ))}

                {!loading && rows.length === 0 && (
                  <div className="cm-empty flat">
                    <p>
                      {query.trim() && items.length > 0
                        ? "Pengajuan tidak ditemukan."
                        : "Tidak ada pengajuan komunitas yang menunggu."}
                    </p>
                  </div>
                )}

                {rows.map((s) => (
                  <button
                    key={s.id}
                    type="button"
                    className={`cm-row adm pick ${s.id === selectedId ? "sel" : ""}`}
                    onClick={() => select(s.id)}
                  >
                    <b>
                      {s.name}
                      {s.revisionLabel && (
                        <em className="cm-rev-label">{s.revisionLabel}</em>
                      )}
                    </b>
                    <span>{shortDate(s.submittedAt)}</span>
                    <span className="right">
                      <span
                        className={`cm-status ${STATUS_CLASS[s.status] ?? ""}`}
                      >
                        <i /> {s.status}
                      </span>
                    </span>
                  </button>
                ))}
              </div>
              <PageNumbers page={page} lastPage={lastPage} onChange={setPage} />
            </div>

            <aside className="cm-detail">
              {!selected ? (
                <>
                  <div className="cm-detail-head">
                    <h3>Tinjau pengajuan</h3>
                  </div>
                  <div className="cm-detail-empty">
                    <span className="cm-lock-ic">
                      <Icon name="clipboard-check" size={22} />
                    </span>
                    <b>Pilih pengajuan untuk ditinjau</b>
                    <p>
                      Klik baris di tabel atau tombol Tinjau untuk melihat
                      detailnya.
                    </p>
                  </div>
                </>
              ) : (
                <>
                  <div className="cm-detail-head">
                    <h3>Tinjau pengajuan</h3>
                    <span
                      className={`cm-status ${STATUS_CLASS[selected.status] ?? ""}`}
                    >
                      <i /> {selected.status}
                    </span>
                  </div>

                  <dl className="cm-meta">
                    <div>
                      <dt>Pengirim</dt>
                      <dd>{selected.submitter?.username ?? "-"}</dd>
                    </div>
                    <div>
                      <dt>Diajukan</dt>
                      <dd>{shortDate(selected.submittedAt)}</dd>
                    </div>
                    {selected.resubmittedAt && (
                      <div>
                        <dt>Diajukan ulang</dt>
                        <dd>{shortDate(selected.resubmittedAt)}</dd>
                      </div>
                    )}
                  </dl>

                  <div className="cm-detail-body">
                    <small>DATA KOMUNITAS YANG DIAJUKAN</small>
                    <label>Nama komunitas</label>
                    <div className="cm-box strong">{selected.name}</div>
                    <label>Tujuan komunitas</label>
                    <div className="cm-box">{selected.purpose}</div>
                  </div>

                  {/* R11.10: alasan revisi sebelumnya tetap dapat dilihat */}
                  {history.length > 0 && (
                    <div className="cm-detail-body bordered">
                      <small>RIWAYAT REVISI</small>
                      <ul className="cm-rev-history">
                        {history.map((h) => (
                          <li key={h.no}>
                            <b>Revisi ke-{h.no}</b>
                            <span>{h.reason}</span>
                            <em>{shortDate(h.requestedAt)}</em>
                          </li>
                        ))}
                      </ul>
                    </div>
                  )}

                  {actionable && mode && (
                    <div className="cm-detail-body bordered">
                      <label>
                        {mode === "revisi"
                          ? "Alasan revisi"
                          : "Alasan penolakan"}{" "}
                        <i className="req">*</i>
                      </label>
                      <div
                        className={`cm-chips ${mode === "revisi" ? "rev" : ""}`}
                      >
                        {reasons.map((r) => (
                          <button
                            key={r}
                            type="button"
                            className={chip === r ? "on" : ""}
                            onClick={() => {
                              setChip(r);
                              setFormError("");
                            }}
                          >
                            {r}
                          </button>
                        ))}
                      </div>
                      {chip === "Lainnya" && (
                        <>
                          <label>
                            Keterangan <i className="req">*</i>
                          </label>
                          <textarea
                            rows={4}
                            maxLength={NOTE_MAX}
                            placeholder={
                              mode === "revisi"
                                ? "Jelaskan bagian yang perlu diperbaiki pengaju."
                                : "Jelaskan alasan penolakan pengajuan ini."
                            }
                            value={other}
                            onChange={(e) => {
                              setOther(e.target.value);
                              setFormError("");
                            }}
                          />
                          <em className="cm-count">
                            {other.length}/{NOTE_MAX}
                          </em>
                        </>
                      )}
                      {formError && <p className="cm-err block">{formError}</p>}
                    </div>
                  )}

                  {actionable && (
                    <div className={`cm-actions ${mode ? "" : "three"}`}>
                      {mode ? (
                        <>
                          <button
                            type="button"
                            className="cm-btn"
                            disabled={busy}
                            onClick={resetDecision}
                          >
                            Batal
                          </button>
                          <button
                            type="button"
                            className={`cm-btn ${mode === "revisi" ? "warn solid" : "danger solid"}`}
                            disabled={!canSend || busy}
                            onClick={() => run(mode)}
                          >
                            {busy
                              ? "Memproses..."
                              : mode === "revisi"
                                ? "Kirim revisi"
                                : "Konfirmasi tolak"}
                          </button>
                        </>
                      ) : (
                        <>
                          <button
                            type="button"
                            className="cm-btn danger"
                            onClick={() => setMode("tolak")}
                          >
                            Tolak
                          </button>
                          <button
                            type="button"
                            className="cm-btn warn"
                            onClick={() => setMode("revisi")}
                          >
                            Revisi
                          </button>
                          <button
                            type="button"
                            className="cm-btn green"
                            onClick={() => setConfirmOpen(true)}
                          >
                            Setujui
                          </button>
                        </>
                      )}
                    </div>
                  )}

                  <div className="cm-nav">
                    <button
                      type="button"
                      className="cm-btn"
                      disabled={index <= 0 || busy}
                      onClick={() => move(-1)}
                    >
                      <Icon name="chevron-left" size={14} /> Sebelumnya
                    </button>
                    <span>
                      {index + 1} dari {filtered.length}
                    </span>
                    <button
                      type="button"
                      className="cm-btn"
                      disabled={index >= filtered.length - 1 || busy}
                      onClick={() => move(1)}
                    >
                      Berikutnya <Icon name="chevron-right" size={14} />
                    </button>
                  </div>
                </>
              )}
            </aside>
          </div>
        </>
      )}

      {confirmOpen && selected && (
        <div
          className="cm-ov"
          onMouseDown={(e) =>
            e.target === e.currentTarget && !busy && setConfirmOpen(false)
          }
        >
          <div className="cm-dialog cm-confirm" role="dialog" aria-modal="true">
            <h3>Setujui pengajuan?</h3>
            <p>
              Komunitas <b>{selected.name}</b> akan dibuat dan pengaju menjadi
              admin komunitas.
            </p>
            <div className="cm-form-actions">
              <button
                type="button"
                className="cm-btn"
                disabled={busy}
                onClick={() => setConfirmOpen(false)}
              >
                Batal
              </button>
              <button
                type="button"
                className="cm-btn green"
                disabled={busy}
                onClick={() => run("setujui")}
              >
                Ya, setujui
              </button>
            </div>
          </div>
        </div>
      )}

      {success && (
        <CommunitySuccessDialog
          title={success.title}
          message={success.message}
          tone={success.tone}
          onClose={() => setSuccess(null)}
        />
      )}
    </div>
  );
}

export default AdminCommunitySubmissions;
