import { useEffect, useState } from "react";
import { useNavigate } from "react-router-dom";
import Icon from "../icon";
import {
  formatPercent,
  getSquadBadge,
} from "../../services/squadPerformanceApi";
import "../../styles/squad-performance.css";

const BADGES = [
  { type: "gold", key: "first", title: "Gold Trophy", label: "Juara 1" },
  { type: "silver", key: "second", title: "Silver Trophy", label: "Runner Up" },
  {
    type: "bronze",
    key: "third",
    title: "Bronze Trophy",
    label: "Peringkat 3",
  },
];

const rateTone = (pct) => (pct >= 100 ? "c2" : pct >= 80 ? "c0" : "c1");

function SquadPerformance({ squadId, winRates }) {
  const navigate = useNavigate();
  const [state, setState] = useState({ status: "loading" });
  const games = (winRates ?? []).slice(0, 3);

  useEffect(() => {
    let off = false;
    setState({ status: "loading" });
    getSquadBadge(squadId)
      .then((badge) => !off && setState({ status: "ok", badge }))
      .catch(
        (err) =>
          !off &&
          setState({
            status: "error",
            message: err.message || "Gagal memuat badge squad.",
          }),
      );
    return () => {
      off = true;
    };
  }, [squadId]);

  const { status, badge } = state;
  const totalBadge = badge ? badge.first + badge.second + badge.third : 0;

  return (
    <div className="sqd-perf">
      <section className="sqd-card">
        <header className="sqd-card-head">
          <h3>
            <i className="sqd-dot blue" /> WINRATE SQUAD
          </h3>
          <button
            type="button"
            className="sqd-link"
            onClick={() => navigate(`/squad/${squadId}/winrate`)}
          >
            Lihat Semua <Icon name="chevron-right" size={13} />
          </button>
        </header>

        {games.length === 0 ? (
          <p className="sqd-empty">Belum ada turnamen yang selesai</p>
        ) : (
          <div className="sqd-rates">
            {games.map((g, i) => {
              const pct = g.winRate ?? 0;
              return (
                <div key={g.id || i} className={`sqd-rate ${rateTone(pct)}`}>
                  <div className="sqd-rate-top">
                    <span>
                      <i className="sqd-dot" /> {g.name}
                    </span>
                    <span className="sqd-rate-num">
                      <small>
                        ({g.totalFirst}/{g.totalTournaments})
                      </small>{" "}
                      <b>{formatPercent(pct)}</b>
                    </span>
                  </div>
                  <div className="sqd-bar">
                    <i style={{ width: `${Math.min(pct, 100)}%` }} />
                  </div>
                </div>
              );
            })}
          </div>
        )}

        <p className="sqd-note">
          <Icon name="info" size={12} /> Metode: (Total Juara 1 / Total Turnamen
          Selesai per Game) × 100%
        </p>
      </section>

      <section className="sqd-card">
        <header className="sqd-card-head">
          <h3>
            <i className="sqd-dot amber" /> KOLEKSI BADGE PRESTASI
          </h3>
          <button
            type="button"
            className="sqd-link"
            onClick={() => navigate(`/squad/${squadId}/lencana`)}
          >
            Lihat Semua
            <Icon name="chevron-right" size={13} />
          </button>
        </header>

        {status === "loading" && <div className="sp-skel block" />}
        {status === "error" && <p className="sqd-empty">{state.message}</p>}
        {status === "ok" && totalBadge === 0 && (
          <p className="sqd-empty">
            Belum ada badge. Raih juara 1, 2, atau 3 untuk mendapatkannya.
          </p>
        )}
        {status === "ok" && totalBadge > 0 && (
          <div className="sqd-badges">
            {BADGES.map((b) => (
              <div key={b.type} className={`sqd-badge ${b.type}`}>
                <span className="sqd-badge-ic">
                  <Icon name="trophy" size={18} />
                </span>
                <strong>
                  {badge[b.key]}
                  <small>x</small>
                </strong>
                <b>{b.title}</b>
                <em>{b.label}</em>
              </div>
            ))}
          </div>
        )}

        <p className="sqd-note">
          <Icon name="sparkles" size={12} /> Badge dihitung dan ditampilkan
          berdasarkan akumulasi seluruh divisi game
        </p>
      </section>
    </div>
  );
}

export default SquadPerformance;
