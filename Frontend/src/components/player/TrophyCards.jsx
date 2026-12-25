import Icon from "../icon";
import "../../styles/player-profile.css";
import "../../styles/trophy-tournaments.css";

const ITEMS = [
  { key: "gold", label: "Juara 1" },
  { key: "silver", label: "Juara 2" },
  { key: "bronze", label: "Juara 3" },
];

const toneOf = (label) => {
  const n = String(label ?? "").match(/\d/)?.[0];
  return { 1: "gold", 2: "silver", 3: "bronze" }[n] ?? "silver";
};

function TrophyCards({ trophies }) {
  const won = trophies?.won ?? [];

  return (
    <>
      <div className="pp-trophies">
        {ITEMS.map(({ key, label }) => {
          const n = Number(trophies?.[key] ?? 0);
          return (
            <div key={key} className={`pp-trophy ${key} ${n > 0 ? "on" : ""}`}>
              <span className="pp-trophy-ic">
                <Icon name="trophy" size={18} />
              </span>
              <div>
                <b>{n}</b>
                <small>{label}</small>
              </div>
            </div>
          );
        })}
      </div>

      <div className="tw-box">
        <h4 className="tw-title">Riwayat juara</h4>
        {won.length === 0 ? (
          <p className="tw-empty">Belum ada turnamen yang dimenangkan</p>
        ) : (
          <ul className="tw-list">
            {won.map((t) => {
              const tone = toneOf(t.rankLabel);
              return (
                <li
                  key={`${t.id}-${t.rankLabel}`}
                  className={`tw-item ${tone}`}
                >
                  <span className="tw-ic">
                    <Icon name="trophy" size={18} />
                  </span>
                  <span className="tw-main">
                    <b title={t.name}>{t.name}</b>
                    <small>
                      <em>{t.rankLabel || "-"}</em>
                      {t.squad && (
                        <>
                          <i>·</i> Bersama <strong>{t.squad}</strong>
                        </>
                      )}
                    </small>
                  </span>
                  {t.game && <span className="tw-game">{t.game}</span>}
                </li>
              );
            })}
          </ul>
        )}
      </div>
    </>
  );
}

export default TrophyCards;
