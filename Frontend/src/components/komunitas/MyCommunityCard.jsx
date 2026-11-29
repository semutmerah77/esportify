import Icon from "../icon";
import CommunityLogo from "./CommunityLogo";

const number = (n) => Number(n || 0).toLocaleString("id-ID");

// "Postingan terbaru" belum ada datanya di API (fitur posting = PB-05),
// sementara tampil "Belum ada postingan" seperti keadaan kosong di desain.
function MyCommunityCard({ community, onOpen }) {
  const isAdmin = community.role === "Admin";

  return (
    <article className="cm-card mine">
      <div className="cm-card-head">
        <CommunityLogo community={community} size={48} />
        <h3>{community.name}</h3>
      </div>

      <div className="cm-latest">
        <small>POSTINGAN TERBARU</small>
        <p className="empty">Belum ada postingan</p>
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
