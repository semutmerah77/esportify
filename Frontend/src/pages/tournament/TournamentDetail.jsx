import { useEffect, useState } from "react";
import { Link, useLocation, useNavigate, useParams } from "react-router-dom";
import Icon from "../../components/icon";
import TournamentInfo from "../../components/tournament/TournamentInfo";
import TournamentStopBanner from "../../components/tournament/TournamentStopBanner";
import { getTournamentDetail } from "../../services/tournamentApi";
import { getRegistrationInfo } from "../../services/tournamentRegApi";
import "../../styles/turnamen-daftar.css";
import "../../styles/tournament-appeal.css";
import AccessDenied from "../../components/common/AccessDenied";
import { isPermissionDenied } from "../../utils/permission";

function TournamentDetail() {
  const { id } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const [state, setState] = useState({
    status: "loading",
    data: null,
    message: "",
  });
  const [reg, setReg] = useState(null);

  const here = `${location.pathname}${location.search}`;

  useEffect(() => {
    let off = false;
    setState({ status: "loading", data: null, message: "" });
    setReg(null);
    getTournamentDetail(id)
      .then((data) => {
        if (!off) setState({ status: "ok", data, message: "" });
      })
      .catch((err) => {
        if (off) return;
        if (err.status === 401) {
          navigate("/login", { replace: true, state: { from: here } });
          return;
        }
        if (isPermissionDenied(err)) {
          setState({ status: "denied", data: null, message: err.message });
          return;
        }
        setState({
          status: "error",
          data: null,
          message:
            err.status === 404
              ? "Turnamen tidak ditemukan."
              : err.message || "Terjadi kesalahan.",
        });
      });
    getRegistrationInfo(id)
      .then((r) => !off && setReg(r))
      .catch(() => {});
    return () => {
      off = true;
    };
  }, [id, here, navigate]);

  const reviewing = state.data?.status === "dalam peninjauan";
  const stopped = state.data?.status === "dihentikan";

  const registerAction = () => {
    if (["dibatalkan", "dihentikan"].includes(state.data?.status)) {
      return (
        <div className="tr-organizer-box">
          <Icon name="lock" size={18} /> Turnamen ini telah{" "}
          {state.data.status === "dihentikan" ? "dihentikan" : "dibatalkan"},
          pendaftaran tidak tersedia.
        </div>
      );
    }

    if (!reg) {
      return (
        <button type="button" className="td-register" disabled>
          <Icon name="user-plus" size={18} /> Daftar Sekarang
        </button>
      );
    }

    if (reviewing && reg.state !== "penyelenggara" && reg.state !== "status") {
      return (
        <div className="tr-detail-action">
          <button type="button" className="td-register" disabled>
            <Icon name="user-plus" size={18} /> Daftar Sekarang
          </button>
          <small className="tr-muted">
            Pendaftaran ditunda selama turnamen ditinjau Admin Platform.
          </small>
        </div>
      );
    }

    if (reg.state === "penyelenggara") {
      return (
        <div className="tr-organizer-box">
          <Icon name="lock" size={18} /> {reg.note}
        </div>
      );
    }

    if (reg.state === "status") {
      return (
        <div className="tr-detail-action">
          {reg.note && <small className="tr-muted">{reg.note}</small>}
          <Link
            className="td-register"
            to={`/pendaftaran/${reg.reg.id_pendaftaran}`}
          >
            Lihat Pendaftaran
          </Link>
        </div>
      );
    }

    return (
      <div className="tr-detail-action">
        <button
          type="button"
          className="td-register"
          disabled={reg.state !== "daftar"}
          onClick={() => navigate(`/turnamen/${id}/daftar`)}
        >
          <Icon name="user-plus" size={18} /> Daftar Sekarang
        </button>
        {reg.note && <small className="tr-muted">{reg.note}</small>}
      </div>
    );
  };

  return (
    <>
      <button type="button" className="d-back" onClick={() => navigate(-1)}>
        <Icon name="chevron-left" size={26} /> Kembali
      </button>
      <h1 className="admin-title">Detail Turnamen</h1>

      {state.status === "denied" && <AccessDenied message={state.message} />}
      {state.status === "error" && (
        <p className="admin-message error" role="alert">
          {state.message}
        </p>
      )}
      {state.status === "ok" && reviewing && reg?.state !== "penyelenggara" && (
        <div className="ta-banner" role="status">
          <Icon name="alert" size={18} />
          <span>
            Turnamen ini sedang ditinjau Admin Platform. Pendaftaran dan
            aktivitas turnamen ditunda sampai peninjauan selesai.
          </span>
        </div>
      )}
      {state.status === "ok" && stopped && (
        <TournamentStopBanner
          info={state.data.stopInfo}
          viewer={reg?.state === "penyelenggara" ? "penyelenggara" : "peserta"}
        />
      )}
      {state.status === "ok" && (
        <TournamentInfo
          d={state.data}
          registered={reg?.filled}
          action={registerAction()}
        />
      )}
    </>
  );
}

export default TournamentDetail;
