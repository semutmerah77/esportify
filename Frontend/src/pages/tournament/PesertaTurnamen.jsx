import { useCallback, useEffect, useRef, useState } from "react";
import {
  Link,
  useNavigate,
  useParams,
  useSearchParams,
} from "react-router-dom";
import { useAuth } from "../../context/AuthContext";
import Icon from "../../components/icon";
import ParticipantDetailModal from "../../components/kelola/ParticipantDetailModal";
import ParticipantsPanel from "../../components/kelola/ParticipantsPanel";
import PlayerBracketPanel from "../../components/kelola/PlayerBracketPanel";
import { longDate } from "../../utils/date";
import { getManageHeader } from "../../services/tournamentManageApi";
import { getTournamentParticipants } from "../../services/tournamentParticipantsApi";
import PlayerAnnouncementPanel from "../../components/kelola/PlayerAnnouncementPanel";
import { getRegistration } from "../../services/tournamentRegApi";
import "../../styles/kelola.css";
import CancellationIcon from "../../components/kelola/CancellationIcon";
import ParticipantRefundPanel from "../../components/refund/ParticipantRefundPanel";
import "../../styles/tournament-cancellation.css";
import ReportObjectDialog from "../../components/report/ReportObjectDialog";
import { FlagIcon, ResultDialog } from "../../components/report/ReportBits";
import "../../styles/report.css";

// Judul halaman untuk peserta (desain memakai tampilan Kelola Turnamen yang sama)
const PAGE_TITLE = "Ruang Turnamen";

const STATUS_LABEL = {
  pendaftaran: "Pendaftaran",
  ditutup: "Pendaftaran ditutup",
  tertunda: "Tertunda",
  berlangsung: "Berlangsung",
  selesai: "Selesai",
  dibatalkan: "Dibatalkan",
  dihentikan: "Dihentikan",
};

const DotsIcon = () => (
  <svg
    width="16"
    height="16"
    viewBox="0 0 24 24"
    fill="none"
    stroke="currentColor"
    strokeWidth="2"
    strokeLinecap="round"
    aria-hidden="true"
  >
    <circle cx="5" cy="12" r="1" />
    <circle cx="12" cy="12" r="1" />
    <circle cx="19" cy="12" r="1" />
  </svg>
);

