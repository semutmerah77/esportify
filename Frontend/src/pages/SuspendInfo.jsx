import { useState } from "react";
import { Navigate, useLocation, useNavigate } from "react-router-dom";
import AuthShell from "../components/auth/AuthShell";
import Icon from "../components/icon";
import { clearSuspendInfo, readSuspendInfo } from "../services/suspendStore";
import { shortDate } from "../utils/shortDate";
import "../styles/report.css";
import "../styles/suspend-stopped-tournaments.css";

const mapStoppedTournament = (t, i) => ({
  key: t.id_turnamen ?? i,
  name: t.nama_turnamen ?? t.nama ?? "-",
  reason: t.alasan_penghentian ?? t.alasan ?? "",
});

function SuspendInfo() {
  const navigate = useNavigate();
  const location = useLocation();
  const info = location.state?.suspend ?? readSuspendInfo();
  const [sent, setSent] = useState(location.state?.sent === true);

  if (!info) return <Navigate to="/login" replace />;

  const forever = info.selamanya === true || !info.tanggal_berakhir;
  const appeal = info.banding ?? null;
  const appealStatus = String(appeal?.status_banding ?? "").toLowerCase();
  const tourAppeal = info.banding_turnamen ?? null;
  const tourRejected =
    String(tourAppeal?.status_banding ?? "").toLowerCase() === "ditolak";
  const canAppeal = info.boleh_banding === true;
  const stopped = (info.turnamen_dihentikan ?? []).map(mapStoppedTournament);

  const backToLogin = () => {
    clearSuspendInfo();
    navigate("/login", { replace: true });
  };

  const closeSent = () => {
    setSent(false);
    navigate(location.pathname, { replace: true, state: { suspend: info } });
  };

  return (
    <AuthShell
      heading="Bersainglah di"
      highlight="Level Tertinggi."
      description="Bergabunglah dengan ribuan pemain dan tim yang bertanding di turnamen regional terverifikasi dengan sistem anti-cheat"
    >
      <div className="sp">
        <span className="sp-ic">
          <Icon name="ban" size={20} />
        </span>
        <h2 className="sp-title">Akun Kamu Disuspend</h2>
        <p className="sp-sub">
          Kamu tidak dapat masuk ke ESPORTIFY selama masa suspend.
        </p>

        <dl className="sp-rows">
          <div>
            <dt>Tingkat sanksi</dt>
            <dd>
              <span className="sp-chip red">{info.tingkat_sanksi ?? "-"}</span>
            </dd>
          </div>
          <div>
            <dt>Alasan</dt>
            <dd>
              <span className="sp-chip">{info.alasan || "-"}</span>
            </dd>
          </div>
          <div>
            <dt>Mulai</dt>
            <dd>{info.tanggal_mulai ? shortDate(info.tanggal_mulai) : "-"}</dd>
          </div>
          <div>
            <dt>Berakhir</dt>
            <dd>{forever ? "Permanen" : shortDate(info.tanggal_berakhir)}</dd>
          </div>
        </dl>

        {!forever && (
          <p className="sp-note">
            Akun akan aktif kembali secara otomatis setelah masa suspend
            berakhir.
          </p>
        )}

        {stopped.length > 0 && (
          <div className="sp-stopped">
            <b>Turnamen yang Dihentikan</b>
            <ul className="sp-stopped-list">
              {stopped.map((t) => (
                <li key={t.key}>
                  <span className="sp-stopped-name">{t.name}</span>
                  <p className="sp-stopped-reason">{t.reason || "-"}</p>
                </li>
              ))}
            </ul>
            <p className="sp-stopped-info">
              <Icon name="info" size={14} />
              <span>
                Peserta turnamen akan menghubungi kamu untuk meminta
                pertanggungjawaban.
              </span>
            </p>
          </div>
        )}

        {tourRejected && (
          <div className="sp-appeal">
            <b>Banding turnamen</b>
            <span className="sp-chip red">Ditolak</span>
            <small className="sp-label">Alasan penolakan</small>
            <p className="sp-reason">{tourAppeal.alasan_penolakan || "-"}</p>
          </div>
        )}

        <div className="sp-appeal">
          <b>Status banding akun</b>
          {!appeal && <p className="sp-muted">Belum mengajukan banding</p>}

          {appealStatus === "menunggu" && (
            <>
              <span className="sp-chip blue">Menunggu</span>
              <p className="sp-small">
                Diajukan
                {appeal.tanggal_pengajuan
                  ? ` ${shortDate(appeal.tanggal_pengajuan)}`
                  : ""}
                . Cek kembali halaman ini untuk melihat hasil banding.
              </p>
            </>
          )}

          {appealStatus === "ditolak" && (
            <>
              <span className="sp-chip red">Ditolak</span>
              <small className="sp-label">Alasan penolakan</small>
              <p className="sp-reason">{appeal.alasan_penolakan || "-"}</p>
              <p className="sp-small">
                Banding hanya dapat diajukan satu kali untuk setiap sanksi.
              </p>
            </>
          )}
        </div>

        {canAppeal && (
          <button
            type="button"
            className="sp-btn primary"
            onClick={() =>
              navigate("/akun-disuspend/banding", { state: { suspend: info } })
            }
          >
            Ajukan Banding
          </button>
        )}
        <button
          type="button"
          className={`sp-btn ${canAppeal ? "next" : ""}`}
          onClick={backToLogin}
        >
          Kembali ke Login
        </button>
      </div>

      {sent && (
        <div
          className="sp-ov"
          onMouseDown={(e) => e.target === e.currentTarget && closeSent()}
        >
          <div className="sp-done" role="dialog" aria-modal="true">
            <span className="sp-done-ic">
              <Icon name="check" size={20} />
            </span>
            <h3>Banding terkirim</h3>
            <p>Banding kamu akan ditinjau oleh Admin Platform.</p>
            <button
              type="button"
              className="sp-btn primary"
              onClick={closeSent}
            >
              OK
            </button>
          </div>
        </div>
      )}
    </AuthShell>
  );
}

export default SuspendInfo;
