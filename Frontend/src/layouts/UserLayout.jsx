import { useEffect, useRef, useState } from "react";
import { Link, Outlet, useLocation, useNavigate } from "react-router-dom";
import Icon from "../components/icon";
import UserSidebar from "../components/user/UserSidebar";
import ProfileMenu from "../components/user/ProfileMenu";
import { useAuth } from "../context/AuthContext";
import logo from "../assets/ESPORTIFY-Logo.png";
import "../styles/admin.css";
import "../styles/user.css";
import { getProfile } from "../services/profileApi";
import useChatList from "../hooks/useChatList";
import useNotifMarker from "../hooks/useNotifMarker";
import "../styles/chat.css";
import { can } from "../utils/permission";

function UserLayout() {
  const { user, loading, signOut, syncUser } = useAuth();
  const navigate = useNavigate();
  const { pathname } = useLocation();
  const guest = !user;
  const firstPath = useRef(true);

  const [sidebarOpen, setSidebarOpen] = useState(false);
  const [profile, setProfile] = useState(null);
  const [error, setError] = useState("");
  const [profileDenied, setProfileDenied] = useState("");

  const closeSidebar = () => setSidebarOpen(false);

  const chat = useChatList(!guest && !loading && can(user, "chat_player"));

  const notif = useNotifMarker(!guest && !loading);

  useEffect(() => {
    if (loading || !user) {
      setProfile(null);
      setError("");
      setProfileDenied("");
      return;
    }

    let cancelled = false;

    getProfile()
      .then((data) => {
        if (cancelled) return;
        setProfile(data);
        setProfileDenied("");
        setError("");
      })
      .catch((err) => {
        if (cancelled) return;
        if (err.status === 403) {
          setProfile(null);
          setProfileDenied(
            err.message ||
              "Kamu tidak memiliki izin (permission) untuk mengakses fitur ini.",
          );
          return;
        }
        setError(err.message || "Gagal memuat profil.");
      });

    return () => {
      cancelled = true;
    };
  }, [user, loading]);

  const authNow = useRef({ user, loading });
  authNow.current = { user, loading };

  useEffect(() => {
    if (firstPath.current) {
      firstPath.current = false;
      return;
    }
    if (authNow.current.user && !authNow.current.loading) syncUser();
  }, [pathname, syncUser]);

  const handleLogout = async () => {
    navigate("/", { replace: true });

    try {
      await signOut();
    } catch (err) {
      console.error("Logout backend gagal:", err);
    }
  };

  if (loading) {
    return (
      <div className="admin">
        <header className="admin-topbar">
          <div className="admin-topbar-left">
            <span className="logo">
              <img src={logo} alt="ESPORTIFY" className="logo-img" />
              ESPORTIFY
            </span>
          </div>
        </header>
        <div className="admin-body">
          <main className="admin-main" />
        </div>
      </div>
    );
  }

  return (
    <div className="admin">
      <header className="admin-topbar">
        <div className="admin-topbar-left">
          <button
            type="button"
            className="admin-menu-btn"
            onClick={() => setSidebarOpen(!sidebarOpen)}
            aria-label="Buka menu"
          >
            <Icon name="menu" size={22} />
          </button>

          <Link to={guest ? "/" : "/home"} className="logo">
            <img src={logo} alt="ESPORTIFY" className="logo-img" />
            ESPORTIFY
          </Link>
        </div>

        <div className="admin-topbar-right">
          {guest ? (
            <>
              <Link
                to="/login"
                state={{ from: "/turnamen/cari" }}
                className="guest-topbar-login"
              >
                Masuk
              </Link>

              <Link
                to="/register"
                state={{ from: "/turnamen/cari" }}
                className="guest-topbar-register"
              >
                Daftar
              </Link>
            </>
          ) : (
            <>
              {!notif.denied && (
                <button
                  type="button"
                  className="admin-circle-btn"
                  aria-label={
                    notif.unread
                      ? "Notifikasi, ada yang belum dibaca"
                      : "Notifikasi"
                  }
                  onClick={() => navigate("/notifikasi")}
                >
                  <Icon name="bell" size={18} />
                  {notif.unread && <span className="admin-dot"></span>}
                </button>
              )}

              <ProfileMenu
                username={profile?.username ?? user?.username ?? ""}
                avatar={profile?.avatar}
                canOpen={can(user, "lihat_profil")}
              />
            </>
          )}
        </div>
      </header>

      <div className="admin-body">
        <UserSidebar
          open={sidebarOpen}
          onNavigate={closeSidebar}
          onLogout={handleLogout}
          guest={guest}
          chatEnabled={!chat.denied && can(user, "chat_player")}
          chatUnread={chat.unread}
        />

        {sidebarOpen && (
          <div className="admin-overlay" onClick={closeSidebar} />
        )}

        <main className="admin-main">
          {error && <p className="admin-message error">{error}</p>}

          <Outlet
            context={{ profile, setProfile, profileDenied, chat, notif }}
          />
        </main>
      </div>
    </div>
  );
}

export default UserLayout;
