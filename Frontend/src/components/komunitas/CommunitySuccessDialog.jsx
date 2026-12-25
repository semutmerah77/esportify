import { useEffect } from "react";
import Icon from "../icon";

// Popup hasil aksi di tengah layar. tone: "success" | "error" | "info"
function CommunitySuccessDialog({ title, message, tone = "success", onClose }) {
  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && onClose();
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [onClose]);

  const icon = tone === "error" ? "alert" : tone === "info" ? "info" : "check";

  return (
    <div
      className="cm-ov"
      onMouseDown={(e) => e.target === e.currentTarget && onClose()}
    >
      <div
        className="cm-dialog cm-success"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cm-success-title"
      >
        <span className={`cm-success-ic ${tone}`}>
          <Icon name={icon} size={24} />
        </span>
        <h3 id="cm-success-title">{title}</h3>
        {message && <p>{message}</p>}
        <button type="button" className="cm-btn primary wide" onClick={onClose}>
          OK
        </button>
      </div>
    </div>
  );
}

export default CommunitySuccessDialog;
