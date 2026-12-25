import { useEffect, useState } from "react";
import { useLocation, useNavigate, useSearchParams } from "react-router-dom";
import Icon from "../icon";
import PostCard from "./PostCard";
import PostComposer from "./PostComposer";
import DeleteContentDialog from "./DeleteContentDialog";
import ReportDialog from "./ReportDialog";
import CommunitySuccessDialog from "./CommunitySuccessDialog";
import {
  createPost,
  deletePost,
  getCommunityHome,
  isAbort,
  reportContent,
} from "../../services/komunitasApi";
import { getFeed, setFeed } from "../../services/communityFeedCache";

// Tab "Beranda" komunitas: kotak buat posting + daftar posting (10 per halaman).
function CommunityHome({ communityId, avatar, username, isAdmin = false }) {
  const navigate = useNavigate();
  const location = useLocation();
  const [params] = useSearchParams();
  // ?sorot={id_posting} dari "Lihat konten" di tab Laporan (khusus admin)
  const sorot = isAdmin ? params.get("sorot") : null;
  const cached = sorot ? null : getFeed(communityId);
  const [highlightId, setHighlightId] = useState(null);

  const [posts, setPosts] = useState(cached?.posts ?? null);
  const [page, setPage] = useState(cached?.page ?? 1);
  const [lastPage, setLastPage] = useState(cached?.lastPage ?? 1);
  const [more, setMore] = useState(false);
  const [posting, setPosting] = useState(false);
  const [error, setError] = useState("");
  const [result, setResult] = useState(null);
  const [reload, setReload] = useState(0);
  const [target, setTarget] = useState(null); // posting yang akan dihapus (admin)
  const [deleting, setDeleting] = useState(false);
  const [reportTarget, setReportTarget] = useState(null); // posting yang akan dilaporkan
  const [reporting, setReporting] = useState(false);

  // Satu request untuk halaman 1. Kalau cache masih segar, tidak ada request.
  useEffect(() => {
    const fresh = !sorot && reload === 0 ? getFeed(communityId) : null;
    if (fresh) {
      // Kembali dari tampilan sorot ke beranda biasa: pakai cache
      setPosts(fresh.posts);
      setPage(fresh.page);
      setLastPage(fresh.lastPage);
      setHighlightId(null);
      return undefined;
    }
    const ctrl = new AbortController();
    setError("");
    if (sorot) setPosts(null);
    getCommunityHome(communityId, { page: 1, sorot, signal: ctrl.signal })
      .then((res) => {
        setPosts(res.posts);
        setPage(1);
        setLastPage(res.lastPage);
        if (sorot) {
          setHighlightId(res.highlightId);
          if (res.highlightId === null)
            setResult({
              title: "Posting tidak ditemukan",
              message: "Posting tidak ditemukan atau sudah dihapus.",
              tone: "error",
            });
          else window.scrollTo({ top: 0 });
        } else setHighlightId(null);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setPosts((p) => p ?? []);
        setError(
          err.status === 403
            ? "Hanya anggota komunitas yang dapat melihat posting."
            : err.message || "Posting gagal dimuat.",
        );
      });
    return () => ctrl.abort();
  }, [communityId, reload, sorot]);

  // Beranda dengan sorotan tidak disimpan ke cache (urutannya berbeda)
  useEffect(() => {
    if (posts && !sorot) setFeed(communityId, { posts, page, lastPage });
  }, [communityId, posts, page, lastPage, sorot]);

  const loadMore = async () => {
    if (more || page >= lastPage) return;
    setMore(true);
    try {
      const res = await getCommunityHome(communityId, {
        page: page + 1,
        sorot,
      });
      setPosts((list) => {
        const seen = new Set(list.map((p) => p.id));
        return [...list, ...res.posts.filter((p) => !seen.has(p.id))];
      });
      setPage(page + 1);
      setLastPage(res.lastPage);
    } catch (err) {
      setResult({
        title: "Gagal memuat",
        message: err.message || "Posting berikutnya gagal dimuat.",
        tone: "error",
      });
    } finally {
      setMore(false);
    }
  };

  // Posting baru ditaruh paling atas tanpa memuat ulang beranda
  const submit = async ({ text, file }) => {
    setPosting(true);
    try {
      const res = await createPost(communityId, { text, file });
      setPosts((list) => [res.post, ...(list ?? [])]);
      setResult({
        title: "Posting berhasil dibuat",
        message:
          res.message || "Posting kamu sudah tampil di beranda komunitas.",
      });
      return true;
    } catch (err) {
      setResult({
        title: "Gagal memposting",
        message: err.message || "Posting gagal dikirim. Coba lagi.",
        tone: "error",
      });
      return false;
    } finally {
      setPosting(false);
    }
  };

  // Hapus posting (Admin Komunitas): item dibuang dari state, tanpa memuat ulang
  const confirmDelete = async (category, note) => {
    if (deleting || !target) return;
    const post = target;
    setDeleting(true);
    try {
      const res = await deletePost(post.id, category, note);
      setPosts((list) => list.filter((p) => p.id !== post.id));
      setTarget(null);
      setResult({
        title: "Posting dihapus",
        message:
          post.author?.username === username
            ? res.message || "Posting berhasil dihapus."
            : "Penulis telah menerima notifikasi.",
      });
    } catch (err) {
      setTarget(null);
      if (err.status === 404 || err.status === 422)
        setPosts((list) => list.filter((p) => p.id !== post.id));
      setResult({
        title: "Gagal menghapus",
        message: err.message || "Posting gagal dihapus. Coba lagi.",
        tone: "error",
      });
    } finally {
      setDeleting(false);
    }
  };

  // Posting yang sudah dilaporkan: isi dikosongkan, hanya keterangan yang tampil
  const markReported = (postId, note) =>
    setPosts((list) =>
      list.map((p) =>
        p.id === postId
          ? {
              ...p,
              reported: true,
              reportNote: note || "Kamu telah melaporkan posting ini",
              canReport: false,
              text: "",
              photo: null,
              author: null,
              tags: [],
            }
          : p,
      ),
    );

  const confirmReport = async ({ category, note }) => {
    if (reporting || !reportTarget) return;
    const post = reportTarget;
    setReporting(true);
    try {
      const res = await reportContent("posting", post.id, { category, note });
      markReported(post.id, res.note);
      setReportTarget(null);
      setResult({
        title: "Laporan terkirim",
        message:
          res.message || "Laporan kamu akan ditinjau oleh Admin Komunitas.",
      });
    } catch (err) {
      setReportTarget(null);
      if (err.status === 404)
        setPosts((list) => list.filter((p) => p.id !== post.id));
      else if (
        err.status === 422 &&
        /sudah melaporkan/i.test(err.message || "")
      )
        markReported(post.id);
      setResult({
        title: "Gagal melaporkan",
        message: err.message || "Laporan gagal dikirim. Coba lagi.",
        tone: "error",
      });
    } finally {
      setReporting(false);
    }
  };

  const open = (post) =>
    navigate(`/komunitas/${communityId}/posting/${post.id}`, {
      state: { ...location.state, role: isAdmin ? "Admin" : "Anggota" },
    });

  return (
    <>
      <PostComposer
        communityId={communityId}
        avatar={avatar}
        username={username}
        busy={posting}
        onSubmit={submit}
        onInvalid={(message) =>
          setResult({ title: "Foto tidak valid", message, tone: "error" })
        }
      />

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

      {posts === null && (
        <div aria-hidden="true">
          {[0, 1].map((n) => (
            <div key={n} className="cm-post cm-skel" style={{ height: 150 }} />
          ))}
        </div>
      )}

      {posts && posts.length === 0 && !error && (
        <section className="cm-panel">
          <div className="cm-locked">
            <span className="cm-lock-ic">
              <Icon name="users-round" size={24} />
            </span>
            <b>Belum ada posting di komunitas ini.</b>
            <p>Jadilah yang pertama menulis sesuatu untuk komunitas.</p>
          </div>
        </section>
      )}

      {posts &&
        posts.map((p) => (
          <PostCard
            key={p.id}
            post={p}
            highlight={highlightId !== null && p.id === highlightId}
            isAdmin={isAdmin && p.author?.username !== username}
            onOpen={() => open(p)}
            onDelete={() => setTarget(p)}
            onReport={() => setReportTarget(p)}
          />
        ))}

      {posts && page < lastPage && (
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

      {target && (
        <DeleteContentDialog
          kind="posting"
          reportCount={target.reportCount}
          busy={deleting}
          onConfirm={confirmDelete}
          onClose={() => setTarget(null)}
        />
      )}

      {reportTarget && (
        <ReportDialog
          kind="posting"
          busy={reporting}
          onConfirm={confirmReport}
          onClose={() => setReportTarget(null)}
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

export default CommunityHome;
