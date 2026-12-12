import { Link } from "react-router-dom";
import { useAuth } from "../../context/AuthContext";
import Avatar from "./Avatar";

// Avatar yang bisa diklik menuju profil player (/player/{id}).
// Avatar milik sendiri atau tanpa id tampil sebagai avatar biasa (tidak bisa diklik);
// profil sendiri dibuka dari avatar di navbar.
function PlayerAvatarLink({ id, area, src, name = "", size = 36 }) {
  const { user } = useAuth();
  const isMe =
    !!user?.username &&
    String(name).toLowerCase() === String(user.username).toLowerCase();

  if (!id || isMe) return <Avatar src={src} name={name} size={size} />;
  return (
    <Link
      to={`/player/${id}`}
      state={area ? { area } : undefined}
      className="avatar-link"
      aria-label={`Lihat profil @${name}`}
      title={`Lihat profil @${name}`}
      onClick={(e) => e.stopPropagation()}
    >
      <Avatar src={src} name={name} size={size} />
    </Link>
  );
}

export default PlayerAvatarLink;
