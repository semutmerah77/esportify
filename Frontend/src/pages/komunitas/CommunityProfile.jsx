import { useEffect, useRef, useState } from "react";
import {
  useLocation,
  useNavigate,
  useOutletContext,
  useParams,
  useSearchParams,
} from "react-router-dom";
import Icon from "../../components/icon";
import CommunityLogo from "../../components/komunitas/CommunityLogo";
import Avatar from "../../components/user/Avatar";
import CommunitySuccessDialog from "../../components/komunitas/CommunitySuccessDialog";
import LeaveCommunityDialog from "../../components/komunitas/LeaveCommunityDialog";
import CommunityMembers from "../../components/komunitas/CommunityMembers";
import CommunityHome from "../../components/komunitas/CommunityHome";
import { CameraIcon } from "../../components/komunitas/PostIcons";
import { useAuth } from "../../context/AuthContext"; // sesuaikan path bila beda
import {
  getCommunityProfile,
  isAbort,
  joinCommunity,
  getReports,
  leaveCommunity,
  updateCommunityInfo,
} from "../../services/komunitasApi";
import "../../styles/komunitas.css";
import CommunityReports from "../../components/komunitas/CommunityReports";
import ReportObjectDialog from "../../components/report/ReportObjectDialog";
import "../../styles/report.css";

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

// "2026-03-12 09:00:00" -> "12 Maret 2026" (tanggal sudah WIB, hanya diformat)
const longDate = (v) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v ?? ""));
  if (!m) return "-";
  return `${Number(m[3])} ${MONTHS[Number(m[2]) - 1]} ${m[1]}`;
};

// Ikon lokal (belum ada di components/icon)
const svgProps = {
  width: 16,
  height: 16,
  viewBox: "0 0 24 24",
  fill: "none",
  stroke: "currentColor",
  strokeWidth: 2,
  strokeLinecap: "round",
  strokeLinejoin: "round",
  "aria-hidden": true,
};
const DotsIcon = () => (
  <svg {...svgProps}>
    <circle cx="5" cy="12" r="1" />
    <circle cx="12" cy="12" r="1" />
    <circle cx="19" cy="12" r="1" />
  </svg>
);
const FlagIcon = () => (
  <svg {...svgProps}>
    <path d="M4 22V4" />
    <path d="M4 4h13l-2 4 2 4H4" />
  </svg>
);
const PencilIcon = () => (
  <svg {...svgProps} width={13} height={13}>
    <path d="M12 20h9" />
    <path d="M16.5 3.5a2.1 2.1 0 0 1 3 3L7 19l-4 1 1-4Z" />
  </svg>
);

