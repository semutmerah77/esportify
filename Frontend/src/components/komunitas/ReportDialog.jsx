import { useState } from "react";
import { REPORT_REASONS } from "../../services/komunitasApi";

const MAX_NOTE = 500;

// Dialog lapor posting/komentar (anggota komunitas). Kategori wajib; keterangan
// hanya muncul dan wajib diisi bila memilih "Lainnya" (R15.04).
function ReportDialog({ kind, busy, onConfirm, onClose }) {
  const [reason, setReason] = useState(REPORT_REASONS[0]);
  const [note, setNote] = useState("");
  const isPost = kind === "posting";
  const other = reason === "Lainnya";
  const canSend = !busy && (!other || note.trim() !== "");

  return (
    <div
      className="cm-ov"
      onMouseDown={(e) => e.target === e.currentTarget && !busy && onClose()}
    >
      <div
        className="cm-dialog cm-del cm-report"
        role="dialog"
        aria-modal="true"
      >
        <h3>{isPost ? "Laporkan Posting" : "Laporkan komentar"}</h3>
        <p>
          Pilih alasan kamu melaporkan {isPost ? "postingan" : "komentar"} ini.
        </p>
        <span className="cm-del-label">Alasan pelaporan *</span>
        <div className="cm-del-list" role="radiogroup">
          {REPORT_REASONS.map((r) => (
            <label key={r} className={`cm-del-opt ${reason === r ? "on" : ""}`}>
              <input
                type="radio"
                name="alasan-lapor"
                checked={reason === r}
                onChange={() => setReason(r)}
              />
              <span>{r}</span>
              <i aria-hidden="true" />
            </label>
          ))}
        </div>

        {other && (
          <>
            <span className="cm-del-label">Keterangan *</span>
            <textarea
              className="cm-report-note"
              value={note}
              maxLength={MAX_NOTE}
              placeholder="Jelaskan pelanggaran yang kamu temukan..."
              onChange={(e) => setNote(e.target.value)}
            />
            <small className="cm-report-count">
              {note.length}/{MAX_NOTE}
            </small>
          </>
        )}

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
            disabled={!canSend}
            onClick={() => onConfirm({ category: reason, note })}
          >
            {busy ? "Mengirim..." : "Laporkan"}
          </button>
        </div>
      </div>
    </div>
  );
}

export default ReportDialog;
