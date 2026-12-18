import { useEffect, useState } from "react";
import Icon from "../icon";
import PlayerAvatarLink from "../user/PlayerAvatarLink";
import Avatar from "../user/Avatar";
import PageNumbers from "./PageNumbers";
import CommunitySuccessDialog from "./CommunitySuccessDialog";
import MemberActionDialog from "./MemberActionDialog";
import { MoreVerticalIcon, ShieldIcon, UserMinusIcon } from "./PostIcons";
import {
  demoteAdmin,
  getCommunityMembers,
  isAbort,
  kickMember,
  makeAdmin,
} from "../../services/komunitasApi";
import { longDateId } from "../../utils/shortDate";

const number = (n) => Number(n || 0).toLocaleString("id-ID");

// Baris milik sendiri diberi sorotan (tanpa label), sesuai desain.
// Menu ⋮ hanya untuk Admin Komunitas dan tidak tampil di baris milik sendiri.
function MemberRow({ person, me, canManage, onMenu, linkAvatar = true }) {
  const isAdmin = person.role === "Admin";
  return (
    <li className={`cm-member ${me ? "me" : ""}`}>
      {linkAvatar ? (
        <PlayerAvatarLink
          id={person.id}
          area="komunitas"
          src={person.avatar}
          name={person.username}
          size={40}
        />
      ) : (
        <Avatar src={person.avatar} name={person.username} size={40} />
      )}
      <b>
        @{person.username}
        {isAdmin && <span className="cm-tag">Admin Komunitas</span>}
      </b>
      <small className="cm-joined">
        Bergabung {longDateId(person.joinedAt)}
      </small>
      {canManage && !me && person.memberId && (
        <button
          type="button"
          className="cm-member-more"
          aria-label={`Menu @${person.username}`}
          onClick={(e) =>
            onMenu(person, e.currentTarget.getBoundingClientRect())
          }
        >
          <MoreVerticalIcon size={16} />
        </button>
      )}
    </li>
  );
}

// Konfirmasi "Turunkan Admin" (R13.07). Tidak ada notifikasi ke yang diturunkan.
function DemoteDialog({ person, busy, onConfirm, onClose }) {
  return (
    <div
      className="cm-ov"
      onMouseDown={(e) => e.target === e.currentTarget && !busy && onClose()}
    >
      <div className="cm-dialog cm-act" role="dialog" aria-modal="true">
        <h3>Turunkan @{person.username} jadi anggota?</h3>
        <p>
          @{person.username} tidak lagi menjadi Admin Komunitas dan kembali
          menjadi anggota biasa.
        </p>
        <div className="cm-form-actions">
          <button
            type="button"
            className="cm-btn"
            disabled={busy}
            onClick={onClose}
          >
            Batal
          </button>
          <button
            type="button"
            className="cm-btn primary"
            disabled={busy}
            onClick={onConfirm}
          >
            {busy ? "Memproses..." : "Turunkan"}
          </button>
        </div>
      </div>
    </div>
  );
}

