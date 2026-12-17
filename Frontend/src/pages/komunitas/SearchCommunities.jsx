import { useEffect, useMemo, useRef, useState } from "react";
import { useNavigate } from "react-router-dom";
import Icon from "../../components/icon";
import CommunityCard from "../../components/komunitas/CommunityCard";
import PopularCarousel from "../../components/komunitas/PopularCarousel";
import PageNumbers from "../../components/komunitas/PageNumbers";
import {
  COMMUNITY_SORTS,
  getCommunities,
  searchCommunities,
  isAbort,
} from "../../services/komunitasApi";
import "../../styles/komunitas.css";

// R12.11: urutan dikirim ke BE (?urutan=), bawaan "populer"
const SORTS = COMMUNITY_SORTS.map(([key, label]) => ({ key, label }));

const time = (v) => {
  const t = new Date(String(v).replace(" ", "T")).getTime();
  return Number.isNaN(t) ? 0 : t;
};

// Hasil pencarian (/komunitas/cari) belum punya parameter urutan di kontrak:
// diurutkan di klien per halaman. "Populer" = urutan server.
function sortItems(items, key) {
  const list = [...items];
  if (key === "terbaru")
    list.sort((a, b) => time(b.publishedAt) - time(a.publishedAt));
  if (key === "terlama")
    list.sort((a, b) => time(a.publishedAt) - time(b.publishedAt));
  if (key === "anggota_terbanyak") list.sort((a, b) => b.members - a.members);
  return list;
}

function SearchCommunities() {
  const navigate = useNavigate();
  const [input, setInput] = useState("");
  const [keyword, setKeyword] = useState("");
  const [page, setPage] = useState(1);
  const [data, setData] = useState(null);
  const [popular, setPopular] = useState(null);
  const [error, setError] = useState("");
  const [loading, setLoading] = useState(true);
  const [reload, setReload] = useState(0);
  const [sort, setSort] = useState("populer");
  const [sortOpen, setSortOpen] = useState(false);
  const sortRef = useRef(null);

  useEffect(() => {
    const ctrl = new AbortController();
    setLoading(true);
    setError("");
    const run = keyword
      ? searchCommunities(keyword, page, { signal: ctrl.signal })
      : getCommunities(page, { signal: ctrl.signal, urutan: sort });
    run
      .then((res) => {
        setData(res);
        if (!keyword && res.popular) setPopular(res.popular);
        if (keyword) setPopular(null);
        setLoading(false);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setError(err.message || "Komunitas gagal dimuat.");
        setLoading(false);
      });
    return () => ctrl.abort();
  }, [keyword, page, sort, reload]);

  useEffect(() => {
    if (!sortOpen) return undefined;
    const close = (e) => {
      if (sortRef.current && !sortRef.current.contains(e.target))
        setSortOpen(false);
    };
    document.addEventListener("mousedown", close);
    return () => document.removeEventListener("mousedown", close);
  }, [sortOpen]);

  const submit = (e) => {
    e.preventDefault();
    setPage(1);
    setKeyword(input.trim());
  };

  const popularIds = useMemo(
    () => new Set((popular ?? []).map((c) => c.id)),
    [popular],
  );

  // Daftar biasa sudah diurutkan BE; hasil pencarian diurutkan di klien
  const items = useMemo(
    () => (keyword ? sortItems(data?.items ?? [], sort) : (data?.items ?? [])),
    [data, sort, keyword],
  );

  // Badge "Baru" dihitung di CommunityCard dari field "baru" BE (R12.12)
  const badgeOf = (c) => (popularIds.has(c.id) ? "popular" : null);

  // R12.13: komunitas yang sudah diikuti langsung dibuka ke beranda
  const open = (c) =>
    navigate(`/komunitas/${c.id}${c.joined ? "?tab=beranda" : ""}`, {
      state: { communityFrom: "search" },
    });

  const current = SORTS.find((s) => s.key === sort) ?? SORTS[0];
  const showPopular = !keyword && popular && popular.length > 0;

  return (
    <div className="cm-page wide">
      <h1 className="cm-title">Cari Komunitas</h1>

      {showPopular && (
        <section>
          <h2 className="cm-sub">Komunitas populer</h2>
          <PopularCarousel items={popular} onOpen={open} />
        </section>
      )}

      <h2 className="cm-sub">Daftar Komunitas</h2>

      <form className="cm-toolbar" onSubmit={submit}>
        <label className="cm-search">
          <Icon name="search" size={16} />
          <input
            type="text"
            maxLength={100}
            placeholder="Cari komunitas..."
            value={input}
            onChange={(e) => setInput(e.target.value)}
          />
        </label>
        <button type="submit" className="cm-btn primary">
          Cari
        </button>

        <div className="cm-sort" ref={sortRef}>
          <button
            type="button"
            className="cm-btn outline"
            aria-haspopup="listbox"
            aria-expanded={sortOpen}
            onClick={() => setSortOpen((v) => !v)}
          >
            <Icon name="arrow-up-down" size={14} /> {current.label}{" "}
            <Icon name="chevron-down" size={14} />
          </button>
          {sortOpen && (
            <ul className="cm-sort-menu" role="listbox">
              {SORTS.map((s) => (
                <li key={s.key}>
                  <button
                    type="button"
                    role="option"
                    aria-selected={s.key === sort}
                    onClick={() => {
                      if (s.key !== sort) {
                        setSort(s.key);
                        setPage(1);
                      }
                      setSortOpen(false);
                    }}
                  >
                    {s.label}
                    {s.key === sort && <Icon name="check" size={16} />}
                  </button>
                </li>
              ))}
            </ul>
          )}
        </div>
      </form>

      {error && (
        <div className="cm-banner" role="alert">
          <span>{error}</span>
          <button
            type="button"
            className="cm-btn"
            onClick={() => setReload((n) => n + 1)}
          >
            Muat ulang
          </button>
        </div>
      )}

      {loading && !data ? (
        <div className="cm-grid">
          {[0, 1, 2, 3, 4, 5].map((n) => (
            <div key={n} className="cm-card cm-skel" />
          ))}
        </div>
      ) : items.length === 0 && !error ? (
        <div className="cm-empty">
          <Icon name="search" size={28} />
          <p>
            {keyword ? "Komunitas tidak ditemukan." : "Belum ada komunitas."}
          </p>
        </div>
      ) : (
        <div className={`cm-grid ${loading ? "busy" : ""}`}>
          {items.map((c) => (
            <CommunityCard
              key={c.id}
              community={c}
              badge={badgeOf(c)}
              onOpen={() => open(c)}
            />
          ))}
        </div>
      )}

      {data && (
        <PageNumbers
          page={data.page}
          lastPage={data.lastPage}
          disabled={loading}
          onChange={(n) => {
            setPage(n);
            window.scrollTo({ top: 0, behavior: "smooth" });
          }}
        />
      )}
    </div>
  );
}

export default SearchCommunities;
