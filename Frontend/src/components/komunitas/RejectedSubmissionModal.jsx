import { useEffect } from "react";
import Icon from "../icon";
import { shortDate } from "../../utils/shortDate";

// PB-17: detail pengajuan Ditolak (hanya lihat). Ditolak otomatis menampilkan "Revisi diminta".
// "Buat pengajuan baru" membuka form pengajuan KOSONG (R11.06, ikut batas R11.08).
function RejectedSubmissionModal({
  submission,
  busy = false,
  onClose,
  onCreateNew,
}) {
  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && onClose();
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [onClose]);

  const s = submission;
  const rows = [
    ["Nama komunitas", s.name],
    ["Tujuan komunitas", s.purpose],
    ...(s.revisionRequestedAt
      ? [["Revisi diminta", shortDate(s.revisionRequestedAt)]]
      : []),
    ["Tanggal diajukan", shortDate(s.submittedAt)],
    ["Tanggal ditolak", s.decidedAt ? shortDate(s.decidedAt) : "-"],
  ];

  return (
    <div
      className="cm-ov"
      onMouseDown={(e) => e.target === e.currentTarget && onClose()}
    >
      <div
        className="cm-dialog cm-form cm-rj"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cm-rj-title"
      >
        <h3 id="cm-rj-title">Detail pengajuan komunitas</h3>
        <p className="cm-form-sub">
          Pengajuan ini telah ditolak dan bersifat final.
        </p>
        <span className="cm-status no">
          <i /> Ditolak
        </span>

        <div className="cm-rj-box">
          <b>
            <Icon name="info" size={15} /> Alasan penolakan
          </b>
          <p>{s.reason || "-"}</p>
        </div>

        <dl className="cm-rj-rows">
          {rows.map(([k, v]) => (
            <div key={k}>
              <dt>{k}</dt>
              <dd>{v || "-"}</dd>
            </div>
          ))}
        </dl>

        <p className="cm-rj-note">
          Kamu tetap dapat membuat pengajuan komunitas baru dari menu Komunitas
          Saya.
        </p>

        <div className="cm-form-actions">
          <button type="button" className="cm-btn" onClick={onClose}>
            Tutup
          </button>
          <button
            type="button"
            className="cm-btn primary"
            disabled={busy}
            onClick={onCreateNew}
          >
            Buat pengajuan baru
          </button>
        </div>
      </div>
    </div>
  );
}

export default RejectedSubmissionModal;
