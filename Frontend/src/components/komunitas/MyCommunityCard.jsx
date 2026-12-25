import Icon from "../icon";
import CommunityLogo from "./CommunityLogo";

const number = (n) => Number(n || 0).toLocaleString("id-ID");

// Kartu di tab "Komunitas diikuti". Badge "N baru" muncul bila ada posting baru (maks 99+).
function MyCommunityCard({ community, onOpen }) {
  const isAdmin = community.role === "Admin";
  const fresh = community.newPosts;
  const stopped = community.status === "Dihentikan";

  return (
    <article className={`cm-card mine ${stopped ? "stopped" : ""}`}>
      <div className="cm-card-head">
        <CommunityLogo community={community} size={48} />
        <h3>{community.name}</h3>
        {stopped && <span className="cm-stop-chip">Dihentikan</span>}
        {!stopped && fresh > 0 && (
          <span className="cm-new">{fresh > 99 ? "99+" : fresh} baru</span>
        )}
      </div>

      <div className="cm-card-foot divided">
        <span className={`cm-role ${isAdmin ? "is-admin" : ""}`}>
          {isAdmin ? "Admin" : "Anggota"}
        </span>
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

export default MyCommunityCard;
