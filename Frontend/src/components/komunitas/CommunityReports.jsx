import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import Icon from "../icon";
import Avatar from "../user/Avatar";
import ReportActionDialog from "./ReportActionDialog";
import CommunitySuccessDialog from "./CommunitySuccessDialog";
import { ShieldCheckIcon, renderTagged } from "./PostIcons";
import {
  getReportDetail,
  getReports,
  isAbort,
  resolveReport,
} from "../../services/komunitasApi";
import { timeAgo } from "../../utils/timeAgo";

const keyOf = (it) => `${it.kind}-${it.contentId}`;

// Tab "Laporan" (Admin Komunitas). Dimuat saat tab dibuka; rincian pelapor
// dimuat saat "Detail laporan" dibuka. Setelah tindakan, item dibuang dari state.
function CommunityReports({ communityId, myUsername, onCount }) {
  const navigate = useNavigate();
  const [items, setItems] = useState(null);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [total, setTotal] = useState(0);
  const [error, setError] = useState("");
  const [more, setMore] = useState(false);
  const [reload, setReload] = useState(0);
  const [action, setAction] = useState(null); // {type, item}
  const [busy, setBusy] = useState(false);
  const [actionError, setActionError] = useState(""); // error keterangan di dalam dialog
  const [result, setResult] = useState(null);
  const [details, setDetails] = useState({}); // key -> {open, loading, data, error, more}

  useEffect(() => {
    const ctrl = new AbortController();
    setError("");
    getReports(communityId, { page: 1, signal: ctrl.signal })
      .then((res) => {
        setItems(res.items);
        setPage(1);
        setLastPage(res.lastPage);
        setTotal(res.total);
        onCount?.(res.total);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setItems((l) => l ?? []);
        setError(
          err.status === 403
            ? "Hanya Admin Komunitas yang dapat melihat laporan."
            : err.message || "Laporan gagal dimuat.",
        );
      });
    return () => ctrl.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [communityId, reload]);

  const loadMore = async () => {
    if (more || page >= lastPage) return;
    setMore(true);
    try {
      const res = await getReports(communityId, { page: page + 1 });
      setItems((list) => {
        const seen = new Set(list.map(keyOf));
        return [...list, ...res.items.filter((i) => !seen.has(keyOf(i)))];
      });
      setPage(page + 1);
      setLastPage(res.lastPage);
    } catch (err) {
      setResult({
        title: "Gagal memuat",
        message: err.message || "Laporan berikutnya gagal dimuat.",
        tone: "error",
      });
    } finally {
      setMore(false);
    }
  };

  const patchDetail = (key, patch) =>
    setDetails((d) => ({ ...d, [key]: { ...d[key], ...patch } }));

  const toggleDetail = async (item) => {
    const key = keyOf(item);
    const cur = details[key];
    if (cur?.data || cur?.loading) {
      patchDetail(key, { open: !cur.open });
      return;
    }
    patchDetail(key, { open: true, loading: true, error: "" });
    try {
      const data = await getReportDetail(item.kind, item.contentId, {
        page: 1,
      });
      patchDetail(key, { loading: false, data });
    } catch (err) {
      patchDetail(key, {
        loading: false,
        error: err.message || "Rincian laporan gagal dimuat.",
      });
    }
  };

  const moreDetail = async (item) => {
    const key = keyOf(item);
    const cur = details[key]?.data;
    if (!cur || details[key]?.more || cur.page >= cur.lastPage) return;
    patchDetail(key, { more: true });
    try {
      const res = await getReportDetail(item.kind, item.contentId, {
        page: cur.page + 1,
      });
      setDetails((d) => ({
        ...d,
        [key]: {
          ...d[key],
          more: false,
          data: {
            ...cur,
            reports: [...cur.reports, ...res.reports],
            page: res.page,
            lastPage: res.lastPage,
          },
        },
      }));
    } catch {
      patchDetail(key, { more: false });
    }
  };

  const removeItem = (item) => {
    setItems((list) => list.filter((i) => keyOf(i) !== keyOf(item)));
    setTotal((t) => {
      const next = Math.max(0, t - 1);
      onCount?.(next);
      return next;
    });
  };

  // wajib_keterangan dari daftar, atau dari detail kalau sudah dibuka (lebih baru)
  const needNoteOf = (item) =>
    details[keyOf(item)]?.data?.needNote ?? item.needNote ?? false;
  const maxNoteOf = (item) => details[keyOf(item)]?.data?.maxNote ?? 500;

  const confirm = async (note = "") => {
    if (busy || !action) return;
    const { type, item } = action;
    setBusy(true);
    setActionError("");
    try {
      const res = await resolveReport(item.kind, item.contentId, type, note);
      removeItem(item);
      setAction(null);
      setResult(
        type === "tolak"
          ? {
              title: "Laporan ditolak",
              message: res.message || "Konten tetap ditampilkan.",
            }
          : {
              title: "Laporan ditindaklanjuti",
              message:
                res.message ||
                (type === "hapus-keluarkan"
                  ? "Konten telah dihapus dan penulis dikeluarkan dari komunitas."
                  : "Konten telah dihapus dari komunitas."),
            },
      );
    } catch (err) {
      const raw = err.fields?.keterangan;
      const noteMsg = Array.isArray(raw) ? raw[0] : raw;
      if (err.status === 422 && noteMsg) {
        // Kolom keterangan sudah tampil: tampilkan error di dialog (mis. maks 500)
        if (needNoteOf(item)) {
          setActionError(noteMsg);
          return;
        }
        // Kategori terbanyak berubah jadi "Lainnya" (ada laporan baru): muat ulang
        setAction(null);
        setDetails({});
        setReload((n) => n + 1);
        setResult({
          title: "Laporan diperbarui",
          message:
            "Ada laporan baru sehingga kategori terbanyak menjadi Lainnya. Data laporan sudah dimuat ulang, isi keterangan pelanggaran lalu coba lagi.",
          tone: "info",
        });
        return;
      }
      setAction(null);
      if (err.status === 404 || err.status === 422) removeItem(item);
      setResult({
        title: "Gagal memproses laporan",
        message: err.message || "Laporan gagal diproses. Coba lagi.",
        tone: "error",
      });
    } finally {
      setBusy(false);
    }
  };

  const view = (item) => {
    if (!item.content.postId) {
      setResult({
        title: "Konten tidak dapat dibuka",
        message: "ID posting tidak tersedia dari server.",
        tone: "error",
      });
      return;
    }
    // Posting: Beranda dengan posting disematkan & disorot (?sorot).
    // Komentar: Detail Posting dengan komentar disorot (TSK-191).
    if (item.kind === "posting") {
      navigate(
        `/komunitas/${communityId}?tab=beranda&sorot=${item.content.postId}`,
      );
      return;
    }
    navigate(`/komunitas/${communityId}/posting/${item.content.postId}`, {
      state: { role: "Admin", highlight: item.contentId },
    });
  };

  const topCountOf = (item) => {
    if (item.topCount > 0) return item.topCount;
    const s = details[keyOf(item)]?.data?.summary;
    return s?.find((x) => x.category === item.topCategory)?.count ?? 0;
  };

  return (
    <section className="cm-panel cm-rp">
      {items === null && (
        <div aria-hidden="true">
          {[0, 1].map((n) => (
            <div
              key={n}
              className="cm-rp-card cm-skel"
              style={{ height: 170 }}
            />
          ))}
        </div>
      )}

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

      {items && items.length === 0 && !error && (
        <div className="cm-locked">
          <span className="cm-lock-ic">
            <ShieldCheckIcon size={24} />
          </span>
          <b>Tidak ada laporan yang menunggu</b>
          <p>Laporan posting dan komentar dari anggota akan muncul di sini.</p>
        </div>
      )}

      {items && items.length > 0 && (
        <>
          <h3 className="cm-rp-title">Laporan menunggu ({total})</h3>
          <ul className="cm-rp-list">
            {items.map((it) => {
              const key = keyOf(it);
              const d = details[key];
              const own =
                it.own ||
                (!!myUsername && it.content.author?.username === myUsername);
              // tindakan_tersedia dari BE (detail lebih baru); cadangan bila belum ada
              const acts =
                d?.data?.actions ??
                it.actions ??
                (own ? [] : ["hapus", "hapus_keluarkan", "tolak"]);
              const can = (a) => acts.includes(a);
              const ownNote =
                d?.data?.ownNote ||
                it.ownNote ||
                "Kamu satu-satunya Admin Komunitas, sehingga atas kontenmu sendiri hanya dapat memilih Hapus Konten.";
              return (
                <li key={key} className="cm-rp-card">
                  <div className="cm-rp-top">
                    <span className="cm-rp-kind">
                      {it.kind === "posting" ? "Posting" : "Komentar"}
                    </span>
                    <Avatar
                      src={it.content.author?.avatar}
                      name={it.content.author?.username ?? "?"}
                      size={28}
                    />
                    <b>@{it.content.author?.username ?? "-"}</b>
                    {own && <span className="cm-tag">Kontenmu</span>}
                    <span className="cm-post-time">
                      {timeAgo(it.content.createdAt)}
                    </span>
                    {it.kind === "komentar" && it.content.postAuthor && (
                      <span className="cm-rp-on">
                        pada posting @{it.content.postAuthor.username}
                      </span>
                    )}
                    <span className="cm-rp-count">{it.count} pelapor</span>
                  </div>

                  <div className="cm-rp-body">
                    <p className="cm-rp-text">
                      {renderTagged(it.content.text, [])}
                    </p>
                    {it.content.photo && (
                      <img
                        className="cm-rp-thumb"
                        src={it.content.photo}
                        alt="Foto konten"
                        loading="lazy"
                      />
                    )}
                  </div>

                  <button
                    type="button"
                    className="cm-rp-link"
                    onClick={() => view(it)}
                  >
                    Lihat konten <Icon name="external-link" size={13} />
                  </button>

                  <button
                    type="button"
                    className="cm-rp-toggle"
                    aria-expanded={!!d?.open}
                    onClick={() => toggleDetail(it)}
                  >
                    Detail laporan{" "}
                    <Icon
                      name={d?.open ? "chevron-up" : "chevron-down"}
                      size={14}
                    />
                  </button>

                  {d?.open && (
                    <div className="cm-rp-detail">
                      {d.loading && (
                        <div
                          className="cm-skel"
                          style={{ height: 90 }}
                          aria-hidden="true"
                        />
                      )}
                      {d.error && <p className="cm-rp-err">{d.error}</p>}
                      {d.data && (
                        <div className="cm-rp-scroll">
                          <table className="cm-rp-table">
                            <thead>
                              <tr>
                                <th>Pelapor</th>
                                <th>Kategori</th>
                                <th>Keterangan</th>
                                <th>Waktu</th>
                              </tr>
                            </thead>
                            <tbody>
                              {d.data.reports.map((r) => (
                                <tr key={r.id}>
                                  <td>@{r.reporter?.username ?? "-"}</td>
                                  <td>{r.category}</td>
                                  <td>{r.note || "-"}</td>
                                  <td>{timeAgo(r.createdAt)}</td>
                                </tr>
                              ))}
                            </tbody>
                          </table>
                          {d.data.page < d.data.lastPage && (
                            <button
                              type="button"
                              className="cm-btn"
                              disabled={d.more}
                              onClick={() => moreDetail(it)}
                            >
                              {d.more ? "Memuat..." : "Muat lebih banyak"}
                            </button>
                          )}
                        </div>
                      )}
                    </div>
                  )}

                  {own && (
                    <p
                      className={`cm-rp-own ${can("hapus") ? "solo" : "locked"}`}
                    >
                      <Icon name={can("hapus") ? "info" : "lock"} size={14} />{" "}
                      {can("hapus")
                        ? ownNote
                        : "Laporan atas kontenmu ditindaklanjuti oleh Admin Komunitas lain."}
                    </p>
                  )}
                  <div className="cm-rp-foot">
                    <button
                      type="button"
                      className="cm-rp-reject"
                      disabled={!can("tolak")}
                      onClick={() => setAction({ type: "tolak", item: it })}
                    >
                      Tolak Laporan
                    </button>
                    <button
                      type="button"
                      className="cm-rp-btn out"
                      disabled={!can("hapus_keluarkan")}
                      onClick={() =>
                        setAction({ type: "hapus-keluarkan", item: it })
                      }
                    >
                      Hapus &amp; Keluarkan Penulis
                    </button>
                    <button
                      type="button"
                      className="cm-rp-btn solid"
                      disabled={!can("hapus")}
                      onClick={() => setAction({ type: "hapus", item: it })}
                    >
                      Hapus Konten
                    </button>
                  </div>
                </li>
              );
            })}
          </ul>

          {page < lastPage && (
            <div className="cm-more-wrap">
              <button
                type="button"
                className="cm-btn"
                disabled={more}
                onClick={loadMore}
              >
                {more ? "Memuat..." : "Muat lebih banyak"}
              </button>
            </div>
          )}
        </>
      )}

      {action && (
        <ReportActionDialog
          type={action.type}
          item={action.item}
          topCount={topCountOf(action.item)}
          needNote={needNoteOf(action.item)}
          maxNote={maxNoteOf(action.item)}
          error={actionError}
          busy={busy}
          onConfirm={confirm}
          onClose={() => {
            setAction(null);
            setActionError("");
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
    </section>
  );
}

export default CommunityReports;
