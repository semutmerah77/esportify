import { useEffect, useRef, useState } from "react";
import {
  useLocation,
  useNavigate,
  useOutletContext,
  useParams,
} from "react-router-dom";
import Icon from "../../components/icon";
import Avatar from "../../components/user/Avatar";
import PostCard from "../../components/komunitas/PostCard";
import CommunitySuccessDialog from "../../components/komunitas/CommunitySuccessDialog";
import {
  MoreVerticalIcon,
  ReplyIcon,
  renderTagged,
} from "../../components/komunitas/PostIcons";
import { useAuth } from "../../context/AuthContext"; // sesuaikan path bila beda
import { createComment, getPost, isAbort } from "../../services/komunitasApi";
import { patchFeedPost } from "../../services/communityFeedCache";
import { timeAgo } from "../../utils/timeAgo";
import "../../styles/komunitas.css";

const MAX_COMMENT = 500;

function CommentRow({ comment, mine, onReply, onMore }) {
  return (
    <li className="cm-comment">
      <Avatar
        src={comment.author?.avatar}
        name={comment.author?.username ?? "?"}
        size={32}
      />
      <div className="cm-comment-main">
        <div className="cm-comment-head">
          <b>@{comment.author?.username ?? "-"}</b>
          {mine && <span className="cm-tag">Anda</span>}
          <span className="cm-post-time">· {timeAgo(comment.createdAt)}</span>
        </div>
        {comment.deleted ? (
          <p className="cm-deleted">
            {comment.note || "Konten ini telah dihapus oleh admin komunitas"}
          </p>
        ) : (
          <>
            <p className="cm-comment-text">{renderTagged(comment.text)}</p>
            <button type="button" className="cm-reply-btn" onClick={onReply}>
              <ReplyIcon /> Balas
            </button>
          </>
        )}
      </div>
      <button
        type="button"
        className="cm-post-more"
        aria-label="Menu komentar"
        onClick={onMore}
      >
        <MoreVerticalIcon size={14} />
      </button>
    </li>
  );
}

