import { useNavigate } from "react-router-dom";
import Icon from "../icon";
import "../../styles/access-denied.css";

function AccessDenied({ message }) {
  const navigate = useNavigate();

  return (
    <section className="ad-box" role="alert">
      <span className="ad-ic">
        <Icon name="lock" size={22} />
      </span>
      <h2>Akses ditolak</h2>
      <p>
        {message ||
          "Kamu tidak memiliki izin (permission) untuk mengakses fitur ini."}
      </p>
      <button
        type="button"
        className="ad-btn"
        onClick={() => navigate("/home")}
      >
        Kembali ke Home
      </button>
    </section>
  );
}

export default AccessDenied;
