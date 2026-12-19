import { useEffect, useState } from "react";
import LdIcon from "./LandingIcons";
import Poster from "./Poster";
import { formatRupiah } from "../../services/landingApi";

const ROTATE_MS = 4000;

// Kartu kanan pindah ke tengah, tengah ke kiri, kiri ke kanan.
// Dengan 2 kartu hanya ada slot center dan right.
const slotOf = (index, active, total) => {
  const diff = (index - active + total) % total;
  if (diff === 0) return "center";
  return diff === 1 ? "right" : "left";
};

function TournamentSample({ item }) {
  const type = String(item.type ?? "").toLowerCase();

  return (
    <div className="ld-hc-poster">
      <Poster src={item.poster} alt="" fallbackText={item.name} />
      {item.game && (
        <span className="ld-hc-tag ld-hc-tag-game">{item.game}</span>
      )}
      {item.type && (
        <span className={`ld-hc-tag ld-hc-tag-type ${type}`}>{item.type}</span>
      )}
    </div>
  );
}

function HeroCardCarousel({ status, tournaments = [] }) {
  const [active, setActive] = useState(0);
  const [hover, setHover] = useState(false);
  const [kbFocus, setKbFocus] = useState(false);

  const count = tournaments.length;
  const current = count ? active % count : 0; // jaga-jaga kalau jumlah data berubah

  // Berganti tiap 4 detik. Berhenti saat hover atau fokus keyboard, tidak jalan
  // kalau cuma 1 kartu, dan tidak jalan sendiri kalau pengguna memilih mengurangi gerakan.
  const paused = hover || kbFocus;
  useEffect(() => {
    if (paused || count < 2) return undefined;
    if (window.matchMedia("(prefers-reduced-motion: reduce)").matches) {
      return undefined;
    }
    const timer = setTimeout(
      () => setActive((i) => (i + 1) % count),
      ROTATE_MS,
    );
    return () => clearTimeout(timer);
  }, [active, paused, count]);

  // Loading: satu kartu kerangka supaya hero tidak melompat
  if (status === "loading" && !count) {
    return (
      <div className="ld-hc" aria-hidden="true">
        <div className="ld-hc-stage">
          <article className="ld-hc-card ld-skel" data-slot="center" />
        </div>
      </div>
    );
  }

  // Error atau kosong: tidak menampilkan apa-apa
  if (!count) return null;

  return (
    <div
      className="ld-hc"
      role="region"
      aria-roledescription="carousel"
      aria-label="Turnamen pilihan"
      onMouseEnter={() => setHover(true)}
      onMouseLeave={() => setHover(false)}
      onFocus={(e) => e.target.matches(":focus-visible") && setKbFocus(true)}
      onBlur={() => setKbFocus(false)}
    >
      {/* Kartu hanya hiasan, daftar lengkapnya ada di section Turnamen Pilihan */}
      <div
        className="ld-hc-stage"
        aria-hidden="true"
        data-single={count === 1 ? "true" : undefined}
      >
        {tournaments.map((item, i) => (
          <article
            key={item.id}
            className="ld-hc-card"
            data-slot={slotOf(i, current, count)}
          >
            <TournamentSample item={item} />
          </article>
        ))}
      </div>
    </div>
  );
}

export default HeroCardCarousel;
