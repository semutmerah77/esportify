import PlayerAvatarLink from "../user/PlayerAvatarLink";
import Icon from "../icon";
import ContentMenu from "./ContentMenu";
import { CommentIcon, renderTagged } from "./PostIcons";
import { timeAgo } from "../../utils/timeAgo";

// Kartu posting. detail = true: dipakai di halaman detail (tanpa tautan "Lihat komentar").
// Posting yang sudah dilaporkan oleh pengguna ini hanya menampilkan keterangannya (R15.06).
function PostCard({
  post,
  detail = false,
  isAdmin = false,
  highlight = false,
  onOpen,
  onDelete,
  onReport,
}) {
  if (post.reported) {
    return (
      <article className={`cm-post cm-reported ${detail ? "is-detail" : ""}`}>
        <Icon name="eye-off" size={16} />
        <span>{post.reportNote || "Kamu telah melaporkan posting ini"}</span>
      </article>
    );
  }

  return (
    <article
      className={`cm-post ${detail ? "is-detail" : ""} ${highlight ? "hl" : ""}`}
    >
      <header className="cm-post-head">
        <PlayerAvatarLink
          id={post.author?.id}
          area="komunitas"
          src={post.author?.avatar}
          name={post.author?.username ?? "?"}
          size={40}
        />
        <b>@{post.author?.username ?? "-"}</b>
        <i className="cm-dot" aria-hidden="true">
          ·
        </i>
        <span className="cm-post-time">{timeAgo(post.createdAt)}</span>
        {highlight && <span className="cm-flag-tag">Dilaporkan</span>}
        <ContentMenu
          canDelete={isAdmin}
          canReport={post.canReport}
          deleteLabel="Hapus Posting"
          reportLabel="Laporkan Posting"
          label="Menu posting"
          onDelete={onDelete}
          onReport={onReport}
        />
      </header>

      {post.text && (
        <p className="cm-post-text">{renderTagged(post.text, post.tags)}</p>
      )}
      {post.photo && (
        <img
          className="cm-post-photo"
          src={post.photo}
          alt="Foto posting"
          loading="lazy"
        />
      )}
      <footer className="cm-post-foot">
        <span>
          <CommentIcon /> {post.comments.toLocaleString("id-ID")} komentar
        </span>
        {!detail && (
          <>
            <i aria-hidden="true">·</i>
            <button type="button" className="cm-link-btn" onClick={onOpen}>
              Lihat komentar
            </button>
          </>
        )}
      </footer>
    </article>
  );
}

export default PostCard;
