import { useState } from "react";
import { DELETE_REASONS } from "../../services/komunitasApi";
import { FlagIcon } from "./PostIcons";

const MAX_NOTE = 500;

// Dialog hapus posting/komentar (khusus Admin Komunitas). Alasan wajib dipilih;
// pilih "Lainnya" wajib mengisi keterangan.
function DeleteContentDialog({ kind, reportCount, busy, onConfirm, onClose }) {
  const [reason, setReason] = useState(DELETE_REASONS[0]);
  const [note, setNote] = useState("");
  const isPost = kind === "posting";
  const other = reason === "Lainnya";
  const canSend = !busy && (!other || note.trim() !== "");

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

        {other && (
          <>
            <span className="cm-del-label">Keterangan *</span>
            <textarea
              className="cm-report-note"
              value={note}
              maxLength={MAX_NOTE}
              placeholder="Jelaskan alasan penghapusan..."
              onChange={(e) => setNote(e.target.value)}
            />
            <small className="cm-report-count">
              {note.length}/{MAX_NOTE}
            </small>
          </>
        )}

        {reportCount > 0 && (
          <div className="cm-del-warn">
            <FlagIcon size={14} />
            <span>
              {isPost ? "Posting" : "Komentar"} ini memiliki {reportCount}{" "}
              laporan. Laporan akan otomatis diselesaikan dan pelapor menerima
              notifikasi.
            </span>
          </div>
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
            onClick={() => onConfirm(reason, other ? note.trim() : "")}
          >
            {busy ? "Menghapus..." : "Hapus"}
          </button>
        </div>
      </div>
    </div>
  );
}

export default DeleteContentDialog;
