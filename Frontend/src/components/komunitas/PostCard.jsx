import Avatar from "../user/Avatar";
import ContentMenu from "./ContentMenu";
import { CommentIcon, renderTagged } from "./PostIcons";
import { timeAgo } from "../../utils/timeAgo";

// Kartu posting. detail = true: dipakai di halaman detail (tanpa tautan "Lihat komentar").
function PostCard({
  post,
  detail = false,
  isAdmin = false,
  onOpen,
  onDelete,
  onMore,
}) {
  return (
    <article className={`cm-post ${detail ? "is-detail" : ""}`}>
      <header className="cm-post-head">
        <Avatar
          src={post.author?.avatar}
          name={post.author?.username ?? "?"}
          size={40}
        />
        <b>@{post.author?.username ?? "-"}</b>
        <i className="cm-dot" aria-hidden="true">
          ·
        </i>
        <span className="cm-post-time">{timeAgo(post.createdAt)}</span>
        <ContentMenu
          canDelete={isAdmin}
          deleteLabel="Hapus Posting"
          label="Menu posting"
          onDelete={onDelete}
          onOther={onMore}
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
