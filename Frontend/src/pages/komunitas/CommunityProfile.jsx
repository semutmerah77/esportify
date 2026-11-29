import { useEffect, useState } from "react";
import { useLocation, useNavigate, useParams } from "react-router-dom";
import Icon from "../../components/icon";
import CommunityLogo from "../../components/komunitas/CommunityLogo";
import Avatar from "../../components/user/Avatar";
import CommunitySuccessDialog from "../../components/komunitas/CommunitySuccessDialog";
import { getCommunityProfile, isAbort } from "../../services/komunitasApi";
import "../../styles/komunitas.css";

const MONTHS = [
  "Januari",
  "Februari",
  "Maret",
  "April",
  "Mei",
  "Juni",
  "Juli",
  "Agustus",
  "September",
  "Oktober",
  "November",
  "Desember",
];

// "2026-03-12 09:00:00" -> "12 Maret 2026" (sudah WIB, hanya diformat)
const longDate = (v) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v ?? ""));
  if (!m) return "-";
  return `${Number(m[3])} ${MONTHS[Number(m[2]) - 1]} ${m[1]}`;
};

function CommunityProfile() {
  const { id } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const [data, setData] = useState(undefined); // undefined = memuat, null = tidak ada
  const [error, setError] = useState("");
  const [notice, setNotice] = useState(false);
  const [reload, setReload] = useState(0);

  useEffect(() => {
    const ctrl = new AbortController();
    setData(undefined);
    setError("");
    getCommunityProfile(id, { signal: ctrl.signal })
      .then(setData)
      .catch((err) => {
        if (isAbort(err)) return;
        setError(err.message || "Profil komunitas gagal dimuat.");
        setData(null);
      });
    return () => ctrl.abort();
  }, [id, reload]);

  const back = () => {
    if (window.history.length > 1) navigate(-1);
    else
      navigate(
        location.state?.communityFrom === "mine"
          ? "/komunitas-saya"
          : "/komunitas",
      );
  };

  const header = (
    <>
      <button type="button" className="cm-back" onClick={back}>
        <Icon name="chevron-left" size={28} /> Kembali
      </button>
      <h1 className="cm-title">Profil Komunitas</h1>
    </>
  );

  if (data === undefined) {
    return (
      <div className="cm-page wide">
        {header}
        <div className="cm-hero cm-skel" style={{ height: 150 }} />
        <div className="cm-profile-grid">
          <div className="cm-panel cm-skel" style={{ height: 180 }} />
          <div className="cm-panel cm-skel" style={{ height: 180 }} />
        </div>
      </div>
    );
  }

  if (data === null) {
    return (
      <div className="cm-page wide">
        {header}
        <div className="cm-empty">
          <Icon name="users-round" size={28} />
          <p>{error || "Komunitas tidak ditemukan."}</p>
          {error && (
            <button
              type="button"
              className="cm-btn primary"
              onClick={() => setReload((n) => n + 1)}
            >
              Coba lagi
            </button>
          )}
        </div>
      </div>
    );
  }

  const m = data.membership;
  const kicked = m.status === "dikeluarkan";
  const member = m.status === "anggota";

  // Gabung = PB-04. Sementara: tamu -> login, bukan anggota -> pemberitahuan.
  const join = () => {
    if (m.status === "tamu") navigate("/login");
    else setNotice(true);
  };

  const joinButton = (cls = "") => {
    if (kicked) {
      return (
        <button type="button" className={`cm-btn disabled ${cls}`} disabled>
          <Icon name="ban" size={15} /> Tidak dapat bergabung
        </button>
      );
    }
    if (member) {
      return (
        <span className={`cm-role is-admin ${cls}`}>
          {m.role === "Admin" ? "Admin" : "Anggota"}
        </span>
      );
    }
    return (
      <button type="button" className={`cm-btn primary ${cls}`} onClick={join}>
        <Icon name="plus" size={16} /> Gabung
      </button>
    );
  };

  return (
    <div className="cm-page wide">
      {header}

      <section className="cm-hero">
        <div className="cm-hero-main">
          <CommunityLogo community={data} size={88} />
          <div className="cm-hero-text">
            <h2>{data.name}</h2>
            <p>{data.purpose}</p>
          </div>
          <div className="cm-hero-act">{joinButton()}</div>
        </div>
        {kicked && m.message && (
          <div className="cm-alert" role="alert">
            <Icon name="info" size={15} /> {m.message}
          </div>
        )}
      </section>

      <div className="cm-profile-grid">
        <div className="cm-col">
          <section className="cm-panel">
            <h3>Tentang Komunitas</h3>
            {data.description ? (
              <p className="cm-about">{data.description}</p>
            ) : (
              <p className="cm-about muted">
                Admin belum menambahkan deskripsi.
              </p>
            )}
          </section>

          <section className="cm-panel">
            <h3>Posting</h3>
            <div className="cm-locked">
              <span className="cm-lock-ic">
                <Icon name="lock" size={24} />
              </span>
              <b>Posting hanya untuk anggota</b>
              <p>
                {kicked
                  ? "Kamu tidak dapat bergabung kembali ke komunitas ini."
                  : member
                    ? "Posting komunitas akan tampil di sini."
                    : "Gabung ke komunitas ini untuk melihat dan membuat posting."}
              </p>
              {!kicked && !member && joinButton()}
            </div>
          </section>
        </div>

        <div className="cm-col">
          <section className="cm-panel">
            <h3>Info Komunitas</h3>
            <ul className="cm-info">
              <li>
                <span className="cm-info-ic green">
                  <Icon name="user" size={15} />
                </span>
                <b className="green">
                  {data.members.toLocaleString("id-ID")} anggota
                </b>
              </li>
              <li>
                <span className="cm-info-ic">
                  <Icon name="calendar" size={15} />
                </span>
                Dibuat {longDate(data.createdAt)}
              </li>
              <li>
                <span className="cm-info-ic">
                  <Icon name="user-check" size={15} />
                </span>
                Oleh @{data.creator?.username ?? "-"}
              </li>
            </ul>
          </section>

          <section className="cm-panel">
            <h3>Admin Komunitas</h3>
            <ul className="cm-admins">
              {data.admins.map((a) => (
                <li key={a.id}>
                  <Avatar src={a.avatar} name={a.username} size={40} />
                  <div>
                    <b>@{a.username}</b>
                    <small>Admin Komunitas</small>
                  </div>
                </li>
              ))}
            </ul>
          </section>
        </div>
      </div>

      {notice && (
        <CommunitySuccessDialog
          title="Segera hadir"
          message="Fitur bergabung ke komunitas sedang disiapkan."
          onClose={() => setNotice(false)}
        />
      )}
    </div>
  );
}

export default CommunityProfile;
