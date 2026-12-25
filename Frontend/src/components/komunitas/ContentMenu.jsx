import { useEffect, useRef, useState } from "react";
import { FlagIcon, MoreVerticalIcon, TrashIcon } from "./PostIcons";

// Tombol ⋮ pada posting/komentar.
// Admin Komunitas: menu hapus. Anggota: menu laporkan (hanya bila bisa_dilaporkan = true).
// Tidak ada aksi yang tersedia (konten milik sendiri / sudah dilaporkan): tombol tidak tampil.
function ContentMenu({
  canDelete,
  canReport,
  deleteLabel,
  reportLabel,
  label,
  size = 16,
  onDelete,
  onReport,
}) {
  const [open, setOpen] = useState(false);
  const ref = useRef(null);

  useEffect(() => {
    if (!open) return undefined;
    const off = (e) => !ref.current?.contains(e.target) && setOpen(false);
    document.addEventListener("mousedown", off);
    return () => document.removeEventListener("mousedown", off);
  }, [open]);

  if (!canDelete && !canReport) return null;

  return (
    <span className="cm-menu cm-content-menu" ref={ref}>
      <button
        type="button"
        className="cm-post-more"
        aria-label={label}
        aria-expanded={open}
        onClick={() => setOpen((o) => !o)}
      >
        <MoreVerticalIcon size={size} />
      </button>
      {open && (
        <div className="cm-menu-pop cm-content-pop" role="menu">
          {canDelete ? (
            <button
              type="button"
              role="menuitem"
              className="danger"
              onClick={() => {
                setOpen(false);
                onDelete?.();
              }}
            >
              <TrashIcon /> {deleteLabel}
            </button>
          ) : (
            <button
              type="button"
              role="menuitem"
              onClick={() => {
                setOpen(false);
                onReport?.();
              }}
            >
              <FlagIcon /> {reportLabel}
            </button>
          )}
        </div>
      )}
    </span>
  );
}

export default ContentMenu;