// Detail posting + komentar (satu tingkat). Rute: /komunitas/:id/posting/:postId
function PostDetail() {
  const { id, postId } = useParams();
  const navigate = useNavigate();
  const location = useLocation();
  const { user } = useAuth();
  const ctx = useOutletContext();
  const avatar = ctx?.profile?.avatar;
  const me = ctx?.profile?.username ?? user?.username ?? "";

  const [post, setPost] = useState(undefined); // undefined = memuat, null = gagal
  const [comments, setComments] = useState([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [error, setError] = useState({ message: "", status: 0 });
  const [more, setMore] = useState(false);
  const [text, setText] = useState("");
  const [sending, setSending] = useState(false);
  const [result, setResult] = useState(null);
  const [reload, setReload] = useState(0);
  const inputRef = useRef(null);

  useEffect(() => {
    const ctrl = new AbortController();
    setPost(undefined);
    setComments([]);
    setError({ message: "", status: 0 });
    getPost(postId, { page: 1, signal: ctrl.signal })
      .then((res) => {
        if (!res.post)
          setError({ message: "Posting tidak ditemukan.", status: 404 });
        setPost(res.post);
        setComments(res.comments);
        setPage(1);
        setLastPage(res.lastPage);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setError({
          message:
            err.status === 403
              ? "Hanya anggota komunitas yang dapat melihat posting ini."
              : err.status === 404
                ? "Posting tidak ditemukan."
                : err.message || "Posting gagal dimuat.",
          status: err.status ?? 0,
        });
        setPost(null);
      });
    return () => ctrl.abort();
  }, [postId, reload]);

  const back = () => {
    if (window.history.length > 1) navigate(-1);
    else navigate(`/komunitas/${id}?tab=beranda`, { state: location.state });
  };

  const header = (
    <button type="button" className="cm-back" onClick={back}>
      <Icon name="chevron-left" size={28} /> Kembali
    </button>
  );

  const loadMore = async () => {
    if (more || page >= lastPage) return;
    setMore(true);
    try {
      const res = await getPost(postId, { page: page + 1 });
      setComments((list) => {
        const seen = new Set(list.map((c) => c.id));
        return [...list, ...res.comments.filter((c) => !seen.has(c.id))];
      });
      setPage(page + 1);
      setLastPage(res.lastPage);
    } catch (err) {
      setResult({
        title: "Gagal memuat",
        message: err.message || "Komentar berikutnya gagal dimuat.",
        tone: "error",
      });
    } finally {
      setMore(false);
    }
  };

  const send = async () => {
    if (sending || text.trim() === "") return;
    setSending(true);
    try {
      const res = await createComment(postId, text);
      setComments((list) => [...list, res.comment]);
      setPost((p) => ({ ...p, comments: res.count }));
      patchFeedPost(id, Number(postId), { comments: res.count });
      setText("");
    } catch (err) {
      setResult({
        title: "Gagal mengirim komentar",
        message: err.message || "Komentar gagal dikirim. Coba lagi.",
        tone: "error",
        reload:
          err.status === 404 ||
          (err.status === 422 && /dihapus/i.test(err.message || "")),
      });
    } finally {
      setSending(false);
    }
  };

  // Balas: cukup mengisi "@username " di awal kolom komentar (endpoint sama)
  const reply = (username) => {
    setText(`@${username} `.slice(0, MAX_COMMENT));
    inputRef.current?.focus();
  };

  const soon = () =>
    setResult({
      title: "Segera hadir",
      message: "Menu ini sedang disiapkan.",
      tone: "info",
    });

  if (post === undefined) {
    return (
      <div className="cm-page wide">
        {header}
        <div className="cm-post cm-skel" style={{ height: 320 }} />
        <div className="cm-post cm-skel" style={{ height: 240 }} />
      </div>
    );
  }

  if (post === null) {
    return (
      <div className="cm-page wide">
        {header}
        <div className="cm-empty">
          <Icon name="info" size={28} />
          <p>{error.message}</p>
          {error.status === 403 ? (
            <button
              type="button"
              className="cm-btn primary"
              onClick={() => navigate(`/komunitas/${id}`)}
            >
              Lihat profil komunitas
            </button>
          ) : (
            error.status !== 404 && (
              <button
                type="button"
                className="cm-btn primary"
                onClick={() => setReload((n) => n + 1)}
              >
                Coba lagi
              </button>
            )
          )}
        </div>
      </div>
    );
  }

  return (
    <div className="cm-page wide">
      {header}

      <PostCard post={post} detail onMore={soon} />

      {!post.deleted && (
        <section className="cm-panel cm-comments">
          <h3>Komentar ({post.comments.toLocaleString("id-ID")})</h3>

          {comments.length === 0 ? (
            <p className="cm-empty-text">
              Belum ada komentar. Jadilah yang pertama.
            </p>
          ) : (
            <ul className="cm-comment-list">
              {comments.map((c) => (
                <CommentRow
                  key={c.id}
                  comment={c}
                  mine={c.author?.username === me}
                  onReply={() => reply(c.author?.username)}
                  onMore={soon}
                />
              ))}
            </ul>
          )}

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

          <form
            className="cm-comment-form"
            onSubmit={(e) => {
              e.preventDefault();
              send();
            }}
          >
            <Avatar src={avatar} name={me} size={32} />
            <label className="cm-comment-input">
              <input
                ref={inputRef}
                type="text"
                value={text}
                maxLength={MAX_COMMENT}
                placeholder="Tulis komentar..."
                onChange={(e) => setText(e.target.value)}
              />
              <small>
                {text.length}/{MAX_COMMENT}
              </small>
            </label>
            <button
              type="submit"
              className="cm-btn primary"
              disabled={sending || text.trim() === ""}
            >
              {sending ? "Mengirim..." : "Kirim"}
            </button>
          </form>
        </section>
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
    </div>
  );
}

export default PostDetail;
