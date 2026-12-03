import { useEffect, useRef, useState } from "react";
import { MoreVerticalIcon, TrashIcon } from "./PostIcons";

// Tombol ⋮ pada posting/komentar. Admin Komunitas: menu hapus.
// Bukan admin: onOther (laporan = PB-08).
function ContentMenu({
  canDelete,
  deleteLabel,
  label,
  size = 16,
  onDelete,
  onOther,
}) {
  const [open, setOpen] = useState(false);
  const ref = useRef(null);

  useEffect(() => {
    if (!open) return undefined;
    const off = (e) => !ref.current?.contains(e.target) && setOpen(false);
    document.addEventListener("mousedown", off);
    return () => document.removeEventListener("mousedown", off);
  }, [open]);

  return (
    <span className="cm-menu cm-content-menu" ref={ref}>
      <button
        type="button"
        className="cm-post-more"
        aria-label={label}
        aria-expanded={open}
        onClick={() => (canDelete ? setOpen((o) => !o) : onOther?.())}
      >
        <MoreVerticalIcon size={size} />
      </button>
      {open && (
        <div className="cm-menu-pop cm-content-pop" role="menu">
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
        </div>
      )}
    </span>
  );
}

export default ContentMenu;
