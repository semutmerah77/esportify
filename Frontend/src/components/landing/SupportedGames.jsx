import { useEffect, useRef, useState } from "react";
import Poster from "./Poster";

const FLOAT_MAX = 6; // 6 game atau kurang: ikon mengambang. Lebih: marquee.
const MARQUEE_MIN_ITEMS = 16; // jumlah ikon per set marquee, supaya layar lebar tetap penuh
const SECONDS_PER_ITEM = 3;
const SKELETON_COUNT = 5;

// Ulangi daftar sampai minimal `min` item
const repeatTo = (list, min) => {
  const out = [];
  if (list.length === 0) return out;
  while (out.length < min) out.push(...list);
  return out;
};

function GameFace({ game }) {
  return (
    <>
      <div className="ld-game-ic">
        <Poster
          src={game.icon}
          alt={game.name}
          fallbackText={game.name.charAt(0).toUpperCase()}
        />
      </div>
      <span>{game.name}</span>
    </>
  );
}

/* ---------- Mode 1: muncul bergantian saat discroll, lalu mengambang ---------- */

function FloatingGames({ games }) {
  const rowRef = useRef(null);
  const [visible, setVisible] = useState(false);

  useEffect(() => {
    const el = rowRef.current;
    if (!el) return undefined;
    if (typeof IntersectionObserver === "undefined") {
      setVisible(true);
      return undefined;
    }
    const observer = new IntersectionObserver(
      ([entry]) => {
        if (entry.isIntersecting) {
          setVisible(true);
          observer.disconnect();
        }
      },
      { threshold: 0.3 },
    );
    observer.observe(el);
    return () => observer.disconnect();
  }, []);

  return (
    <div className="ld-game-row" ref={rowRef}>
      {games.map((game, i) => (
        <div
          key={game.id}
          className={`ld-game ld-game-reveal ${visible ? "is-visible" : ""}`}
          style={{
            "--reveal-delay": `${i * 120}ms`,
            // Durasi dan jeda mengambang dibuat beda tiap ikon
            "--bob-dur": `${3 + (i % 4) * 0.5}s`,
            "--bob-delay": `${0.9 + i * 0.12 + (i % 3) * 0.35}s`,
          }}
        >
          <div className="ld-game-bob">
            <GameFace game={game} />
          </div>
        </div>
      ))}
    </div>
  );
}

/* ---------- Mode 2: marquee tanpa putus ---------- */

function MarqueeGames({ games }) {
  const items = repeatTo(games, MARQUEE_MIN_ITEMS);
  const duration = Math.max(24, items.length * SECONDS_PER_ITEM);

  return (
    <div className="ld-marquee" style={{ "--marquee-dur": `${duration}s` }}>
      <div className="ld-marquee-track">
        {/* Dua set identik: animasi bergeser tepat satu set, jadi sambungannya mulus */}
        {[0, 1].map((copy) => (
          <ul
            key={copy}
            className="ld-marquee-set"
            aria-hidden={copy === 1 ? "true" : undefined}
          >
            {items.map((game, i) => (
              <li
                key={`${game.id}-${i}`}
                className="ld-game"
                aria-hidden={i >= games.length ? "true" : undefined}
              >
                <div className="ld-game-bob">
                  <GameFace game={game} />
                </div>
              </li>
            ))}
          </ul>
        ))}
      </div>
    </div>
  );
}

/* ---------- Section ---------- */

// status: "loading" | "ok" | "error". games: [{ id, name, icon }].
function SupportedGames({ status, games }) {
  const loading = status === "loading";
  if (!loading && games.length === 0) return null;

  return (
    <section className="ld-games">
      <div className="ld-wrap">
        <div className="ld-head-c">
          <h2>Game yang Didukung</h2>
          <p>Temukan turnamen dan komunitas berdasarkan game favoritmu.</p>
        </div>

        {loading ? (
          <div className="ld-game-row" aria-busy="true">
            {Array.from({ length: SKELETON_COUNT }, (_, i) => (
              <div key={i} className="ld-game">
                <div className="ld-game-ic ld-skel" />
              </div>
            ))}
          </div>
        ) : games.length > FLOAT_MAX ? (
          <MarqueeGames games={games} />
        ) : (
          <FloatingGames games={games} />
        )}
      </div>
    </section>
  );
}

export default SupportedGames;
