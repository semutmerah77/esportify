import { useEffect, useState } from "react";
import { useLocation, useNavigate, useParams } from "react-router-dom";
import Icon from "../../components/icon";
import PageNumbers from "../../components/komunitas/PageNumbers";
import StopObjectDialog from "../../components/report/StopObjectDialog";
import SanctionDialog from "../../components/report/SanctionDialog";
import {
  LEVEL_CLASS,
  ObjectAvatar,
  ProofPreview,
  ResultDialog,
} from "../../components/report/ReportBits";
import {
  getObjectReportDetail,
  isAbort,
  rejectObjectReports,
  stopObject,
} from "../../services/reportApi";
import { shortDate } from "../../utils/shortDate";
import "../../styles/komunitas.css";
import "../../styles/report.css";

const JENIS = ["komunitas", "turnamen", "akun"];
const LABEL = { komunitas: "Komunitas", turnamen: "Turnamen", akun: "Akun" };

const latest = (list) =>
  list.reduce((max, r) => (r.createdAt > max ? r.createdAt : max), "");

function ReportTable({ title, reports, onPreview }) {
  return (
    <section className="lp-card lp-list">
      <h3>{title}</h3>
      <div className="lp-scroll">
        <table className="lp-tbl">
          <thead>
            <tr>
              <th>PELAPOR</th>
              <th>KATEGORI</th>
              <th>KETERANGAN</th>
              <th>BUKTI</th>
              <th className="right">TANGGAL</th>
            </tr>
          </thead>
          <tbody>
            {reports.map((r) => (
              <tr key={r.id}>
                <td>
                  <b>@{r.reporter?.username ?? "-"}</b>
                </td>
                <td>
                  <span className="lp-chip">{r.category}</span>
                </td>
                <td className="lp-note-cell" title={r.note || undefined}>
                  {r.note || "—"}
                </td>
                <td>
                  {r.proofs.length === 0 ? (
                    "—"
                  ) : (
                    <span className="lp-proofs">
                      {r.proofs.map((p, i) => (
                        <button
                          key={p.id ?? i}
                          type="button"
                          aria-label={`Lihat bukti ${i + 1}`}
                          title="Lihat foto"
                          onClick={() => onPreview(p.url)}
                        >
                          <Icon name="image" size={13} />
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
                </td>
                <td className="right">{shortDate(r.createdAt)}</td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>
    </section>
  );
}

// PB-11/12: Tinjau laporan satu objek (komunitas / turnamen / akun)
function AdminReportDetail() {
  const { jenis, id } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const [page, setPage] = useState(1);
  const [detail, setDetail] = useState(null);
  const [error, setError] = useState({ message: "", status: 0 });
  const [reload, setReload] = useState(0);
  const [dialog, setDialog] = useState(null); // "stop" | "sanction"
  const [busy, setBusy] = useState(false);
  const [dlgError, setDlgError] = useState("");
  const [result, setResult] = useState(null); // { tone, title, text, chips, back }
  const [preview, setPreview] = useState("");

  const valid = JENIS.includes(jenis);
  const toList = () => navigate(`/admin/laporan?jenis=${jenis}`);

  useEffect(() => {
    if (!valid) return undefined;
    const ctrl = new AbortController();
    setError({ message: "", status: 0 });
    getObjectReportDetail(jenis, id, { page, signal: ctrl.signal })
      .then(setDetail)
      .catch((err) => {
        if (isAbort(err)) return;
        setDetail(null);
        setError({
          message: err.message || "Laporan gagal dimuat.",
          status: err.status ?? 0,
        });
      });
    return () => ctrl.abort();
  }, [jenis, id, page, reload, valid]);

  // Error tindakan: 422 "sudah ditinjau" / 404 -> kembali ke daftar setelah popup ditutup
  const fail = (err, title) => {
    setDialog(null);
    setBusy(false);
    const done =
      err.status === 404 ||
      (err.status === 422 && /sudah/i.test(err.message || ""));
    setResult({
      tone: "error",
      title,
      text: err.message || "Terjadi kesalahan. Coba lagi.",
      button: done ? "Kembali ke Daftar Laporan" : "Tutup",
      back: done,
    });
  };

  const reject = async () => {
    if (busy) return;
    setBusy(true);
    try {
      await rejectObjectReports(jenis, id);
      setResult({
        tone: "info",
        title: "Laporan ditolak",
        text: `${LABEL[jenis]} ${jenis === "akun" ? "@" : ""}${detail.object.name} tetap aktif. Pelapor tidak menerima notifikasi.`,
        back: true,
      });
    } catch (err) {
      fail(err, "Gagal menolak laporan");
    } finally {
      setBusy(false);
    }
  };

  const stop = async (note, adminIds) => {
    if (busy) return;
    setBusy(true);
    setDlgError("");
    try {
      const res = await stopObject(jenis, id, note, adminIds);
      const d = res.data ?? {};
      setDialog(null);
      if (jenis === "komunitas") {
        const suspended = (d.admin_disuspend ?? []).length;
        const appeal = (d.admin_masa_banding ?? []).length;
        const parts = [];
        if (!Array.isArray(d.admin_disuspend)) {
          parts.push("Seluruh Admin Komunitas telah disuspend.");
        } else {
          if (suspended > 0)
            parts.push(`${suspended} Admin Komunitas telah disuspend.`);
          if (appeal > 0)
            parts.push(
              `${appeal} Admin Komunitas masuk masa banding 7 hari karena menyelenggarakan turnamen aktif.`,
            );
          if (!suspended && !appeal)
            parts.push("Tidak ada Admin Komunitas yang disuspend.");
        }
        parts.push("Pelapor dan anggota komunitas telah menerima notifikasi.");
        setResult({
          tone: "success",
          title: res.message || "Komunitas berhasil dihentikan",
          text: parts.join(" "),
          back: true,
        });
      } else {
        setResult({
          tone: d.masa_banding ? "info" : "success",
          title: res.message || "Turnamen berhasil dihentikan",
          text: d.masa_banding
            ? "Turnamen berstatus Dalam Peninjauan. Penyelenggara diberi waktu 7 hari untuk mengajukan banding. Jika tidak diajukan atau ditolak, akun disuspend dan turnamen dihentikan."
            : "Penyelenggara telah disuspend. Pelapor dan peserta telah menerima notifikasi.",
          back: true,
        });
      }
    } catch (err) {
      const f = err.fields?.keterangan_pelanggaran;
      if (err.status === 422 && f) {
        setDlgError(Array.isArray(f) ? f[0] : f);
        // Kategori bisa berubah jadi "Lainnya": muat ulang agar kolom keterangan muncul
        if (!detail.needNote) setReload((n) => n + 1);
      } else {
        fail(err, "Gagal menghentikan");
      }
    } finally {
      setBusy(false);
    }
  };

  const sanctioned = ({ level, username, appealPeriod, message }) => {
    setDialog(null);
    setResult({
      tone: appealPeriod ? "info" : "success",
      title: appealPeriod
        ? message || "Akun masuk masa banding 7 hari"
        : level === "Peringatan"
          ? "Peringatan berhasil dikirim"
          : "Sanksi berhasil dijatuhkan",
      text: appealPeriod
        ? "Turnamen aktif akun ini berstatus Dalam Peninjauan. Sanksi berlaku jika banding tidak diajukan dalam 7 hari atau ditolak."
        : undefined,
      chips: [
        { label: level, cls: `lv ${LEVEL_CLASS[level] ?? ""}` },
        { label: `@${username}`, cls: "user" },
      ],
      back: true,
    });
  };

  const closeResult = () => {
    const back = result?.back;
    setResult(null);
    if (back) toList();
  };

  const backLink = (
    <button type="button" className="lp-back" onClick={toList}>
      <Icon name="arrow-left" size={14} /> Kembali ke Laporan
    </button>
  );

  if (!valid) {
    return (
      <div className="lp-page">
        {backLink}
        <p className="admin-message error">Jenis laporan tidak dikenal.</p>
      </div>
    );
  }

  if (!detail) {
    return (
      <div className="lp-page">
        {backLink}
        {error.message ? (
          <div className="lp-empty">
            <Icon name="shield-check" size={30} />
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
            <div className="lp-card lp-skel" style={{ height: 160 }} />
            <div className="lp-card lp-skel" style={{ height: 320 }} />
          </>
        )}
      </div>
    );
  }

  const o = detail.object;
  const sub =
    jenis === "komunitas"
      ? `Admin: ${o.admins.map((a) => `@${a.username}`).join(", ") || "-"}`
      : jenis === "turnamen"
        ? `Penyelenggara: ${o.organizer?.username ? `@${o.organizer.username}` : "-"}`
        : `@${o.username}`;
  const lastAt =
    detail.lastAt || location.state?.lastAt || latest(detail.reports);
  const status = String(o.accountStatus || o.status || "").toLowerCase();

  return (
    <div className="lp-page">
      {backLink}

      <section className="lp-card lp-obj">
        <div className="lp-obj-head">
          <ObjectAvatar jenis={jenis} object={o} size={48} />
          <div className="lp-obj-text">
            <h2>
              {o.name}
              {jenis === "akun" && status && (
                <span className={`lp-acc ${status}`}>
                  {status === "aktif" ? "Aktif" : o.accountStatus}
                </span>
              )}
            </h2>
            <p>{sub}</p>
          </div>
          <button
            type="button"
            className="lp-btn small"
            onClick={() => navigate(`/admin/laporan/${jenis}/${id}/objek`)}
          >
            Detail <Icon name="external-link" size={12} />
          </button>
        </div>
        <dl className="lp-stats">
          <div>
            <dt>Jumlah pelapor</dt>
            <dd>{detail.count}</dd>
          </div>
          <div>
            <dt>Kategori terbanyak</dt>
            <dd>{detail.topCategory || "-"}</dd>
          </div>
          <div>
            <dt>Laporan terakhir</dt>
            <dd>{lastAt ? shortDate(lastAt) : "-"}</dd>
          </div>
        </dl>
      </section>

      {jenis === "akun" && detail.sanctions.length > 0 && (
        <section className="lp-card lp-list">
          <h3>Riwayat sanksi</h3>
          <table className="lp-tbl">
            <thead>
              <tr>
                <th>TINGKAT</th>
                <th>ALASAN</th>
                <th>TANGGAL</th>
                <th className="right">OLEH</th>
              </tr>
            </thead>
            <tbody>
              {detail.sanctions.map((s) => (
                <tr key={s.id}>
                  <td>
                    <span className={`lp-lv ${LEVEL_CLASS[s.level] ?? ""}`}>
                      {s.level}
                    </span>
                    {s.status === "Dibatalkan" && (
                      <small className="lp-void">
                        Dibatalkan (banding diterima)
                      </small>
                    )}
                  </td>
                  <td>
                    {s.reason || "-"}
                    {s.source && <small className="lp-src">{s.source}</small>}
                  </td>
                  <td>
                    {s.status === "Menunggu Banding" ? (
                      <>
                        <span className="lp-wait">Menunggu Banding</span>
                        {s.appealDeadline && (
                          <small className="lp-src">
                            Batas {shortDate(s.appealDeadline)}
                          </small>
                        )}
                      </>
                    ) : s.start ? (
                      shortDate(s.start)
                    ) : (
                      "-"
                    )}
                  </td>
                  <td className="right">Admin Platform</td>
                </tr>
              ))}
            </tbody>
          </table>
        </section>
      )}

      <ReportTable
        title={`Daftar laporan (${detail.count})`}
        reports={detail.reports}
        onPreview={setPreview}
      />
      {detail.lastPage > 1 && (
        <div className="lp-pager">
          <PageNumbers
            page={detail.page}
            lastPage={detail.lastPage}
            onChange={setPage}
          />
        </div>
      )}

      {jenis === "akun" && detail.previousReports.length > 0 && (
        <ReportTable
          title={`Laporan sebelumnya (${detail.previousReports.length})`}
          reports={detail.previousReports}
          onPreview={setPreview}
        />
      )}

      <div className="lp-actions">
        <button
          type="button"
          className="lp-btn ghost"
          disabled={busy}
          onClick={reject}
        >
          {busy && !dialog ? "Memproses..." : "Tolak"}
        </button>
        <button
          type="button"
          className="lp-btn danger"
          disabled={busy}
          onClick={() => {
            setDlgError("");
            setDialog(jenis === "akun" ? "sanction" : "stop");
          }}
        >
          {jenis === "akun" ? "Jatuhkan Sanksi" : "Hentikan & Suspend Akun"}
        </button>
      </div>

      {dialog === "stop" && (
        <StopObjectDialog
          detail={detail}
          busy={busy}
          error={dlgError}
          onConfirm={stop}
          onClose={() => setDialog(null)}
        />
      )}

      {dialog === "sanction" && (
        <SanctionDialog
          detail={detail}
          onDone={sanctioned}
          onFail={(err) => fail(err, "Gagal menjatuhkan sanksi")}
          onClose={() => setDialog(null)}
        />
      )}

      {preview && <ProofPreview url={preview} onClose={() => setPreview("")} />}

      {result && (
        <ResultDialog
          tone={result.tone}
          title={result.title}
          text={result.text}
          chips={result.chips}
          button={result.button}
          onClose={closeResult}
        />
      )}
    </div>
  );
}

export default AdminReportDetail;
