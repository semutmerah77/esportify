import { useState } from "react";
import CommunityLogo, {
  communityInitials,
  communityTone,
} from "./CommunityLogo";

const number = (n) => Number(n || 0).toLocaleString("id-ID");
const VISIBLE = 5;

// Maks 10 komunitas, tampil 5 dengan kartu aktif di tengah.
// Klik kartu samping = geser; klik kartu tengah = buka profil.
function PopularCarousel({ items, onOpen }) {
  const [active, setActive] = useState(Math.min(2, items.length - 1));
  const start = Math.max(0, Math.min(active - 2, items.length - VISIBLE));
  const shown = items.slice(start, start + VISIBLE);

  return (
    <div className="cm-pop">
      <div className="cm-pop-track">
        {shown.map((c, i) => {
          const index = start + i;
          const isActive = index === active;
          const tone = communityTone(c.id);
          return (
            <button
              key={c.id}
              type="button"
              className={`cm-pop-item ${isActive ? "active" : ""}`}
              onClick={() => (isActive ? onOpen(c) : setActive(index))}
              aria-label={`${c.name}, ${number(c.members)} anggota`}
            >
              <span
                className="cm-pop-bg"
                style={{ color: tone.fg }}
                aria-hidden="true"
              >
                {c.logo ? (
                  <CommunityLogo community={c} size={isActive ? 88 : 64} />
                ) : (
                  communityInitials(c.name)
                )}
              </span>
              <b>{c.name}</b>
              <small>{number(c.members)} anggota</small>
            </button>
          );
        })}
      </div>

      {items.length > 1 && (
        <div
          className="cm-pop-dots"
          role="tablist"
          aria-label="Komunitas populer"
        >
          {items.map((c, index) => (
            <button
              key={c.id}
              type="button"
              role="tab"
              aria-selected={index === active}
              aria-label={c.name}
              className={index === active ? "on" : ""}
              onClick={() => setActive(index)}
            />
          ))}
        </div>
      )}
    </div>
  );
}

export default PopularCarousel;
