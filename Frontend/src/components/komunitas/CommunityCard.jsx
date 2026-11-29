import Icon from "../icon";
import CommunityLogo from "./CommunityLogo";

const number = (n) => Number(n || 0).toLocaleString("id-ID");

// badge: "popular" | "new" | null
function CommunityCard({ community, badge, onOpen }) {
  return (
    <article className="cm-card">
      <div className="cm-card-badge">
        {badge === "popular" && (
          <span className="cm-chip popular">
            <Icon name="zap" size={11} /> Populer
          </span>
        )}
        {badge === "new" && (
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