// Halaman turnamen untuk peserta (anggota roster pendaftaran diterima): tab Peserta, Bracket, Pengumuman.
function PesertaTurnamen() {
  const { id } = useParams();
  const navigate = useNavigate();
  const { user } = useAuth();

  const [head, setHead] = useState(null);
  const [headError, setHeadError] = useState("");
  const [searchParams] = useSearchParams();
  // Tab awal dari tautan notifikasi (?tab=), dibaca sekali di awal
  const [tab, setTab] = useState(() => {
    const t = searchParams.get("tab");
    return ["peserta", "bracket", "pengembalian", "pengumuman"].includes(t)
      ? t
      : "peserta";
  });
  const [part, setPart] = useState({ items: [], ready: false, error: "" });
  // ?pengumuman={id} dari notifikasi: sorot pengumuman itu (hilang bila pindah tab)
  const [hlId, setHlId] = useState(
    () => Number(searchParams.get("pengumuman")) || 0,
  );
  // Detail peserta: { item, data, loading, error }
  const [detailOf, setDetailOf] = useState(null);
  // PB-10: info laporan dari meta.laporan GET /turnamen/{id}/peserta
  const [report, setReport] = useState(null);
  const [menuOpen, setMenuOpen] = useState(false);
  const [reporting, setReporting] = useState(false);
  const [result, setResult] = useState(null);
  const menuRef = useRef(null);

  useEffect(() => {
    if (!menuOpen) return undefined;
    const off = (e) =>
      !menuRef.current?.contains(e.target) && setMenuOpen(false);
    document.addEventListener("mousedown", off);
    return () => document.removeEventListener("mousedown", off);
  }, [menuOpen]);

  const reloadHead = useCallback(
    () =>
      getManageHeader(id)
        .then(setHead)
        .catch(() => {}),
    [id],
  );

  useEffect(() => {
    let off = false;
    setHead(null);
    setHeadError("");
    getManageHeader(id)
      .then((h) => !off && setHead(h))
      .catch(
        (err) => !off && setHeadError(err.message || "Gagal memuat turnamen."),
      );
    getTournamentParticipants(id)
      .then((res) => {
        if (off) return;
        setPart({ items: res.items, ready: true, error: "" });
        setReport(res.report);
      })
      .catch(
        (err) =>
          !off &&
          setPart({
            items: [],
            ready: true,
            // 403: pesan BE "Daftar peserta hanya dapat dilihat oleh peserta turnamen ini."
            error: err.message || "Gagal memuat peserta.",
          }),
      );
    return () => {
      off = true;
    };
  }, [id]);

  // Daftar anggota hanya tersedia untuk squad sendiri (lewat detail pendaftaran).
  // Peserta lain: modal menampilkan perwakilan dan akun in-game saja.
  const openDetail = (item) => {
    if (!item.mine) {
      setDetailOf({ item, data: { members: null }, loading: false, error: "" });
      return;
    }
    setDetailOf({ item, data: null, loading: true, error: "" });
    getRegistration(item.id)
      .then((reg) =>
        setDetailOf((d) =>
          d?.item.id === item.id
            ? {
                ...d,
                loading: false,
                data: reg
                  ? {
                      members: reg.members,
                      gameNickname: reg.gameNickname,
                      gameUid: reg.gameUid,
                    }
                  : { members: null },
              }
            : d,
        ),
      )
      .catch(() =>
        // Gagal memuat anggota: tetap tampilkan perwakilan dan akun in-game dari daftar
        setDetailOf((d) =>
          d?.item.id === item.id
            ? { ...d, loading: false, data: { members: null } }
            : d,
        ),
      );
  };

  const reported = (res) => {
    setReporting(false);
    setReport((r) => ({
      ...(r ?? {}),
      canReport: false,
      reported: true,
      status: "Menunggu",
      note: res.note,
    }));
    setResult({
      tone: "success",
      title: "Laporan terkirim",
      text: res.message || res.note,
    });
  };

  const reportFailed = (err) => {
    setReporting(false);
    if (err.status === 403)
      setReport((r) => ({ ...(r ?? {}), canReport: false }));
    setResult({
      tone: "error",
      title: "Gagal melaporkan",
      text: err.message || "Terjadi kesalahan. Coba lagi.",
    });
  };

  const back = (
    <button type="button" className="kl-back" onClick={() => navigate(-1)}>
      <Icon name="chevron-left" size={26} /> Kembali
    </button>
  );

  if (headError) {
    return (
      <div className="kl-page">
        {back}
        <p className="admin-message error">{headError}</p>
      </div>
    );
  }
  if (!head) return <div className="kl-page">{back}</div>;

  // Indikator tampilan dari BE (bukan nilai status): Tertunda menggantikan Berlangsung
  // "dihentikan" (PB-11/12) diperlakukan seperti dibatalkan: tanpa bracket
  const stopped = head.status === "dihentikan";
  const cancelled = head.status === "dibatalkan" || stopped;
  const statusKey = cancelled
    ? head.status
    : head.delayed
      ? "tertunda"
      : head.status === "pendaftaran" && head.closed
        ? "ditutup"
        : head.status;

  const percent = head.slot
    ? Math.min(100, Math.round(((head.filled ?? 0) / head.slot) * 100))
    : 0;
  const place =
    head.type === "online"
      ? "Online"
      : [head.city, head.province].filter(Boolean).join(", ") || "-";

  const tabs = [
    { key: "peserta", label: "Peserta" },
    ...(cancelled ? [] : [{ key: "bracket", label: "Bracket" }]),
    ...(cancelled && !stopped && head?.feeType === "berbayar"
      ? [{ key: "pengembalian", label: "Pengembalian Dana" }]
      : []),
    { key: "pengumuman", label: "Pengumuman" },
  ];

  return (
    <div className="kl-page">
      {back}
      <h1 className="admin-title kl-title">{PAGE_TITLE}</h1>

      <section className="kl-head">
        <div className="kl-head-top">
          <div>
            <h2>{head.name}</h2>
            <p>{head.game}</p>
          </div>
          <span className={`kl-pill ${statusKey}`}>
            <i></i> {STATUS_LABEL[statusKey] ?? statusKey}
          </span>
        </div>

        <div className="kl-head-meta">
          <span>
            <Icon name="calendar" size={14} /> Pendaftaran tutup:{" "}
            {longDate(head.closeDate)}
          </span>
          <span>
            <Icon name="calendar" size={14} /> Jadwal main:{" "}
            {longDate(head.matchDate)}
          </span>
          <span>{place}</span>
          <span className="kl-slot">
            <Icon name="users" size={15} />
            <span>
              {head.filled ?? "-"}/{head.slot ?? "-"} tim
              <i className="kl-bar">
                <b style={{ width: `${percent}%` }} />
              </i>
            </span>
          </span>
          <div className="kl-head-actions">
            <Link to={`/turnamen/cari/${head.id}`} className="kl-detail-btn">
              Detail
            </Link>
            {report?.canReport && (
              <div className="pp-menu" ref={menuRef}>
                <button
                  type="button"
                  className="pp-more kl-more"
                  aria-label="Menu turnamen"
                  aria-expanded={menuOpen}
                  onClick={() => setMenuOpen((o) => !o)}
                >
                  <DotsIcon />
                </button>
                {menuOpen && (
                  <div className="pp-menu-pop" role="menu">
                    <button
                      type="button"
                      role="menuitem"
                      onClick={() => {
                        setMenuOpen(false);
                        setReporting(true);
                      }}
                    >
                      <FlagIcon size={15} /> Laporkan Turnamen
                    </button>
                  </div>
                )}
              </div>
            )}
          </div>
        </div>
      </section>

      {report?.reported && report.note && (
        <p className="lp-reported-note">
          <Icon name="info" size={15} /> {report.note}
        </p>
      )}

      {stopped && (
        <div className="cancel-banner danger">
          <Icon name="ban" size={20} />
          <div>
            <b>Turnamen dihentikan</b>
            <small>
              Turnamen ini dihentikan oleh Admin Platform. Hubungi penanggung
              jawab turnamen terkait biaya pendaftaran.
            </small>
          </div>
        </div>
      )}

      {cancelled && !stopped && (
        <div className="cancel-banner danger">
          <CancellationIcon name="stamp" size={20} />
          <div>
            <b>Turnamen dibatalkan</b>
            <small>
              Turnamen ini telah dibatalkan oleh penyelenggara dengan
              persetujuan admin.
            </small>
          </div>
        </div>
      )}

      <nav className="kl-tabs" role="tablist">
        {tabs.map((t) => (
          <button
            key={t.key}
            type="button"
            role="tab"
            aria-selected={tab === t.key}
            className={`kl-tab ${tab === t.key ? "on" : ""}`}
            onClick={() => {
              setTab(t.key);
              setHlId(0);
            }}
          >
            {t.label}
          </button>
        ))}
      </nav>

      <section className="kl-panel">
        {tab === "peserta" && (
          <ParticipantsPanel
            items={part.items}
            ready={part.ready}
            error={part.error}
            emptyText="Squad yang diterima akan muncul di sini."
            onDetail={openDetail}
          />
        )}

        {tab === "pengembalian" && <ParticipantRefundPanel id={id} />}

        {tab === "bracket" && (
          <PlayerBracketPanel
            id={id}
            subtitle={[head.name, head.game].filter(Boolean).join(" · ")}
            onChanged={reloadHead}
          />
        )}

        {tab === "pengumuman" && (
          <PlayerAnnouncementPanel id={id} highlightId={hlId} />
        )}
      </section>

      {reporting && (
        <ReportObjectDialog
          kind="turnamen"
          id={id}
          name={head.name}
          onDone={reported}
          onFail={reportFailed}
          onClose={() => setReporting(false)}
        />
      )}
      {result && (
        <ResultDialog
          tone={result.tone}
          title={result.title}
          text={result.text}
          button="Tutup"
          onClose={() => setResult(null)}
        />
      )}

      {detailOf && (
        <ParticipantDetailModal
          item={detailOf.item}
          detail={detailOf.data}
          loading={detailOf.loading}
          error={detailOf.error}
          mine={detailOf.item.mine}
          meUsername={user?.username ?? ""}
          onClose={() => setDetailOf(null)}
        />
      )}
    </div>
  );
}

export default PesertaTurnamen;
