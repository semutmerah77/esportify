import { useCallback, useEffect, useRef, useState } from "react";
import { Link, useSearchParams } from "react-router-dom";
import Icon from "../../components/icon";
import TournamentTabs from "../../components/tournament/TournamentTabs";
import ManagedTournamentCard from "../../components/tournament/ManagedTournamentCard";
import TournamentAppealBox from "../../components/tournament/TournamentAppealBox";
import TournamentAppealModal from "../../components/tournament/TournamentAppealModal";
import CommunitySuccessDialog from "../../components/komunitas/CommunitySuccessDialog";
import { getManagedTournaments } from "../../services/tournamentApi";
import { getMyAppealPeriod } from "../../services/tournamentAppealApi";
import "../../styles/komunitas.css";
import "../../styles/tournament-appeal.css";

const FILTERS = [
  { value: "", label: "Semua" },
  { value: "pendaftaran", label: "Pendaftaran" },
  { value: "berlangsung", label: "Berlangsung" },
  { value: "selesai", label: "Selesai" },
  { value: "dibatalkan", label: "Dibatalkan" },
];
const REVIEW = "dalam peninjauan";

function CardSkeleton() {
  return (
    <div className="t-card t-skel" aria-hidden="true">
      <i className="w30" />
      <i className="w15" />
      <div className="t-skel-grid">
        <i />
        <i />
        <i />
        <i />
        <i />
      </div>
      <i className="bar" />
    </div>
  );
}

function ManageTournaments() {
  const [items, setItems] = useState([]);
  const [search, setSearch] = useState("");
  const [filter, setFilter] = useState("");
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [appeal, setAppeal] = useState(null); // PB-19: data masa banding
  const [appealing, setAppealing] = useState(false);
  const [result, setResult] = useState(null);
  const [params] = useSearchParams();
  const boxRef = useRef(null);

  const reload = useCallback(
    () =>
      getManagedTournaments()
        .then(setItems)
        .catch((err) => setError(err.message)),
    [],
  );

  const loadAppeal = useCallback(
    () =>
      getMyAppealPeriod()
        .then(setAppeal)
        .catch(() => setAppeal(null)), // gagal dimuat tidak menghalangi halaman
    [],
  );

  useEffect(() => {
    reload().finally(() => setLoading(false));
    loadAppeal();
  }, [reload, loadAppeal]);

  // Dari notifikasi (/turnamen/kelola?banding=1): gulir ke kotak banding
  useEffect(() => {
    if (appeal && params.get("banding") === "1") {
      boxRef.current?.scrollIntoView({ behavior: "smooth", block: "start" });
    }
  }, [appeal, params]);

  // status_sebelumnya dari turnamen terdampak (Dalam Peninjauan ikut filter status asalnya)
  const prevOf = (t) => {
    if (t.prevStatus) return t.prevStatus;
    const hit = (appeal?.tours ?? []).find((x) => x.id === Number(t.id));
    return hit?.prevStatus ?? "";
  };

  const canCreate = appeal ? appeal.canCreate : true;

  // Pencarian dan filter dikerjakan di klien, sementara.
  // Filter memakai status asli turnamen (Tertunda & Pendaftaran ditutup tetap termasuk "Pendaftaran").
  const keyword = search.trim().toLowerCase();
  const visible = items.filter(
    (t) =>
      (!filter ||
        t.status === filter ||
        (filter === "dibatalkan" && t.status === "dihentikan") ||
        (t.status === REVIEW && prevOf(t) === filter)) &&
      (t.name.toLowerCase().includes(keyword) ||
        t.game.toLowerCase().includes(keyword)),
  );

  const refreshAll = () => {
    reload();
    loadAppeal();
  };

  return (
    <>
      <h1 className="admin-title">Kelola Turnamen</h1>
      <TournamentTabs />

      <section className="admin-panel">
        <h2 className="t-section-title">Turnamen Kelolaan</h2>

        <div ref={boxRef}>
          <TournamentAppealBox
            data={appeal}
            onAppeal={() => setAppealing(true)}
            onExpired={refreshAll}
          />
        </div>

        <div className="admin-filters">
          <div className="admin-search">
            <Icon name="search" size={18} />
            <input
              type="text"
              placeholder="Cari turnamen yang dikelola"
              value={search}
              onChange={(e) => setSearch(e.target.value)}
            />
          </div>
          {canCreate ? (
            <Link to="/turnamen/buat" className="admin-outline-btn">
              <Icon name="plus" size={16} /> Buat Turnamen
            </Link>
          ) : (
            <span
              className="admin-outline-btn ta-disabled"
              aria-disabled="true"
              title="Tidak dapat membuat turnamen selama masa banding"
            >
              <Icon name="plus" size={16} /> Buat Turnamen
            </span>
          )}
        </div>

        <div className="t-filters" role="group" aria-label="Filter status">
          {FILTERS.map((f) => (
            <button
              key={f.value}
              className={`t-filter ${filter === f.value ? "active" : ""}`}
              onClick={() => setFilter(f.value)}
            >
              {f.label}
            </button>
          ))}
        </div>

        {error && <p className="admin-message error">{error}</p>}

        {loading && (
          <div className="t-list">
            <CardSkeleton />
            <CardSkeleton />
          </div>
        )}

        <div className="t-list">
          {visible.map((t) => (
            <ManagedTournamentCard
              key={t.id}
              tournament={t}
              onChanged={reload}
            />
          ))}
        </div>

        {!loading && !error && visible.length === 0 && (
          <p className="admin-message">
            {items.length === 0
              ? "Belum ada turnamen yang kamu kelola."
              : "Turnamen tidak ditemukan."}
          </p>
        )}
      </section>

      {appealing && appeal && (
        <TournamentAppealModal
          data={appeal}
          onClose={() => setAppealing(false)}
          onSent={(res) => {
            setAppealing(false);
            setResult({
              title: "Banding terkirim",
              message:
                res.message ||
                "Banding turnamen berhasil dikirim dan akan ditinjau Admin Platform.",
            });
            refreshAll();
          }}
          onFail={(message) => {
            setAppealing(false);
            setResult({
              title: "Gagal mengirim banding",
              message,
              tone: "error",
            });
            refreshAll();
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
    </>
  );
}

export default ManageTournaments;
