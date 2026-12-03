import Avatar from "../user/Avatar";

// Saran anggota di bawah kolom tulis. Klik anggota untuk melengkapi tag.
function TagHint({ hint, onPick }) {
  if (!hint || hint.status === "loading") return null;
  if (hint.status === "none") {
    return (
      <div className="cm-taghint muted" role="status">
        Username bukan anggota komunitas.
      </div>
    );
  }
  return (
    <div className="cm-taghint list" role="listbox">
      {hint.items.map((p) => (
        <button
          key={p.id}
          type="button"
          role="option"
          onMouseDown={(e) => e.preventDefault()}
          onClick={() => onPick(p.username)}
        >
          <Avatar src={p.avatar} name={p.username} size={22} />
          <b>@{p.username}</b>
          <small>Anggota komunitas</small>
        </button>
      ))}
    </div>
  );
}

export default TagHint;
