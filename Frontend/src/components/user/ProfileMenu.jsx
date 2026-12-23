import { Link } from "react-router-dom";
import Avatar from "./Avatar";

function ProfileMenu({ username, avatar, canOpen = true }) {
  if (!canOpen) {
    return (
      <span className="profile-menu-trigger" title={username}>
        <Avatar src={avatar} name={username} size={36} />
      </span>
    );
  }

  return (
    <Link
      to="/profile"
      className="profile-menu-trigger"
      aria-label="Profil"
      title="Profil"
    >
      <Avatar src={avatar} name={username} size={36} />
    </Link>
  );
}

export default ProfileMenu;
