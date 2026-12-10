import { Navigate, useLocation, useNavigate } from "react-router-dom";
import AuthShell from "../components/auth/AuthShell";
import Icon from "../components/icon";
import { clearSuspendInfo, readSuspendInfo } from "../services/suspendStore";
import { shortDate } from "../utils/shortDate";
import "../styles/report.css";

// PB-12 (TSK-133, R17.13): halaman informasi suspend saat akun yang disuspend mencoba login.
// Status banding: belum mengajukan / Menunggu / Ditolak. Tombol Ajukan Banding menyusul di PB-14.
function SuspendInfo() {
  const navigate = useNavigate();
  const location = useLocation();
  const info = location.state?.suspend ?? readSuspendInfo();

  // Dibuka langsung tanpa data suspend: kembali ke login
  if (!info) return <Navigate to="/login" replace />;

  const forever = info.selamanya === true || !info.tanggal_berakhir;
  const appeal = info.banding ?? null;
  const appealStatus = String(appeal?.status_banding ?? "").toLowerCase();

  const backToLogin = () => {
    clearSuspendInfo();
    navigate("/login", { replace: true });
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

        <div className="sp-appeal">
          <b>Status banding</b>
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

        <button type="button" className="sp-btn" onClick={backToLogin}>
          Kembali ke Login
        </button>
      </div>
    </AuthShell>
  );
}

export default SuspendInfo;
