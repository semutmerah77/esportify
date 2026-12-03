import { useEffect } from "react";
import { createPortal } from "react-dom";
import Icon from "../icon";
import TermsContent from "./TermsContent";
import "../../styles/terms.css";

// Popup Syarat dan Ketentuan di halaman daftar.
function TermsModal({ onClose }) {
  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && onClose();
    document.addEventListener("keydown", onKey);
    const prev = document.body.style.overflow;
    document.body.style.overflow = "hidden";
    return () => {
      document.removeEventListener("keydown", onKey);
      document.body.style.overflow = prev;
    };
  }, [onClose]);

  return createPortal(
    <div
      className="tc-ov"
      onMouseDown={(e) => e.target === e.currentTarget && onClose()}
    >
      <div
        className="tc-card"
        role="dialog"
        aria-modal="true"
        aria-labelledby="tc-title"
      >
        <header className="tc-head">
          <button
            type="button"
            className="tc-back"
            aria-label="Kembali"
            onClick={onClose}
          >
            <Icon name="arrow-left" size={18} />
          </button>
          <h2 id="tc-title">Syarat dan Ketentuan</h2>
        </header>
        <div className="tc-scroll">
          <TermsContent />
        </div>
      </div>
    </div>,
    document.body,
  );
}

export default TermsModal;
