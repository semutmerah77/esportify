import { useEffect } from "react";
import Icon from "../icon";

// Dialog konfirmasi keluar. warning = teks khusus (Admin terakhir / satu-satunya anggota).
function LeaveCommunityDialog({
  name,
  warning = null,
  busy,
  onConfirm,
  onClose,
}) {
  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && !busy && onClose();
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [busy, onClose]);

  return (
    <div
      className="cm-ov"
      onMouseDown={(e) => e.target === e.currentTarget && !busy && onClose()}
    >
      <div
        className="cm-dialog cm-leave"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="cm-leave-title"
      >
        <span className="cm-leave-ic">
          <Icon name="logout" size={22} />
        </span>
        <h3 id="cm-leave-title">Keluar dari {name}?</h3>
        <p>
          {warning ||
            "Kamu tidak akan bisa melihat dan membuat posting di komunitas ini. Kamu bisa bergabung kembali kapan saja."}
        </p>
        <div className="cm-form-actions">
          <button
            type="button"
            className="cm-btn"
            disabled={busy}
            onClick={onClose}
          >
            Batal
          </button>
          <button
            type="button"
            className="cm-btn danger solid"
            disabled={busy}
            onClick={onConfirm}
          >
            {busy ? "Memproses..." : "Keluar"}
          </button>
        </div>
      </div>
    </div>
  );
}

export default LeaveCommunityDialog;
