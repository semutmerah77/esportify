import { useEffect, useState } from "react";
import { communityInitials, communityTone } from "./CommunityLogo";

const number = (n) => Number(n || 0).toLocaleString("id-ID");
const VISIBLE = 5;
const AUTO_MS = 4000; // geser otomatis tiap 4 detik

// Maks 10 komunitas, tampil 5 dengan kartu aktif di tengah.
// Klik kartu samping = geser; klik kartu tengah = buka profil.
// Logo memenuhi kartu (cover) dan latar carousel memakai blur dari logo kartu aktif.
function PopularCarousel({ items, onOpen }) {
  const [active, setActive] = useState(Math.min(2, items.length - 1));
  const [broken, setBroken] = useState({}); // id -> true bila logo gagal dimuat
  const [paused, setPaused] = useState(false);

  // Geser otomatis; berhenti saat kursor di atas carousel.
  // active ikut di dependensi agar timer diulang setelah klik manual.
  useEffect(() => {
    if (paused || items.length < 2) return undefined;
    const t = setTimeout(
      () => setActive((a) => (a + 1) % items.length),
      AUTO_MS,
    );
    return () => clearTimeout(t);
  }, [active, paused, items.length]);
  const start = Math.max(0, Math.min(active - 2, items.length - VISIBLE));
  const shown = items.slice(start, start + VISIBLE);

  const hasLogo = (c) => Boolean(c?.logo) && !broken[c.id];
  const current = items[active];

  return (
    <div
      className="cm-pop"
      onMouseEnter={() => setPaused(true)}
      onMouseLeave={() => setPaused(false)}
    >
      {hasLogo(current) && (
        <span
          key={current.id}
          className="cm-pop-backdrop"
          style={{ backgroundImage: `url("${current.logo}")` }}
          aria-hidden="true"
        />
      )}

      <div className="cm-pop-track">
        {shown.map((c, i) => {
          const index = start + i;
          const isActive = index === active;
          const img = hasLogo(c);
          const tone = communityTone(c.id);
          return (
            <button
              key={c.id}
              type="button"
              className={`cm-pop-item ${isActive ? "active" : ""} ${img ? "has-img" : ""}`}
              onClick={() => (isActive ? onOpen(c) : setActive(index))}
              aria-label={`${c.name}, ${number(c.members)} anggota`}
            >
              {img ? (
                <>
                  <img
                    className="cm-pop-cover"
                    src={c.logo}
                    alt=""
                    loading="lazy"
                    onError={() => setBroken((b) => ({ ...b, [c.id]: true }))}
                  />
                  <span className="cm-pop-shade" aria-hidden="true" />
                </>
              ) : (
                <span
                  className="cm-pop-bg"
                  style={{ color: tone.fg }}
                  aria-hidden="true"
                >
                  {communityInitials(c.name)}
                </span>
              )}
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
