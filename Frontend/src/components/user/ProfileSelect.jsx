import { useEffect, useRef, useState } from "react";

// Dropdown custom untuk form profil (pengganti <select> bawaan browser).
// options: [{ value, label }]. Bisa dipakai dengan mouse & keyboard.
function ProfileSelect({
  id,
  label,
  value,
  options,
  onChange,
  disabled,
  error,
}) {
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(0);
  const ref = useRef(null);
  const current = options.find((o) => o.value === value);

  // Tertutup otomatis saat form dikunci (mode lihat / menyimpan)
  useEffect(() => {
    if (disabled) setOpen(false);
  }, [disabled]);

  // Klik di luar -> tutup
  useEffect(() => {
    if (!open) return undefined;
    const off = (e) => {
      if (!ref.current?.contains(e.target)) setOpen(false);
    };
    document.addEventListener("mousedown", off);
    return () => document.removeEventListener("mousedown", off);
  }, [open]);

  const openMenu = () => {
    setActive(
      Math.max(
        0,
        options.findIndex((o) => o.value === value),
      ),
    );
    setOpen(true);
  };

  const pick = (o) => {
    onChange(o.value);
    setOpen(false);
  };

  const onKey = (e) => {
    if (disabled) return;
    if (!open) {
      if (["ArrowDown", "ArrowUp", "Enter", " "].includes(e.key)) {
        e.preventDefault();
        openMenu();
      }
      return;
    }
    if (e.key === "Escape") {
      e.preventDefault();
      setOpen(false);
    } else if (e.key === "ArrowDown") {
      e.preventDefault();
      setActive((i) => (i + 1) % options.length);
    } else if (e.key === "ArrowUp") {
      e.preventDefault();
      setActive((i) => (i - 1 + options.length) % options.length);
    } else if (e.key === "Enter" || e.key === " ") {
      e.preventDefault();
      pick(options[active]);
    } else if (e.key === "Tab") {
      setOpen(false);
    }
  };

  return (
    <div
      ref={ref}
      className={`pm-field pm-dd ${error ? "err" : ""} ${open ? "open" : ""} ${
        disabled ? "" : "on"
      }`}
      onClick={() => {
        if (disabled) return;
        if (open) setOpen(false);
        else openMenu();
      }}
    >
      <span className="pm-flabel" id={`${id}-label`}>
        {label}
      </span>
      <button
        id={id}
        type="button"
        className="pm-input pm-dd-btn"
        disabled={disabled}
        aria-haspopup="listbox"
        aria-expanded={open}
        aria-labelledby={`${id}-label ${id}`}
        onKeyDown={onKey}
      >
        {current?.label ?? "-"}
      </button>

      {!disabled && (
        <svg
          className="pm-chev"
          width="16"
          height="16"
          viewBox="0 0 24 24"
          fill="none"
          stroke="currentColor"
          strokeWidth="2"
          strokeLinecap="round"
          strokeLinejoin="round"
          aria-hidden="true"
        >
          <path d="m6 9 6 6 6-6" />
        </svg>
      )}

      {open && (
        <ul
          className="pm-dd-menu"
          role="listbox"
          aria-labelledby={`${id}-label`}
          onClick={(e) => e.stopPropagation()}
        >
          {options.map((o, i) => {
            const selected = o.value === value;
            return (
              <li
                key={o.value}
                role="option"
                aria-selected={selected}
                className={`${selected ? "sel" : ""} ${i === active ? "hover" : ""}`}
                onMouseEnter={() => setActive(i)}
                onMouseDown={(e) => e.preventDefault()}
                onClick={() => pick(o)}
              >
                <span>{o.label}</span>
                {selected && (
                  <svg
                    width="16"
                    height="16"
                    viewBox="0 0 24 24"
                    fill="none"
                    stroke="currentColor"
                    strokeWidth="2.4"
                    strokeLinecap="round"
                    strokeLinejoin="round"
                    aria-hidden="true"
                  >
                    <path d="M20 6 9 17l-5-5" />
                  </svg>
                )}
              </li>
            );
          })}
        </ul>
      )}
    </div>
  );
}

export default ProfileSelect;
