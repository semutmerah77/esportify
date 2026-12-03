import Icon from "../icon";

// Konfirmasi tindakan Admin Komunitas atas laporan:
// type = "hapus" | "hapus-keluarkan" | "tolak".
// Kategori pelanggaran otomatis = kategori terbanyak dilaporkan (admin tidak memilih).
function ReportActionDialog({
  type,
  item,
  topCount,
  busy,
  onConfirm,
  onClose,
}) {
  const word = item.kind === "posting" ? "Posting" : "Komentar";
  const author = item.content?.author?.username;
  const close = (e) => e.target === e.currentTarget && !busy && onClose();

  const reject = type === "tolak";
  const both = type === "hapus-keluarkan";

  const title = reject
    ? "Tolak laporan ini?"
    : both
      ? "Hapus konten dan keluarkan penulis?"
      : "Hapus konten penulis?";

  const text = reject
    ? "Konten tetap ditampilkan dan laporan akan ditutup."
    : both
      ? `${word} akan dihapus dan ${author ? `@${author}` : "penulis"} dikeluarkan permanen dari komunitas. Pelapor akan menerima notifikasi.`
      : `${word} akan dihapus dan pelapor akan menerima notifikasi.`;

  const confirmLabel = reject
    ? "Tolak Laporan"
    : both
      ? "Hapus & Keluarkan"
      : "Hapus";

  return (
    <div className="cm-ov" onMouseDown={close}>
      <div className="cm-dialog cm-act" role="dialog" aria-modal="true">
        <h3>{title}</h3>
        <p>{text}</p>

        {!reject && (
          <div className="cm-act-box">
            <p>
              <Icon name="info" size={14} /> Alasan yang dikirim ke penulis:{" "}
              <i className="cm-act-chip">{item.topCategory}</i>
            </p>
            <small>
              Diambil dari kategori yang paling banyak dilaporkan
              {topCount > 0 ? ` (${topCount} dari ${item.count} pelapor)` : ""}.
            </small>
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
            className={`cm-btn ${reject ? "primary" : "cm-del-btn"}`}
            disabled={busy}
            onClick={onConfirm}
          >
            {busy ? "Memproses..." : confirmLabel}
          </button>
        </div>
      </div>
    </div>
  );
}

export default ReportActionDialog;
