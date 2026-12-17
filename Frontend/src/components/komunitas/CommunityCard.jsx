import Icon from "../icon";
import CommunityLogo from "./CommunityLogo";

const number = (n) => Number(n || 0).toLocaleString("id-ID");
const NEW_HOURS = 8;

// R12.12: "Baru" bila dipublikasikan dalam 8 jam terakhir (tanggal dari BE dalam WIB)
const isNew = (v) => {
  if (!v) return false;
  const t = new Date(`${String(v).replace(" ", "T")}+07:00`).getTime();
  return !Number.isNaN(t) && Date.now() - t < NEW_HOURS * 3600 * 1000;
};

// badge: "popular" | null. Badge "Baru" dihitung dari tanggal publikasi.
function CommunityCard({ community, badge, onOpen }) {
  const fresh = community.isNew || isNew(community.publishedAt);

  return (
    <article className="cm-card">
      <div className="cm-card-badge">
        {badge === "popular" && (
          <span className="cm-chip popular">
            <Icon name="zap" size={11} /> Populer
          </span>
        )}
        {fresh && (
          <span className="cm-chip new">
            <i /> Baru
          </span>
        )}
      </div>

      <div className="cm-card-head">
        <CommunityLogo community={community} size={48} />
        <h3>{community.name}</h3>
      </div>

      <p className="cm-card-desc">{community.purpose}</p>

      <div className="cm-card-foot">
        {/* R12.13: komunitas yang sudah diikuti Player */}
        {community.joined && (
          <span className="cm-joined-tag">
            <svg
              width="14"
              height="14"
              viewBox="0 0 24 24"
              fill="none"
              stroke="currentColor"
              strokeWidth="2"
              strokeLinecap="round"
              strokeLinejoin="round"
              aria-hidden="true"
            >
              <circle cx="12" cy="12" r="10" />
              <path d="m9 12 2 2 4-4" />
            </svg>
            Sudah bergabung
          </span>
        )}
        <span className="cm-members">
          <Icon name="user" size={14} /> {number(community.members)} anggota
        </span>
      </div>

      <button type="button" className="cm-btn wide" onClick={onOpen}>
        Lihat komunitas <Icon name="chevron-right" size={14} />
      </button>
    </article>
  );
}

export default CommunityCard;
