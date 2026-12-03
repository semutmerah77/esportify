import { useState } from "react";
import { DELETE_REASONS } from "../../services/komunitasApi";

// Dialog hapus posting/komentar (khusus Admin Komunitas). Alasan wajib dipilih.
function DeleteContentDialog({ kind, busy, onConfirm, onClose }) {
  const [reason, setReason] = useState(DELETE_REASONS[0]);
  const isPost = kind === "posting";

  return (
    <div
      className="cm-ov"
      onMouseDown={(e) => e.target === e.currentTarget && !busy && onClose()}
    >
      <div className="cm-dialog cm-del" role="dialog" aria-modal="true">
        <h3>{isPost ? "Hapus posting ini?" : "Hapus komentar ini?"}</h3>
        <p>
          {isPost
            ? "Posting dan seluruh komentarnya akan disembunyikan dari anggota. Penulis akan menerima notifikasi beserta alasan penghapusan."
            : "Komentar akan disembunyikan dari anggota. Penulis akan menerima notifikasi beserta alasan penghapusan."}
        </p>
        <span className="cm-del-label">Alasan penghapusan *</span>
        <div className="cm-del-list" role="radiogroup">
          {DELETE_REASONS.map((r) => (
            <label key={r} className={`cm-del-opt ${reason === r ? "on" : ""}`}>
              <input
                type="radio"
                name="alasan"
                checked={reason === r}
                onChange={() => setReason(r)}
              />
              <span>{r}</span>
              <i aria-hidden="true" />
            </label>
          ))}
        </div>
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
            className="cm-btn cm-del-btn"
            disabled={busy}
            onClick={() => onConfirm(reason)}
          >
            {busy ? "Menghapus..." : "Hapus"}
          </button>
        </div>
      </div>
    </div>
  );
}

export default DeleteContentDialog;
