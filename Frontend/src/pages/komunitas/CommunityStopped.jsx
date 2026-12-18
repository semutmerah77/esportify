import { useEffect, useState } from "react";
import { useLocation, useNavigate, useParams } from "react-router-dom";
import Icon from "../../components/icon";
import CommunityLogo from "../../components/komunitas/CommunityLogo";
import CommunityAppealModal from "../../components/komunitas/CommunityAppealModal";
import CommunitySuccessDialog from "../../components/komunitas/CommunitySuccessDialog";
import { getCommunityStop, isAbort } from "../../services/komunitasApi";
import { shortDate } from "../../utils/shortDate";
import "../../styles/komunitas.css";
import "../../styles/report.css";

// PB-18 (R16.08, R18.08): halaman informasi komunitas Dihentikan.
// Rute: /komunitas/:id/penghentian (dari Komunitas Saya & notifikasi).
function CommunityStopped() {
  const { id } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const known = location.state?.community ?? null; // data kartu dari Komunitas Saya

  const [data, setData] = useState(undefined); // undefined = memuat, null = gagal
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);
  const [appealing, setAppealing] = useState(false);
  const [result, setResult] = useState(null);

  useEffect(() => {
    const ctrl = new AbortController();
    setData(undefined);
    setError("");
    getCommunityStop(id, { signal: ctrl.signal })
      .then((d) => {
        // Banding diterima: komunitas sudah aktif kembali
        if (!d.stopped) {
          navigate(`/komunitas/${id}`, { replace: true });
          return;
        }
        setData(d);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setError(
          err.status === 403
            ? "Halaman ini hanya dapat dilihat oleh anggota komunitas."
            : err.message || "Informasi penghentian gagal dimuat.",
        );
        setData(null);
      });
    return () => ctrl.abort();
  }, [id, reload, navigate]);

  const back = () => {
    if (window.history.length > 1) navigate(-1);
    else navigate("/komunitas-saya");
  };

  const backButton = (
    <button type="button" className="cm-back" onClick={back}>
      <Icon name="chevron-left" size={28} /> Kembali
    </button>
  );

  if (data === undefined) {
    return (
      <div className="cm-page wide">
        {backButton}
        <div className="cm-hero cm-skel" style={{ height: 128 }} />
        <div className="cm-panel cm-skel" style={{ height: 360 }} />
      </div>
    );
  }

  if (data === null) {
    return (
      <div className="cm-page wide">
        {backButton}
        <div className="cm-empty">
          <Icon name="info" size={28} />
          <p>{error}</p>
          <button
            type="button"
            className="cm-btn primary"
            onClick={() => setReload((n) => n + 1)}
          >
            Coba lagi
          </button>
        </div>
      </div>
    );
  }

  const isAdmin = data.role === "admin";
  const appeal = data.appeal;
  const appealStatus = String(appeal?.status ?? "").toLowerCase();
  const community = {
    id: data.id,
    name: data.name || known?.name,
    logo: data.logo ?? known?.logo ?? null,
  };
  // Dari BE; cadangan dari kartu Komunitas Saya
  const purpose = data.purpose || known?.purpose || "";
  const members = data.members ?? (known ? Number(known.members || 0) : null);

  return (
    <div className="cm-page wide">
      {backButton}

      <section className="cm-hero cm-stop-hero">
        <div className="cm-hero-main">
          <CommunityLogo community={community} size={64} />
          <div className="cm-hero-text">
            <h2>{community.name}</h2>
            {purpose && <p>{purpose}</p>}
            <div className="cm-hero-meta">
              {members != null && (
                <b className="green">
                  <Icon name="users-round" size={16} />{" "}
                  {members.toLocaleString("id-ID")} anggota
                </b>
              )}
              <span className="cm-stop-chip">Dihentikan</span>
            </div>
          </div>
        </div>
      </section>

      <section className="cm-panel cm-stop">
        <span className="cm-stop-ic">
          <Icon name="alert" size={24} />
        </span>
        <h3>Komunitas ini telah dihentikan</h3>
        <p className="cm-stop-desc">
          Komunitas dihentikan oleh Admin Platform karena melanggar aturan
          ESPORTIFY. Seluruh posting dan komentar tidak dapat diakses.
        </p>

        <dl className="cm-stop-box">
          <div>
            <dt>Alasan penghentian</dt>
            <dd>{data.reason || "-"}</dd>
          </div>
          <div>
            <dt>Tanggal dihentikan</dt>
            <dd>{data.stoppedAt ? shortDate(data.stoppedAt) : "-"}</dd>
          </div>
        </dl>

        {isAdmin && appeal && (
          <>
            <dl
              className={`cm-stop-box cm-stop-appeal ${appealStatus === "ditolak" ? "no" : "wait"}`}
            >
              <div>
                <dt>Status banding</dt>
                <dd>
                  <span
                    className={`cm-stop-status ${appealStatus === "ditolak" ? "no" : "wait"}`}
                  >
                    {appealStatus === "ditolak"
                      ? "Ditolak"
                      : "Menunggu Peninjauan"}
                  </span>
                </dd>
              </div>
              {(appeal.by || appeal.submittedAt) && (
                <div>
                  <dt>Diajukan oleh</dt>
                  <dd>
                    {appeal.by ? `@${appeal.by}` : ""}
                    {appeal.by && appeal.submittedAt ? " · " : ""}
                    {appeal.submittedAt ? shortDate(appeal.submittedAt) : ""}
                  </dd>
                </div>
              )}
              {appealStatus === "ditolak" && (
                <div className="col">
                  <dt>Alasan penolakan</dt>
                  <dd>{appeal.rejectReason || "-"}</dd>
                </div>
              )}
            </dl>
            <p className="cm-stop-note">
              {appealStatus === "ditolak"
                ? "Keputusan ini bersifat final."
                : "Banding sedang ditinjau oleh Admin Platform."}
            </p>
          </>
        )}

        {isAdmin && !appeal && data.canAppeal && (
          <>
            <p className="cm-stop-note">
              Sebagai Admin Komunitas, kamu dapat mengajukan banding satu kali.
              Banding yang ditolak bersifat final.
            </p>
            <button
              type="button"
              className="cm-btn primary"
              onClick={() => setAppealing(true)}
            >
              Ajukan Banding Komunitas
            </button>
          </>
        )}

        {(!isAdmin || (!appeal && !data.canAppeal)) && (
          <button
            type="button"
            className="cm-btn"
            onClick={() => navigate("/komunitas-saya")}
          >
            Kembali ke Komunitas Saya
          </button>
        )}
      </section>

      {appealing && (
        <CommunityAppealModal
          stop={data}
          onClose={() => setAppealing(false)}
          onSent={(res) => {
            setAppealing(false);
            setResult({
              title: "Banding terkirim",
              message:
                res.message ||
                "Banding komunitas berhasil dikirim dan akan ditinjau Admin Platform.",
            });
            setReload((n) => n + 1);
          }}
          onFail={(message) => {
            setAppealing(false);
            setResult({
              title: "Gagal mengirim banding",
              message,
              tone: "error",
            });
            setReload((n) => n + 1);
          }}
        />
      )}

      {result && (
        <CommunitySuccessDialog
          title={result.title}
          message={result.message}
          tone={result.tone}
          onClose={() => setResult(null)}
        />
      )}
    </div>
  );
}

export default CommunityStopped;
