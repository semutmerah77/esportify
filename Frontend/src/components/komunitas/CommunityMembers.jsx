import { useEffect, useState } from "react";
import Icon from "../icon";
import Avatar from "../user/Avatar";
import PageNumbers from "./PageNumbers";
import { getCommunityMembers, isAbort } from "../../services/komunitasApi";
import { longDateId } from "../../utils/shortDate";

const number = (n) => Number(n || 0).toLocaleString("id-ID");

// Baris milik sendiri diberi sorotan (tanpa label), sesuai desain.
function MemberRow({ person, me }) {
  const isAdmin = person.role === "Admin";
  return (
    <li className={`cm-member ${me ? "me" : ""}`}>
      <Avatar src={person.avatar} name={person.username} size={40} />
      <b>
        @{person.username}
        {isAdmin && <span className="cm-tag">Admin Komunitas</span>}
      </b>
      <small className="cm-joined">
        Bergabung {longDateId(person.joinedAt)}
      </small>
    </li>
  );
}

// Tab "Anggota": dimuat saat tab dibuka. Pencarian username (debounce 450 ms).
function CommunityMembers({ communityId, myUsername }) {
  const [input, setInput] = useState("");
  const [keyword, setKeyword] = useState("");
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [adminTotal, setAdminTotal] = useState(0);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);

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
    getCommunityMembers(communityId, { keyword, page, signal: ctrl.signal })
      .then((res) => {
        setData(res);
        if (!keyword) setAdminTotal(res.adminCount);
        else if (page === 1)
          setAdminTotal(res.items.filter((i) => i.role === "Admin").length);
        setLoading(false);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setError(err.message || "Daftar anggota gagal dimuat.");
        setLoading(false);
      });
    return () => ctrl.abort();
  }, [communityId, keyword, page, reload]);

  const items = data?.items ?? [];
  const admins = items.filter((i) => i.role === "Admin");
  const members = items.filter((i) => i.role !== "Admin");
  const memberCount = Math.max(0, (data?.total ?? 0) - adminTotal);
  const searching = keyword !== "";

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
              <ul className="cm-member-list">
                {items.map((p) => (
                  <MemberRow
                    key={p.id}
                    person={p}
                    me={p.username === myUsername}
                  />
                ))}
              </ul>
            </>
          ) : (
            <>
              {admins.length > 0 && (
                <>
                  <h4 className="cm-list-title">
                    ADMIN KOMUNITAS ({number(adminTotal)})
                  </h4>
                  <ul className="cm-member-list">
                    {admins.map((p) => (
                      <MemberRow
                        key={p.id}
                        person={p}
                        me={p.username === myUsername}
                      />
                    ))}
                  </ul>
                </>
              )}
              {members.length > 0 && (
                <>
                  <h4 className="cm-list-title">
                    ANGGOTA ({number(memberCount)})
                  </h4>
                  <ul className="cm-member-list">
                    {members.map((p) => (
                      <MemberRow
                        key={p.id}
                        person={p}
                        me={p.username === myUsername}
                      />
                    ))}
                  </ul>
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
    </section>
  );
}

export default CommunityMembers;