// Tab "Anggota": dimuat saat tab dibuka. Pencarian username (debounce 450 ms).
// loader: sumber data (bawaan versi Player). readOnly: mode lihat saja Admin Platform.
function CommunityMembers({
  communityId,
  myUsername,
  onChanged,
  loader = getCommunityMembers,
  readOnly = false,
}) {
  const [input, setInput] = useState("");
  const [keyword, setKeyword] = useState("");
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [adminTotal, setAdminTotal] = useState(0);
  const [adminAll, setAdminAll] = useState(0); // jumlah admin sebenarnya (untuk batas 5)
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);
  const [menu, setMenu] = useState(null); // {person, top, right}
  const [action, setAction] = useState(null); // {type, person}
  const [busy, setBusy] = useState(false);
  const [result, setResult] = useState(null);

  useEffect(() => {
    const t = setTimeout(() => {
      const k = input.trim();
      if (k !== keyword) {
        setKeyword(k);
        setPage(1);
      }
    }, 450);
    return () => clearTimeout(t);
  }, [input, keyword]);

  useEffect(() => {
    const ctrl = new AbortController();
    setLoading(true);
    setError("");
    loader(communityId, { keyword, page, signal: ctrl.signal })
      .then((res) => {
        setData(res);
        if (!keyword) {
          setAdminTotal(res.adminCount);
          setAdminAll(res.adminCount);
        } else if (page === 1) {
          setAdminTotal(res.items.filter((i) => i.role === "Admin").length);
        }
        setLoading(false);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setError(err.message || "Daftar anggota gagal dimuat.");
        setLoading(false);
      });
    return () => ctrl.abort();
  }, [communityId, keyword, page, reload, loader]);

  // Menu ⋮ tertutup saat klik di luar, scroll, atau ukuran layar berubah
  useEffect(() => {
    if (!menu) return undefined;
    const off = (e) => {
      if (e.type === "mousedown" && e.target.closest?.(".cm-member-pop"))
        return;
      setMenu(null);
    };
    document.addEventListener("mousedown", off);
    window.addEventListener("scroll", off, true);
    window.addEventListener("resize", off);
    return () => {
      document.removeEventListener("mousedown", off);
      window.removeEventListener("scroll", off, true);
      window.removeEventListener("resize", off);
    };
  }, [menu]);

  const items = data?.items ?? [];
  const admins = items.filter((i) => i.role === "Admin");
  const members = items.filter((i) => i.role !== "Admin");
  const memberCount = Math.max(0, (data?.total ?? 0) - adminTotal);
  const searching = keyword !== "";
  const canManage = !readOnly && data?.myRole === "Admin";
  const adminMax = data?.adminMax ?? 5;

  const openMenu = (person, rect) =>
    setMenu({
      person,
      top: rect.bottom + 6,
      right: Math.max(8, window.innerWidth - rect.right),
    });

  // Aksi sukses: ubah state dari respons, tanpa memuat ulang daftar
  const run = async () => {
    if (busy || !action) return;
    const { type, person } = action;
    setBusy(true);
    try {
      let res;
      if (type === "demote") {
        // Urutan & jumlah admin berubah: muat ulang daftar (sesuai kontrak)
        res = await demoteAdmin(communityId, person.memberId);
        setAdminAll(res.adminCount);
        setReload((n) => n + 1);
        onChanged?.({
          type,
          person: { id: person.id },
          adminCount: res.adminCount,
        });
      } else if (type === "promote") {
        res = await makeAdmin(communityId, person.memberId);
        setData((d) => ({
          ...d,
          items: d.items.map((i) =>
            i.id === person.id ? { ...i, role: "Admin" } : i,
          ),
        }));
        setAdminTotal(res.adminCount);
        setAdminAll(res.adminCount);
        onChanged?.({
          type,
          person: {
            id: person.id,
            username: person.username,
            avatar: person.avatar,
          },
          adminCount: res.adminCount,
        });
      } else {
        res = await kickMember(communityId, person.memberId);
        setData((d) => ({
          ...d,
          items: d.items.filter((i) => i.id !== person.id),
          total: Math.max(0, d.total - 1),
        }));
        setAdminTotal(res.adminCount);
        setAdminAll(res.adminCount);
        onChanged?.({
          type,
          person: { id: person.id },
          members: res.members,
          adminCount: res.adminCount,
        });
      }
      setAction(null);
      setResult({
        title:
          type === "demote"
            ? "Admin diturunkan"
            : type === "promote"
              ? "Berhasil dijadikan admin"
              : "Anggota dikeluarkan",
        message: res.message,
      });
    } catch (err) {
      setAction(null);
      setResult({
        title:
          type === "demote"
            ? "Gagal menurunkan admin"
            : type === "promote"
              ? "Gagal menjadikan admin"
              : "Gagal mengeluarkan",
        message: err.message || "Terjadi kesalahan. Coba lagi.",
        tone: "error",
        reload: err.status === 404 || err.status === 422,
      });
    } finally {
      setBusy(false);
    }
  };

  const row = (p) => (
    <MemberRow
      key={p.id}
      person={p}
      me={p.username === myUsername}
      canManage={canManage}
      onMenu={openMenu}
      linkAvatar={!readOnly}
    />
  );

  const canPromote =
    menu && menu.person.role !== "Admin" && adminAll < adminMax;
  const canDemote = menu && menu.person.role === "Admin";

  return (
    <section className="cm-panel cm-members-panel">
      <label className="cm-search">
        <Icon name="search" size={16} />
        <input
          type="text"
          maxLength={50}
          placeholder="Cari username anggota..."
          value={input}
          onChange={(e) => setInput(e.target.value)}
        />
        {input && (
          <button
            type="button"
            className="cm-search-clear"
            aria-label="Hapus pencarian"
            onClick={() => {
              setInput("");
              setKeyword("");
              setPage(1);
            }}
          >
            <Icon name="x" size={14} />
          </button>
        )}
      </label>

      {error && (
        <div className="cm-banner" role="alert">
          <span>{error}</span>
          <button
            type="button"
            className="cm-btn"
            onClick={() => setReload((n) => n + 1)}
          >
            Coba lagi
          </button>
        </div>
      )}

      {loading && !data && (
        <ul className="cm-member-list" aria-hidden="true">
          {[0, 1, 2, 3, 4].map((n) => (
            <li key={n} className="cm-member">
              <span className="cm-skel avatar" />
              <i className="cm-skel line" style={{ width: 140 }} />
            </li>
          ))}
        </ul>
      )}

      {data && items.length === 0 && !error && (
        <div className="cm-member-empty">
          <span>
            <svg
              width="26"
              height="26"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth="1.8"
              strokeLinecap="round"
              strokeLinejoin="round"
              aria-hidden="true"
            >
              <circle cx="10" cy="8" r="5" />
              <path d="M2 21a8 8 0 0 1 10.434-7.62" />
              <circle cx="18" cy="18" r="3" />
              <path d="m22 22-1.9-1.9" />
            </svg>
          </span>
          <b>{searching ? "Anggota tidak ditemukan" : "Belum ada anggota"}</b>
          {searching && <p>Coba gunakan username lain.</p>}
        </div>
      )}

      {data && items.length > 0 && (
        <div
          key={`${keyword}-${data.page}`}
          className={`cm-member-scroll ${loading ? "cm-busy" : ""}`}
        >
          {searching ? (
            <>
              <p className="cm-found">{number(data.total)} anggota ditemukan</p>
              <ul className="cm-member-list">{items.map(row)}</ul>
            </>
          ) : (
            <>
              {admins.length > 0 && (
                <>
                  <h4 className="cm-list-title">
                    ADMIN KOMUNITAS ({number(adminTotal)})
                  </h4>
                  <ul className="cm-member-list">{admins.map(row)}</ul>
                </>
              )}
              {members.length > 0 && (
                <>
                  <h4 className="cm-list-title">
                    ANGGOTA ({number(memberCount)})
                  </h4>
                  <ul className="cm-member-list">{members.map(row)}</ul>
                </>
              )}
            </>
          )}
        </div>
      )}

      {data && (
        <PageNumbers
          page={data.page}
          lastPage={data.lastPage}
          disabled={loading}
          onChange={setPage}
        />
      )}

      {menu && (
        <div
          className="cm-menu-pop cm-member-pop"
          role="menu"
          style={{ top: menu.top, right: menu.right }}
        >
          {canPromote && (
            <button
              type="button"
              role="menuitem"
              onClick={() => {
                setAction({ type: "promote", person: menu.person });
                setMenu(null);
              }}
            >
              <ShieldIcon /> Jadikan Admin
            </button>
          )}
          {canDemote && (
            <button
              type="button"
              role="menuitem"
              onClick={() => {
                setAction({ type: "demote", person: menu.person });
                setMenu(null);
              }}
            >
              <ShieldIcon /> Turunkan Admin
            </button>
          )}
          <button
            type="button"
            role="menuitem"
            className="danger"
            onClick={() => {
              setAction({ type: "kick", person: menu.person });
              setMenu(null);
            }}
          >
            <UserMinusIcon /> Keluarkan
          </button>
        </div>
      )}

      {action?.type === "demote" && (
        <DemoteDialog
          person={action.person}
          busy={busy}
          onConfirm={run}
          onClose={() => setAction(null)}
        />
      )}

      {action && action.type !== "demote" && (
        <MemberActionDialog
          type={action.type}
          person={action.person}
          adminCount={adminAll}
          adminMax={adminMax}
          busy={busy}
          onConfirm={run}
          onClose={() => setAction(null)}
        />
      )}

      {result && (
        <CommunitySuccessDialog
          title={result.title}
          message={result.message}
          tone={result.tone}
          onClose={() => {
            const again = result.reload;
            setResult(null);
            if (again) setReload((n) => n + 1);
          }}
        />
      )}
    </section>
  );
}

export default CommunityMembers;
