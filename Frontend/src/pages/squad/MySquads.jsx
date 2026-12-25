import { useEffect, useMemo, useState } from "react";
import { useLocation, useNavigate } from "react-router-dom";
import Icon from "../../components/icon";
import Pagination from "../../components/admin/Pagination";
import SquadRow from "../../components/squad/SquadRow";
import CreateSquadModal from "../../components/squad/CreateSquadModal";
import InviteInboxModal from "../../components/squad/InviteInboxModal";
import SuccessDialog from "../../components/squad/SuccessDialog";
import {
  MY_PAGE_SIZE,
  SQUAD_LIMIT_MESSAGE,
  getInvitations,
  getMySquadsOverview,
} from "../../services/squadApi";
import { useAuth } from "../../context/AuthContext";
import { can } from "../../utils/permission";
import "../../styles/squad.css";

function MySquads() {
  const [items, setItems] = useState([]);
  const [search, setSearch] = useState("");
  const [page, setPage] = useState(1);
  const [error, setError] = useState("");
  const [ready, setReady] = useState(false);
  const [creating, setCreating] = useState(false);
  const [invites, setInvites] = useState([]);
  const [inboxOpen, setInboxOpen] = useState(false);
  const [limit, setLimit] = useState({ count: 0, max: 10, canCreate: true });
  const navigate = useNavigate();
  const location = useLocation();
  const [notice, setNotice] = useState(location.state?.notice || "");
  const { user } = useAuth();
  const canCreateSquad = can(user, "buat_squad");

  useEffect(() => {
    if (location.state?.openCreate && canCreateSquad) setCreating(true);
    if (location.state?.notice || location.state?.openCreate)
      navigate(location.pathname, { replace: true, state: null });
  }, []);

  useEffect(() => {
    let off = false;
    getMySquadsOverview()
      .then((d) => {
        if (off) return;
        setItems(d.items);
        setLimit({
          count: d.activeCount,
          max: d.maxSquads,
          canCreate: d.canCreate,
        });
        setReady(true);
      })
      .catch(
        (err) =>
          !off &&
          (setError(err.message || "Gagal memuat squad."), setReady(true)),
      );
    return () => {
      off = true;
    };
  }, []);

  const loadInvites = () =>
    getInvitations()
      .then(setInvites)
      .catch(() => {});

  useEffect(() => {
    loadInvites();
  }, []);

  const filtered = useMemo(() => {
    const q = search.trim().toLowerCase();
    return items.filter(
      (s) =>
        !q ||
        s.name.toLowerCase().includes(q) ||
        s.id.toLowerCase().includes(q),
    );
  }, [items, search]);

  const totalPages = Math.max(1, Math.ceil(filtered.length / MY_PAGE_SIZE));
  const safePage = Math.min(page, totalPages);
  const start = (safePage - 1) * MY_PAGE_SIZE;
  const visible = filtered.slice(start, start + MY_PAGE_SIZE);

  const handleCreated = (squad) => {
    setItems((prev) => [squad, ...prev]);
    setLimit((l) => {
      const count = l.count + 1;
      return { ...l, count, canCreate: count < l.max };
    });
    setSearch("");
    setPage(1);
    setCreating(false);
    setNotice(`Squad "${squad.name}" berhasil dibuat. Kamu menjadi Leader.`);
  };

  const handleAccepted = (squad, message) => {
    navigate(`/squad/${squad.squadId ?? squad.id}`, {
      state: { notice: message || `Kamu bergabung ke squad "${squad.name}".` },
    });
  };

  return (
    <div className="sq-page">
      <h1 className="admin-title">Squad Saya</h1>

      <div className="sq-searchbar">
        <div className="sq-search">
          <Icon name="search" size={16} />
          <input
            type="text"
            placeholder="Cari squad Anda"
            value={search}
            onChange={(e) => {
              setSearch(e.target.value);
              setPage(1);
            }}
          />
        </div>
        <div className="sq-toolbar-actions">
          <button
            type="button"
            className="sq-btn outline inbox"
            onClick={() => {
              setInboxOpen(true);
              loadInvites();
            }}
          >
            <Icon name="mail" size={16} /> Inbox Undangan
            {invites.length > 0 && (
              <span className="sq-count">{invites.length}</span>
            )}
          </button>
          {canCreateSquad && (
            <button
              type="button"
              className="sq-btn outline"
              onClick={() => setCreating(true)}
              disabled={!limit.canCreate}
              title={!limit.canCreate ? SQUAD_LIMIT_MESSAGE : undefined}
            >
              <Icon name="plus" size={16} /> Buat Squad Kamu
            </button>
          )}
        </div>
      </div>

      <h2 className="sq-section">Daftar Squad Saya</h2>

      {error && <p className="admin-message error">{error}</p>}

      <div className="sq-list">
        {visible.map((s) => (
          <SquadRow key={s.id} squad={s} />
        ))}
      </div>

      {ready && !error && filtered.length === 0 && (
        <p className="admin-message">
          {items.length === 0
            ? "Kamu belum bergabung ke squad mana pun."
            : "Squad tidak ditemukan."}
        </p>
      )}

      {filtered.length > MY_PAGE_SIZE && (
        <Pagination
          page={safePage}
          totalItems={filtered.length}
          pageSize={MY_PAGE_SIZE}
          onChange={setPage}
        />
      )}

      {inboxOpen && (
        <InviteInboxModal
          invites={invites}
          onChange={setInvites}
          onAccepted={handleAccepted}
          onNotice={setNotice}
          onClose={() => setInboxOpen(false)}
        />
      )}
      {creating && canCreateSquad && (
        <CreateSquadModal
          onClose={() => setCreating(false)}
          onCreated={handleCreated}
        />
      )}
      {notice && (
        <SuccessDialog message={notice} onClose={() => setNotice("")} />
      )}
    </div>
  );
}

export default MySquads;
