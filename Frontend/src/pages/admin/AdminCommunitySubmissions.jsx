import { useCallback, useEffect, useMemo, useState } from "react";
import Icon from "../../components/icon";
import PageNumbers from "../../components/komunitas/PageNumbers";
import CommunitySuccessDialog from "../../components/komunitas/CommunitySuccessDialog";
import {
  getAdminSubmissions,
  approveSubmission,
  rejectSubmission,
  isAlreadyProcessed,
  isAbort,
} from "../../services/komunitasApi";
import { shortDate } from "../../utils/shortDate";
import "../../styles/komunitas.css";

const ROWS = 7;
const REASON_MAX = 200;
const REASONS = [
  "Tujuan belum jelas",
  "Melanggar Aturan Esportif",
  "Nama tidak pantas",
  "Komunitas serupa sudah ada",
];
const STATUS_CLASS = { Menunggu: "wait", Disetujui: "ok", Ditolak: "no" };

function AdminCommunitySubmissions() {
  const [items, setItems] = useState(null);
  const [error, setError] = useState("");
  const [query, setQuery] = useState("");
  const [status, setStatus] = useState("all");
  const [page, setPage] = useState(1);
  const [selectedId, setSelectedId] = useState(null);

  const [rejecting, setRejecting] = useState(false);
  const [chip, setChip] = useState("");
  const [other, setOther] = useState("");
  const [confirmOpen, setConfirmOpen] = useState(false);
  const [busy, setBusy] = useState(false);
  const [formError, setFormError] = useState("");
  const [success, setSuccess] = useState(null);

  const load = useCallback(
    async (signal) => {
      setError("");
      try {
        const res = await getAdminSubmissions({
          status: status === "all" ? "" : status,
          signal,
        });
        setItems(res.items);
        setSelectedId((cur) =>
          res.items.some((i) => i.id === cur) ? cur : null,
        );
      } catch (err) {
        if (isAbort(err)) return;
        setError(err.message || "Pengajuan gagal dimuat.");
        setItems((cur) => cur ?? []);
      }
    },
    [status],
  );

  // Ganti filter status: muat ulang dari BE (skeleton tampil sebentar)
  useEffect(() => {
    const ctrl = new AbortController();
    setItems(null);
    load(ctrl.signal);
    return () => ctrl.abort();
  }, [load]);

  const filtered = useMemo(() => {
    const k = query.trim().toLowerCase();
    return (items ?? []).filter(
      (i) =>
        (status === "all" || i.status === status) &&
        (!k || i.name.toLowerCase().includes(k)),
    );
  }, [items, query, status]);

  const lastPage = Math.max(1, Math.ceil(filtered.length / ROWS));
  const rows = filtered.slice((page - 1) * ROWS, page * ROWS);
  const index = filtered.findIndex((i) => i.id === selectedId);
  const selected = index >= 0 ? filtered[index] : null;

  const resetDecision = () => {
    setRejecting(false);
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

  const reason = chip === "Lainnya" ? other.trim() : chip;
  const canReject = reason !== "";

  // Pengajuan tetap tampil di daftar dengan status barunya (Disetujui / Ditolak)
  const updateLocal = (id, updated) => {
    setItems((list) =>
      (list ?? []).map((i) =>
        i.id === id
          ? { ...i, ...updated, submitter: updated.submitter ?? i.submitter }
          : i,
      ),
    );
  };

  // 422 "sudah diproses": muat ulang daftar
  const handleError = (err) => {
    if (isAlreadyProcessed(err)) {
      resetDecision();
      setSuccess({
        title: "Pengajuan sudah diproses",
        message: "Pengajuan ini sudah diproses admin lain. Daftar diperbarui.",
      });
      load();
      return;
    }
    setFormError(
      err.errors?.reason || err.message || "Gagal memproses pengajuan.",
    );
    setConfirmOpen(false);
  };

  const approve = async () => {
    if (!selected || busy) return;
    setBusy(true);
    try {
      const res = await approveSubmission(selected.id);
      updateLocal(selected.id, { ...res.item, status: "Disetujui" });
      resetDecision();
      setSuccess({
        title: "Pengajuan disetujui",
        message: res.message || "Komunitas berhasil dibuat.",
      });
    } catch (err) {
      handleError(err);
    } finally {
      setBusy(false);
    }
  };

  const reject = async () => {
    if (!selected || !canReject || busy) return;
    setBusy(true);
    setFormError("");
    try {
      const res = await rejectSubmission(selected.id, reason);
      updateLocal(selected.id, {
        ...res.item,
        status: "Ditolak",
        reason: res.item.reason || reason,
      });
      resetDecision();
      setSuccess({
        title: "Pengajuan ditolak",
        message: res.message || "Pengaju akan menerima alasan penolakan.",
      });
    } catch (err) {
      handleError(err);
    } finally {
      setBusy(false);
    }
  };

  const loading = items === null;
  const pending = selected?.status === "Menunggu";

  return (
    <div className="cm-page adm">
      <h1 className="cm-title">Pengajuan Komunitas</h1>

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
              <label className="cm-select">
                <span>Status:</span>
                <select
                  value={status}
                  onChange={(e) => {
                    setStatus(e.target.value);
                    setPage(1);
                  }}
                >
                  <option value="all">Semua Status</option>
                  <option value="Menunggu">Menunggu</option>
                  <option value="Disetujui">Disetujui</option>
                  <option value="Ditolak">Ditolak</option>
                </select>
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
                    : status === "all"
                      ? "Belum ada pengajuan komunitas."
                      : status === "Menunggu"
                        ? "Tidak ada pengajuan komunitas yang menunggu."
                        : `Tidak ada pengajuan komunitas dengan status ${status}.`}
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
                <b>{s.name}</b>
                <span>{shortDate(s.submittedAt)}</span>
                <span className="right">
                  <span className={`cm-status ${STATUS_CLASS[s.status] ?? ""}`}>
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
              </dl>

              <div className="cm-detail-body">
                <small>DATA KOMUNITAS YANG DIAJUKAN</small>
                <label>Nama komunitas</label>
                <div className="cm-box strong">{selected.name}</div>
                <label>Tujuan komunitas</label>
                <div className="cm-box">{selected.purpose}</div>
              </div>

              {selected.status === "Ditolak" && selected.reason && (
                <div className="cm-detail-body bordered">
                  <label>Alasan penolakan</label>
                  <div className="cm-box">{selected.reason}</div>
                </div>
              )}

              {pending && rejecting && (
                <div className="cm-detail-body bordered">
                  <label>
                    Alasan penolakan <i className="req">*</i>
                  </label>
                  <div className="cm-chips">
                    {[...REASONS, "Lainnya"].map((r) => (
                      <button
                        key={r}
                        type="button"
                        className={chip === r ? "on" : ""}
                        onClick={() => setChip(r)}
                      >
                        {r}
                      </button>
                    ))}
                  </div>
                  {chip === "Lainnya" && (
                    <>
                      <label>Alasan lainnya</label>
                      <textarea
                        rows={4}
                        maxLength={REASON_MAX}
                        placeholder="Tulis alasan agar pengirim bisa memperbaiki pengajuannya."
                        value={other}
                        onChange={(e) => setOther(e.target.value)}
                      />
                      <em className="cm-count">
                        {other.length}/{REASON_MAX}
                      </em>
                    </>
                  )}
                  {formError && <p className="cm-err block">{formError}</p>}
                </div>
              )}

              {pending && (
                <div className="cm-actions">
                  {rejecting ? (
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
                        className="cm-btn danger solid"
                        disabled={!canReject || busy}
                        onClick={reject}
                      >
                        Kirim penolakan
                      </button>
                    </>
                  ) : (
                    <>
                      <button
                        type="button"
                        className="cm-btn danger"
                        onClick={() => setRejecting(true)}
                      >
                        Tolak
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
                onClick={approve}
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
          onClose={() => setSuccess(null)}
        />
      )}
    </div>
  );
}

export default AdminCommunitySubmissions;
