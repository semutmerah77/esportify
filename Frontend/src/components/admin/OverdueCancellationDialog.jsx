import CancellationIcon from "../kelola/CancellationIcon";
import { cancellationLimitText } from "../../utils/priority";
import "../../styles/match-report.css";
import "../../styles/tournament-cancellation.css";

function OverdueCancellationDialog({ items, onReview }) {
  return (
    <div className="rp-ov">
      <div
        className="rp-dialog cancel-overdue"
        role="alertdialog"
        aria-modal="true"
        aria-labelledby="cancel-overdue-title"
      >
        <span className="cancel-overdue-ic">
          <CancellationIcon name="clock" size={28} />
        </span>
        <p className="cancel-overdue-tag">TINDAKAN DIPERLUKAN</p>
        <h2 id="cancel-overdue-title">
          {items.length} Pengajuan Pembatalan Perlu Segera Diverifikasi
        </h2>
        <p className="cancel-overdue-text">
          Ada pengajuan pembatalan yang belum diverifikasi lebih dari{" "}
          {cancellationLimitText()}. Tinjau pengajuan pembatalan terlebih dahulu
          sebelum melanjutkan aktivitas di Admin Panel.
        </p>
        <ul className="cancel-overdue-list">
          {items.map((item) => (
            <li key={item.id}>
              <span>
                <i /> {item.name} · {item.organizer}
              </span>
              <b>{item.waitingLabel}</b>
            </li>
          ))}
        </ul>
        <button
          type="button"
          className="cancel-btn primary wide"
          onClick={onReview}
        >
          Tinjau Pengajuan Pembatalan Sekarang{" "}
          <CancellationIcon name="arrow-right" size={16} />
        </button>
      </div>
    </div>
  );
}

export default OverdueCancellationDialog;
