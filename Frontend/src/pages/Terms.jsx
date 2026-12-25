import { useNavigate } from "react-router-dom";
import Icon from "../components/icon";
import TermsContent from "../components/auth/TermsContent";
import "../styles/terms.css";

// Halaman Syarat dan Ketentuan (tautan footer). Rute: /syarat-dan-ketentuan
function Terms() {
  const navigate = useNavigate();
  const back = () => (window.history.length > 1 ? navigate(-1) : navigate("/"));

  return (
    <main className="tc-page">
      <div className="tc-card static">
        <header className="tc-head">
          <button
            type="button"
            className="tc-back"
            aria-label="Kembali"
            onClick={back}
          >
            <Icon name="arrow-left" size={18} />
          </button>
          <h1>Syarat dan Ketentuan</h1>
        </header>
        <div className="tc-scroll">
          <TermsContent />
        </div>
      </div>
    </main>
  );
}

export default Terms;
