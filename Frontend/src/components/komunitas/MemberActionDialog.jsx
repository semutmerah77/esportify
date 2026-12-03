import { ShieldIcon, UserMinusIcon } from "./PostIcons";

// Konfirmasi Jadikan Admin / Keluarkan (khusus Admin Komunitas).
function MemberActionDialog({
  type,
  person,
  adminCount,
  adminMax,
  busy,
  onConfirm,
  onClose,
}) {
  const close = (e) => e.target === e.currentTarget && !busy && onClose();

  if (type === "promote") {
    return (
      <div className="cm-ov" onMouseDown={close}>
        <div className="cm-dialog cm-promote" role="dialog" aria-modal="true">
          <span className="cm-promote-ic">
            <ShieldIcon size={22} />
          </span>
          <h3>Jadikan @{person.username} admin?</h3>
          <p>
            Admin dapat mengatur komunitas, menghapus konten, mengeluarkan
            anggota, dan meninjau laporan. Admin saat ini: {adminCount} dari
            maksimal {adminMax}.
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
              className="cm-btn primary"
              disabled={busy}
              onClick={onConfirm}
            >
              {busy ? "Memproses..." : "Jadikan Admin"}
            </button>
          </div>
        </div>
      </div>
    );
  }

  const isAdmin = person.role === "Admin";
  return (
    <div className="cm-ov" onMouseDown={close}>
      <div className="cm-dialog cm-leave" role="dialog" aria-modal="true">
        <span className="cm-leave-ic">
          <UserMinusIcon size={22} />
        </span>
        <h3>Keluarkan @{person.username}?</h3>
        {isAdmin ? (
          <p>
            <b className="cm-strong">@{person.username}</b> adalah Admin
            Komunitas. Jika dikeluarkan, jabatan adminnya akan hilang dan ia
            tidak dapat bergabung kembali ke komunitas ini.
          </p>
        ) : (
          <p>
            Anggota yang dikeluarkan tidak dapat bergabung kembali ke komunitas
            ini dan akan menerima notifikasi.
          </p>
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
            className="cm-btn danger"
            disabled={busy}
            onClick={onConfirm}
          >
            {busy ? "Memproses..." : "Keluarkan"}
          </button>
        </div>
      </div>
    </div>
  );
}

export default MemberActionDialog;
