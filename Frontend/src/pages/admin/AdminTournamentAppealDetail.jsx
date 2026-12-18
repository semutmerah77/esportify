import { useEffect, useState } from "react";
import { useNavigate, useParams } from "react-router-dom";
import Icon from "../../components/icon";
import Avatar from "../../components/user/Avatar";
import {
  LEVEL_CLASS,
  ProofPreview,
  ResultDialog,
} from "../../components/report/ReportBits";
import {
  acceptTournamentAppeal,
  getTournamentAppealDetail,
  isAbort,
  rejectTournamentAppeal,
} from "../../services/tournamentAppealApi";
import { shortDate } from "../../utils/shortDate";
import "../../styles/report.css";
import "../../styles/tournament-appeal.css";

const MAX_REASON = 500;
const STATUS_CLASS = { menunggu: "blue", diterima: "green", ditolak: "red" };

// PB-19: Tinjau Banding Turnamen — Tolak / Terima
function AdminTournamentAppealDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const [detail, setDetail] = useState(null);
  const [error, setError] = useState({ message: "", status: 0 });
  const [reload, setReload] = useState(0);
  const [dialog, setDialog] = useState(null); // "accept" | "reject"
  const [reason, setReason] = useState("");
  const [reasonError, setReasonError] = useState("");
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState(null);
  const [preview, setPreview] = useState("");

  const toInbox = () => navigate("/admin/laporan/banding?tab=turnamen");

  useEffect(() => {
    const ctrl = new AbortController();
    setError({ message: "", status: 0 });
    getTournamentAppealDetail(id, { signal: ctrl.signal })
      .then(setDetail)
      .catch((err) => {
        if (isAbort(err)) return;
        setDetail(null);
        setError({
          message: err.message || "Banding turnamen gagal dimuat.",
          status: err.status ?? 0,
        });
      });
    return () => ctrl.abort();
  }, [id, reload]);

  const fail = (err, title) => {
    setDialog(null);
    const done = err.status === 404 || err.status === 422;
    setResult({
      tone: "error",
      title,
      text: err.message || "Terjadi kesalahan. Coba lagi.",
      button: done ? "Kembali ke Inbox Banding" : "Tutup",
      back: done,
    });
  };

  const accept = async () => {
    if (busy) return;
    setBusy(true);
    try {
      const res = await acceptTournamentAppeal(id);
      setDialog(null);
      setResult({
        tone: "success",
        title: res.message || "Banding diterima",
        text: `Sanksi dibatalkan${
          res.restored ? ` dan ${res.restored} turnamen dipulihkan` : ""
        }. Penyelenggara menerima notifikasi.`,
        button: "Kembali ke Inbox Banding",
        back: true,
      });
    } catch (err) {
      fail(err, "Gagal menerima banding");
    } finally {
      setBusy(false);
    }
  };

  const reject = async () => {
    if (busy || !reason.trim()) return;
    setBusy(true);
    setReasonError("");
    try {
      const res = await rejectTournamentAppeal(id, reason);
      setDialog(null);
      setResult({
        tone: "info",
        title: res.message || "Banding ditolak",
        text: `Sanksi berlaku${
          res.stopped ? ` dan ${res.stopped} turnamen dihentikan` : ""
        }. Alasan penolakan ditampilkan kepada penyelenggara.`,
        button: "Kembali ke Inbox Banding",
        back: true,
      });
    } catch (err) {
      const f = err.fields?.alasan_penolakan;
      if (err.status === 422 && f) setReasonError(Array.isArray(f) ? f[0] : f);
      else fail(err, "Gagal menolak banding");
    } finally {
      setBusy(false);
    }
  };

  const closeResult = () => {
    const back = result?.back;
    setResult(null);
    if (back) toInbox();
  };

  const backLink = (
    <button type="button" className="lp-back" onClick={toInbox}>
      <Icon name="arrow-left" size={14} /> Kembali ke Inbox Banding
    </button>
  );

  if (!detail) {
    return (
      <div className="lp-page">
        {backLink}
        <h1 className="lp-title ab-title">Tinjau Banding Turnamen</h1>
        {error.message ? (
          <div className="lp-empty">
            <Icon name="inbox" size={30} />
            <b>{error.message}</b>
            {error.status !== 404 && (
              <button
                type="button"
                className="lp-btn ghost"
                onClick={() => setReload((n) => n + 1)}
              >
                Coba lagi
              </button>
            )}
          </div>
        ) : (
          <>
            <div className="lp-card lp-skel" style={{ height: 210 }} />
            <div className="lp-card lp-skel" style={{ height: 320 }} />
          </>
        )}
      </div>
    );
  }

  const s = detail.sanction;
  const status = String(detail.status).toLowerCase();
  const waiting = status === "menunggu";

  return (
    <div className="lp-page">
      {backLink}
      <h1 className="lp-title ab-title">Tinjau Banding Turnamen</h1>

      <section className="lp-card ab-card">
        <div className="ab-user">
          <Avatar src={null} name={detail.username} size={36} />
          <b>{detail.username}</b>
          {s.level && (
            <span className={`lp-lv ${LEVEL_CLASS[s.level] ?? ""}`}>
              {s.level}
            </span>
          )}
        </div>
        <dl className="ab-rows">
          <div>
            <dt>Alasan sanksi</dt>
            <dd>{s.reason || "-"}</dd>
          </div>
          <div>
            <dt>Sumber</dt>
            <dd>{s.source || "-"}</dd>
          </div>
          {s.deadline && (
            <div>
              <dt>Batas banding</dt>
              <dd>{shortDate(s.deadline)}</dd>
            </div>
          )}
          <div>
            <dt>Status banding</dt>
            <dd>
              <span className={`ab-chip ${STATUS_CLASS[status] ?? ""}`}>
                {detail.status || "-"}
              </span>
            </dd>
          </div>
        </dl>
        {detail.tours.length > 0 && (
          <>
            <h3 className="ab-h">Turnamen terdampak</h3>
            <ul className="ta-tours">
              {detail.tours.map((t) => (
                <li key={t.id}>
                  <Icon name="trophy" size={15} />
                  <b>{t.name}</b>
                  <span className="ta-chip">{t.status || "-"}</span>
                </li>
              ))}
            </ul>
          </>
        )}
      </section>

      <section className="lp-card ab-card">
        <h3 className="ab-h">Isi banding</h3>
        <dl className="ab-rows">
          <div>
            <dt>Email pengirim</dt>
            <dd>{detail.email || "-"}</dd>
          </div>
          <div>
            <dt>Username</dt>
            <dd>{detail.username}</dd>
          </div>
          <div>
            <dt>Peran</dt>
            <dd>Penyelenggara Turnamen</dd>
          </div>
          <div>
            <dt>Diajukan</dt>
            <dd>{detail.submittedAt ? shortDate(detail.submittedAt) : "-"}</dd>
          </div>
          <div>
            <dt>Keterangan</dt>
            <dd className="ab-text">{detail.note || "-"}</dd>
          </div>
          <div>
            <dt>Bukti</dt>
            <dd>
              {detail.proofs.length === 0 ? (
                "-"
              ) : (
                <span className="ab-proofs">
                  {detail.proofs.map((p, i) => (
                    <button
                      key={p.id ?? i}
                      type="button"
                      aria-label={`Lihat bukti ${i + 1}`}
                      title="Lihat foto"
                      onClick={() => setPreview(p.url)}
                    >
                      <Icon name="image" size={20} />
                      <img
                        src={p.url}
                        alt={`Bukti ${i + 1}`}
                        loading="lazy"
                        onError={(e) =>
                          (e.currentTarget.style.display = "none")
                        }
                      />
                    </button>
                  ))}
                </span>
              )}
            </dd>
          </div>
          {status === "ditolak" && (
            <div>
              <dt>Alasan penolakan</dt>
              <dd className="ab-text">{detail.rejectReason || "-"}</dd>
            </div>
          )}
        </dl>
      </section>

      {waiting && (
        <>
          <div className="lp-actions">
            <button
              type="button"
              className="lp-btn ghost"
              onClick={() => {
                setReason("");
                setReasonError("");
                setDialog("reject");
              }}
            >
              Tolak
            </button>
            <button
              type="button"
              className="lp-btn approve"
              onClick={() => setDialog("accept")}
            >
              Terima Banding
            </button>
          </div>
          <p className="ab-foot-note">
            Terima: sanksi dibatalkan dan turnamen kembali ke status sebelumnya.
            Tolak: akun disuspend dan turnamen terdampak dihentikan.
          </p>
        </>
      )}

      {dialog === "accept" && (
        <div
          className="lp-ov"
          onMouseDown={(e) =>
            e.target === e.currentTarget && !busy && setDialog(null)
          }
        >
          <div className="lp-dialog ab-dialog" role="dialog" aria-modal="true">
            <h3>Terima banding?</h3>
            <p>
              Sanksi untuk {detail.username} dibatalkan dan turnamen terdampak
              kembali ke status sebelumnya.
            </p>
            <div className="lp-foot">
              <button
                type="button"
                className="lp-btn ghost"
                disabled={busy}
                onClick={() => setDialog(null)}
              >
                Batal
              </button>
              <button
                type="button"
                className="lp-btn approve"
                disabled={busy}
                onClick={accept}
              >
                {busy ? "Memproses..." : "Terima Banding"}
              </button>
            </div>
          </div>
        </div>
      )}

      {dialog === "reject" && (
        <div
          className="lp-ov"
          onMouseDown={(e) =>
            e.target === e.currentTarget && !busy && setDialog(null)
          }
        >
          <div className="lp-dialog ab-dialog" role="dialog" aria-modal="true">
            <h3>Tolak banding?</h3>
            <p>
              Akun {detail.username} disuspend dan turnamen terdampak
              dihentikan. Keputusan ini bersifat final.
            </p>
            <label className="lp-label" htmlFor="ta-reason">
              Alasan penolakan <i>*</i>
            </label>
            <textarea
              id="ta-reason"
              className="lp-note ab-reason"
              value={reason}
              maxLength={MAX_REASON}
              placeholder="Tuliskan alasan penolakan banding..."
              aria-invalid={Boolean(reasonError)}
              onChange={(e) => {
                setReason(e.target.value);
                setReasonError("");
              }}
            />
            <small className="lp-count">
              {reason.length}/{MAX_REASON}
            </small>
            {reasonError ? (
              <p className="lp-err ab-hint">{reasonError}</p>
            ) : (
              <p className="ab-hint">
                Alasan ditampilkan kepada penyelenggara di halaman suspend.
              </p>
            )}
            <div className="lp-foot">
              <button
                type="button"
                className="lp-btn ghost"
                disabled={busy}
                onClick={() => setDialog(null)}
              >
                Batal
              </button>
              <button
                type="button"
                className="lp-btn danger"
                disabled={busy || !reason.trim()}
                onClick={reject}
              >
                {busy ? "Memproses..." : "Konfirmasi"}
              </button>
            </div>
          </div>
        </div>
      )}

      {preview && <ProofPreview url={preview} onClose={() => setPreview("")} />}

      {result && (
        <ResultDialog
          tone={result.tone}
          title={result.title}
          text={result.text}
          button={result.button}
          onClose={closeResult}
        />
      )}
    </div>
  );
}

export default AdminTournamentAppealDetail;