function CommunityProfile() {
  const { id } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const [data, setData] = useState(undefined); // undefined = memuat, null = tidak ada
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);
  const { user } = useAuth();
  const ctx = useOutletContext();
  const [params, setParams] = useSearchParams();
  const [busy, setBusy] = useState(false);
  const [leaving, setLeaving] = useState(false);
  const [menuOpen, setMenuOpen] = useState(false);
  const [editMode, setEditMode] = useState(null); // null = otomatis (deskripsi kosong -> form)
  const [draft, setDraft] = useState("");
  const [result, setResult] = useState(null); // {title,message,tone,after}
  const menuRef = useRef(null);
  const logoRef = useRef(null);
  const [saving, setSaving] = useState(false);
  const [logoBusy, setLogoBusy] = useState(false);
  const [reportCount, setReportCount] = useState(null);
  const [reportingObj, setReportingObj] = useState(false); // PB-10

  // Badge tab Laporan: ambil total laporan menunggu begitu tahu pengguna adalah admin
  const adminRole =
    data?.membership?.status === "anggota" &&
    data?.membership?.role === "Admin";
  // Diambil ulang tiap pindah tab: laporan bisa selesai karena konten dihapus
  // langsung dari Beranda / detail posting (BE menyelesaikannya otomatis).
  const tabParam = params.get("tab");
  useEffect(() => {
    if (!adminRole || tabParam === "laporan") return undefined;
    const ctrl = new AbortController();
    getReports(id, { page: 1, signal: ctrl.signal })
      .then((res) => setReportCount(res.total))
      .catch(() => {});
    return () => ctrl.abort();
  }, [id, adminRole, tabParam]);

  useEffect(() => {
    if (!menuOpen) return;
    const off = (e) =>
      !menuRef.current?.contains(e.target) && setMenuOpen(false);
    document.addEventListener("mousedown", off);
    return () => document.removeEventListener("mousedown", off);
  }, [menuOpen]);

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

  const backButton = (
    <button type="button" className="cm-back" onClick={back}>
      <Icon name="chevron-left" size={28} /> Kembali
    </button>
  );

  // Judul hanya untuk yang belum bergabung (tamu / bukan anggota / dikeluarkan)
  const header = (
    <>
      {backButton}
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

  // Gabung: tamu -> login. Sukses: ubah state lokal saja (tanpa memuat ulang).
  const join = async () => {
    if (m.status === "tamu") return navigate("/login");
    if (busy) return;
    setBusy(true);
    try {
      const res = await joinCommunity(id);
      setData((d) => ({
        ...d,
        members: res.members || d.members + 1,
        membership: {
          ...d.membership,
          status: "anggota",
          role: res.role,
          goToHome: res.goToHome,
          canJoin: false,
          message: "",
        },
      }));
      setParams({ tab: "beranda" }, { replace: true });
      setResult({
        title: "Berhasil bergabung",
        message: res.message || "Kamu sekarang anggota komunitas ini.",
      });
    } catch (err) {
      setResult({
        title: "Gagal bergabung",
        message: err.message || "Terjadi kesalahan. Coba lagi.",
        tone: "error",
        after: err.status === 422 || err.status === 404 ? "reload" : null,
      });
    } finally {
      setBusy(false);
    }
  };

  const leave = async () => {
    if (busy) return;
    setBusy(true);
    try {
      const res = await leaveCommunity(id);
      setLeaving(false);
      if (!res.archived) {
        setData((d) => ({
          ...d,
          members: Math.max(0, d.members - 1),
          membership: {
            ...d.membership,
            status: "bukan_anggota",
            role: null,
            canJoin: true,
          },
        }));
      }
      setResult({
        title: "Berhasil keluar",
        message: res.message || "Kamu telah keluar dari komunitas.",
        after: res.archived ? "mine" : "public",
      });
    } catch (err) {
      setLeaving(false);
      setResult({
        title: "Gagal keluar",
        message: err.message || "Terjadi kesalahan. Coba lagi.",
        tone: "error",
        after: err.status === 422 || err.status === 404 ? "reload" : null,
      });
    } finally {
      setBusy(false);
    }
  };

  const closeResult = () => {
    const after = result?.after;
    setResult(null);
    if (after === "mine") navigate("/komunitas-saya", { replace: true });
    else if (after === "reload") setReload((n) => n + 1);
    else if (after === "public") setParams({}, { replace: true });
  };

  // PB-06: simpan deskripsi dan logo secara terpisah. Hasil dipakai langsung (tanpa muat ulang).
  const saveDescription = async () => {
    if (saving) return;
    setSaving(true);
    try {
      const res = await updateCommunityInfo(id, { description: draft });
      setData((d) => ({
        ...d,
        description: res.description,
        members: res.members || d.members,
      }));
      setEditMode(false);
      setResult({
        title: "Deskripsi disimpan",
        message: res.message || "Informasi komunitas berhasil diubah.",
      });
    } catch (err) {
      setResult({
        title: "Gagal menyimpan",
        message: err.message || "Deskripsi gagal disimpan. Coba lagi.",
        tone: "error",
      });
    } finally {
      setSaving(false);
    }
  };

  const pickLogo = async (e) => {
    const f = e.target.files?.[0];
    e.target.value = "";
    if (!f || logoBusy) return;
    if (!["image/jpeg", "image/png"].includes(f.type)) {
      setResult({
        title: "Logo tidak valid",
        message: "Logo komunitas harus berformat JPG atau PNG.",
        tone: "error",
      });
      return;
    }
    if (f.size > 2 * 1024 * 1024) {
      setResult({
        title: "Logo tidak valid",
        message: "Ukuran logo komunitas maksimal 2 MB.",
        tone: "error",
      });
      return;
    }
    setLogoBusy(true);
    try {
      const res = await updateCommunityInfo(id, { logo: f });
      setData((d) => ({
        ...d,
        logo: res.logo,
        members: res.members || d.members,
      }));
      setResult({
        title: "Logo diperbarui",
        message: res.message || "Informasi komunitas berhasil diubah.",
      });
    } catch (err) {
      setResult({
        title: "Gagal mengganti logo",
        message: err.message || "Logo gagal diunggah. Coba lagi.",
        tone: "error",
      });
    } finally {
      setLogoBusy(false);
    }
  };

  // Aksi admin di tab Anggota: perbarui header dan tab Tentang dari respons
  const memberChanged = (ev) =>
    setData((d) => ({
      ...d,
      members: ev.members ?? d.members,
      adminCount: ev.adminCount ?? d.adminCount,
      admins:
        ev.type === "promote"
          ? [...d.admins, ev.person]
          : ev.type === "kick" || ev.type === "demote"
            ? d.admins.filter((a) => a.id !== ev.person.id)
            : d.admins,
    }));

  const onlyMember = data.members <= 1;
  const lastAdmin = m.role === "Admin" && data.adminCount <= 1;
  const leaveWarning = onlyMember
    ? "Kamu satu-satunya anggota. Jika keluar, komunitas akan diarsipkan."
    : lastAdmin
      ? "Kamu Admin Komunitas terakhir. Jika keluar, anggota yang paling lama bergabung akan otomatis menjadi Admin Komunitas."
      : null;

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
        <span
          className={`cm-role ${m.role === "Admin" ? "is-admin" : ""} ${cls}`}
        >
          {m.role === "Admin" ? "Admin" : "Anggota"}
        </span>
      );
    }
    return (
      <button
        type="button"
        className={`cm-btn primary ${cls}`}
        disabled={busy}
        onClick={join}
      >
        <Icon name="plus" size={16} /> {busy ? "Memproses..." : "Gabung"}
      </button>
    );
  };

  const isAdmin = m.role === "Admin";
  const tabKeys = isAdmin
    ? ["beranda", "anggota", "tentang", "laporan"]
    : ["beranda", "anggota", "tentang"];
  const tab = tabKeys.includes(params.get("tab"))
    ? params.get("tab")
    : "beranda";

  // PB-10: hasil melaporkan komunitas -> menu disembunyikan, keterangan tampil
  const reportedObj = (res) => {
    setReportingObj(false);
    setData((d) => ({
      ...d,
      report: {
        ...(d.report ?? {}),
        canReport: false,
        reported: true,
        status: "Menunggu",
        note: res.note,
      },
    }));
    setResult({
      title: "Laporan terkirim",
      message: res.message || res.note,
    });
  };
  const reportObjFailed = (err) => {
    setReportingObj(false);
    if (err.status === 403) {
      setData((d) => ({
        ...d,
        report: { ...(d.report ?? {}), canReport: false },
      }));
    }
    setResult({
      title: "Gagal melaporkan",
      message: err.message || "Terjadi kesalahan. Coba lagi.",
      tone: "error",
      after: err.status === 404 ? "reload" : null,
    });
  };
  const editing =
    isAdmin && (editMode === true || (editMode === null && !data.description));

  const resultDialog = result && (
    <CommunitySuccessDialog
      title={result.title}
      message={result.message}
      tone={result.tone}
      onClose={closeResult}
    />
  );

  if (member) {
    return (
      <div className="cm-page wide">
        {backButton}

        <section className="cm-hero is-member">
          <div className="cm-hero-main">
            {isAdmin ? (
              <span className="cm-logo-wrap">
                <CommunityLogo community={data} size={64} />
                <button
                  type="button"
                  className="cm-cam"
                  aria-label="Ganti logo komunitas"
                  disabled={logoBusy}
                  onClick={() => logoRef.current?.click()}
                >
                  <CameraIcon size={12} />
                </button>
                <input
                  ref={logoRef}
                  type="file"
                  accept="image/jpeg,image/png"
                  hidden
                  onChange={pickLogo}
                />
              </span>
            ) : (
              <CommunityLogo community={data} size={64} />
            )}
            <div className="cm-hero-text">
              <h2>{data.name}</h2>
              <p>{data.purpose}</p>
              <div className="cm-hero-meta">
                <b className="green">
                  <Icon name="users-round" size={16} />{" "}
                  {data.members.toLocaleString("id-ID")} anggota
                </b>
                <span className={`cm-role ${isAdmin ? "is-admin" : ""}`}>
                  {isAdmin ? "Admin Komunitas" : "Anggota"}
                </span>
              </div>
            </div>
            <div className="cm-hero-act cm-menu" ref={menuRef}>
              <button
                type="button"
                className="cm-more"
                aria-label="Menu komunitas"
                aria-expanded={menuOpen}
                onClick={() => setMenuOpen((o) => !o)}
              >
                <DotsIcon />
              </button>
              {menuOpen && (
                <div className="cm-menu-pop" role="menu">
                  {data.report?.canReport && (
                    <button
                      type="button"
                      role="menuitem"
                      onClick={() => {
                        setMenuOpen(false);
                        setReportingObj(true);
                      }}
                    >
                      <FlagIcon /> Laporkan Komunitas
                    </button>
                  )}
                  <button
                    type="button"
                    role="menuitem"
                    className="danger"
                    onClick={() => {
                      setMenuOpen(false);
                      setLeaving(true);
                    }}
                  >
                    <Icon name="logout" size={15} /> Keluar dari Komunitas
                  </button>
                </div>
              )}
            </div>
          </div>
          <nav className="cm-hero-tabs" aria-label="Menu komunitas">
            {[
              ["beranda", "Beranda"],
              ["anggota", "Anggota"],
              ["tentang", "Tentang"],
              ...(isAdmin ? [["laporan", "Laporan"]] : []),
            ].map(([key, label]) => (
              <button
                key={key}
                type="button"
                className={tab === key ? "on" : ""}
                onClick={() => setParams({ tab: key }, { replace: true })}
              >
                {label}
                {key === "laporan" && reportCount > 0 && (
                  <i className="cm-badge">{reportCount}</i>
                )}
              </button>
            ))}
          </nav>
        </section>

        {data.report?.reported && data.report.note && (
          <p className="lp-reported-note">
            <Icon name="info" size={15} /> {data.report.note}
          </p>
        )}

        {tab === "beranda" && (
          <CommunityHome
            communityId={id}
            avatar={ctx?.profile?.avatar}
            username={ctx?.profile?.username ?? user?.username}
            isAdmin={isAdmin}
          />
        )}

        {tab === "anggota" && (
          <CommunityMembers
            communityId={id}
            myUsername={user?.username}
            onChanged={memberChanged}
          />
        )}

        {tab === "tentang" && (
          <section className="cm-panel cm-about-panel">
            <div className="cm-panel-head">
              <h3>Tentang Komunitas</h3>
              {isAdmin && !editing && (
                <button
                  type="button"
                  className="cm-btn cm-edit"
                  onClick={() => {
                    setDraft(data.description || "");
                    setEditMode(true);
                  }}
                >
                  <PencilIcon /> Edit Deskripsi
                </button>
              )}
            </div>
            {editing ? (
              <div className="cm-desc-edit">
                <textarea
                  value={draft}
                  maxLength={500}
                  placeholder="Ceritakan tentang komunitasmu agar calon anggota tertarik bergabung..."
                  onChange={(e) => setDraft(e.target.value)}
                />
                <small>{draft.length}/500</small>
                <div className="cm-desc-actions">
                  <button
                    type="button"
                    className="cm-btn"
                    onClick={() => setEditMode(false)}
                  >
                    Batal
                  </button>
                  <button
                    type="button"
                    className="cm-btn primary"
                    disabled={saving}
                    onClick={saveDescription}
                  >
                    {saving ? "Menyimpan..." : "Simpan"}
                  </button>
                </div>
              </div>
            ) : data.description ? (
              <p className="cm-about">{data.description}</p>
            ) : (
              <p className="cm-about muted">
                Admin belum menambahkan deskripsi.
              </p>
            )}
            <div className="cm-about-meta">
              <span>
                <Icon name="calendar" size={15} /> Dibuat{" "}
                <b>{longDate(data.createdAt)}</b>
              </span>
              <span>
                <Icon name="user" size={15} /> Dibuat oleh{" "}
                <b>@{data.creator?.username ?? "-"}</b>
              </span>
            </div>
            <h4 className="cm-list-title">
              ADMIN KOMUNITAS{" "}
              <i className="cm-count">
                {data.adminCount}/{data.adminMax}
              </i>
            </h4>
            <ul className="cm-admin-chips">
              {data.admins.map((a) => (
                <li key={a.id}>
                  <Avatar src={a.avatar} name={a.username} size={28} />@
                  {a.username}
                </li>
              ))}
            </ul>
          </section>
        )}

        {tab === "laporan" && isAdmin && (
          <CommunityReports
            communityId={id}
            myUsername={ctx?.profile?.username ?? user?.username}
            onCount={setReportCount}
          />
        )}

        {reportingObj && (
          <ReportObjectDialog
            kind="komunitas"
            id={id}
            name={data.name}
            onDone={reportedObj}
            onFail={reportObjFailed}
            onClose={() => setReportingObj(false)}
          />
        )}
        {leaving && (
          <LeaveCommunityDialog
            name={data.name}
            warning={leaveWarning}
            busy={busy}
            onConfirm={leave}
            onClose={() => setLeaving(false)}
          />
        )}
        {resultDialog}
      </div>
    );
  }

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
                  : "Gabung ke komunitas ini untuk melihat dan membuat posting."}
              </p>
              {!kicked && joinButton()}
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

      {resultDialog}
    </div>
  );
}

export default CommunityProfile;
