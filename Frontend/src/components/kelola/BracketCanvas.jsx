import { useEffect, useMemo, useRef, useState } from "react";
import BracketIcon from "./BracketIcon";

// Ukuran kartu & kolom (px)
const COL_W = 250;
const OFF = 30; // jarak kartu dari tepi kiri kolom (tempat label #nomor)
const CARD_W = 190;
const ROW_H = 30;
const CARD_H = ROW_H * 2;
const PITCH = 80;
const PAD_Y = 18;
const HEAD_H = 64;
const DETOUR = 16; // jarak garis pemenang dari kartu yang dilewati

const ZOOM_MIN = 0.4;
const ZOOM_MAX = 1.5;

// Jam babak: WIB, format 24 jam
export function roundTime(iso) {
  if (!iso) return "";
  // Kontrak terbaru: waktu_mulai = "HH:MM" (WIB)
  if (/^\d{2}:\d{2}/.test(iso))
    return `${iso.slice(0, 2)}.${iso.slice(3, 5)} WIB`;
  const d = new Date(iso);
  if (Number.isNaN(d.getTime())) return "";
  const t = d.toLocaleTimeString("id-ID", {
    hour: "2-digit",
    minute: "2-digit",
    hour12: false,
    timeZone: "Asia/Jakarta",
  });
  return `${t.replace(":", ".")} WIB`;
}

// Hitung posisi tiap pertandingan: babak pertama berurutan, babak berikutnya
// berada di tengah antara kartu sumbernya (pemenang / yang kalah).
function buildLayout(rounds) {
  const pos = new Map(); // id -> { col, y }
  const feeders = new Map(); // id target -> [{ from, slot, kind }]
  const label = new Map(); // `${id}:${slot}` -> teks slot TBD

  rounds.forEach((r) =>
    r.matches.forEach((m) => {
      if (m.nextId) {
        feeders.set(m.nextId, [...(feeders.get(m.nextId) ?? []), m]);
        label.set(`${m.nextId}:${m.nextSlot}`, `Pemenang #${m.number}`);
      }
      if (m.loserNextId) {
        feeders.set(m.loserNextId, [...(feeders.get(m.loserNextId) ?? []), m]);
        label.set(`${m.loserNextId}:${m.loserNextSlot}`, `Kalah #${m.number}`);
      }
    }),
  );

  let maxY = 0;
  rounds.forEach((r, col) => {
    let prev = -Infinity;
    r.matches.forEach((m, i) => {
      const src = (feeders.get(m.id) ?? [])
        .map((f) => pos.get(f.id))
        .filter(Boolean);
      let y = src.length
        ? src.reduce((s, p) => s + p.y, 0) / src.length
        : i * PITCH;
      if (y < prev + PITCH) y = prev + PITCH; // cegah kartu bertumpuk
      prev = y;
      pos.set(m.id, { col, y });
      maxY = Math.max(maxY, y);
    });
  });

  return {
    pos,
    label,
    height: maxY + CARD_H + PAD_Y * 2,
    width: rounds.length * COL_W,
  };
}

function HiddenSquadIcon() {
  return (
    <svg
      width="12"
      height="12"
      viewBox="0 0 24 24"
      fill="none"
      stroke="currentColor"
      strokeWidth="2"
      strokeLinecap="round"
      strokeLinejoin="round"
      aria-hidden="true"
    >
      <path d="M10.733 5.076a10.744 10.744 0 0 1 11.205 6.575 1 1 0 0 1 0 .696 10.747 10.747 0 0 1-1.444 2.49" />
      <path d="M14.084 14.158a3 3 0 0 1-4.242-4.242" />
      <path d="M17.479 17.499a10.75 10.75 0 0 1-15.417-5.151 1 1 0 0 1 0-.696 10.75 10.75 0 0 1 4.446-5.143" />
      <path d="m2 2 20 20" />
    </svg>
  );
}

function SlotRow({ squad, bye, tbd, score, match, mineReg }) {
  const won = squad && match.winnerRegId && match.winnerRegId === squad.regId;
  const lost = squad && match.winnerRegId && match.winnerRegId !== squad.regId;
  const me = squad && mineReg && squad.regId === mineReg;
  const hidden = squad?.hidden === true;
  return (
    <div
      className={`kl-bk-slot ${tbd ? "tbd" : ""} ${bye ? "bye" : ""} ${won ? "won" : ""} ${lost ? "lost" : ""} ${me ? "me" : ""} ${hidden ? "hidden" : ""}`}
    >
      <span className="kl-bk-seed">
        {hidden ? <HiddenSquadIcon /> : (squad?.seed ?? "")}
      </span>
      <span className="kl-bk-name" title={squad?.name}>
        {squad ? squad.name : bye ? "BYE" : tbd}
      </span>
      <span className="kl-bk-score">{score ?? "-"}</span>
    </div>
  );
}

function MatchCard({ match, y, col, label, mineReg, onScore, onReport }) {
  const aTbd = !match.a ? (label.get(`${match.id}:A`) ?? "TBD") : "";
  const bTbd =
    !match.b && !match.isBye ? (label.get(`${match.id}:B`) ?? "TBD") : "";
  const empty = !match.a && !match.b;
  // Penyelenggara: pensil input/revisi skor (bisa_update_skor). Pemain: pensil lapor hasil (pertandingan squad sendiri).
  const scorable = Boolean(onScore) && match.canScore;
  const reportable =
    Boolean(onReport) &&
    match.mine &&
    Boolean(match.a) &&
    Boolean(match.b) &&
    !match.isBye;
  const hasPen = scorable || reportable;
  return (
    <div
      className={`kl-bk-match ${empty ? "empty" : ""} ${match.mine ? "mine" : ""} ${hasPen ? "scorable" : ""}`}
      style={{
        left: col * COL_W + OFF,
        top: y + PAD_Y,
        width: CARD_W,
        height: CARD_H,
      }}
    >
      <i className="kl-bk-no">#{match.number}</i>
      <div className="kl-bk-rows">
        <SlotRow
          squad={match.a}
          tbd={aTbd}
          score={match.scoreA}
          match={match}
          mineReg={mineReg}
        />
        <SlotRow
          squad={match.b}
          bye={match.isBye}
          tbd={bTbd}
          score={match.scoreB}
          match={match}
          mineReg={mineReg}
        />
      </div>
      {hasPen && (
        <button
          type="button"
          className="kl-bk-pen"
          aria-label={
            scorable
              ? `${match.scoreA === null ? "Input" : "Revisi"} skor pertandingan #${match.number}`
              : `Laporkan hasil pertandingan #${match.number}`
          }
          onClick={() => (scorable ? onScore(match) : onReport(match))}
        >
          <BracketIcon name="pencil" size={13} />
        </button>
      )}
    </div>
  );
}

function Connectors({ rounds, layout }) {
  const paths = [];
  const mineLines = []; // jalur squad sendiri digambar terakhir agar di atas garis lain
  const byId = new Map();
  rounds.forEach((r) => r.matches.forEach((x) => byId.set(x.id, x)));
  rounds.forEach((r) =>
    r.matches.forEach((m) => {
      const from = layout.pos.get(m.id);
      [
        [m.nextId, false],
        [m.loserNextId, true],
      ].forEach(([targetId, loser]) => {
        const to = targetId && layout.pos.get(targetId);
        if (!from || !to || to.col <= from.col) return;
        const sx = from.col * COL_W + OFF + CARD_W;
        const sy = from.y + PAD_Y + ROW_H;
        const tx = to.col * COL_W + OFF;
        const ty = to.y + PAD_Y + ROW_H;
        const mx = tx - OFF;
        // Garis pemenang yang melompati satu kolom (Semifinal -> Final melewati kolom Juara 3):
        // menjauh dulu dari kartu di tengah (naik/turun) supaya tidak mepet.
        const skip = !loser && to.col - from.col > 1 && sy !== ty;
        const dy = sy < ty ? -DETOUR : DETOUR;
        const d = skip
          ? `M${sx} ${sy}H${sx + DETOUR}V${sy + dy}H${mx}V${ty}H${tx}`
          : `M${sx} ${sy}H${mx}V${ty}H${tx}`;
        const mineLine = m.mine && byId.get(targetId)?.mine && !loser;
        (mineLine ? mineLines : paths).push(
          <path
            key={`${m.id}-${targetId}-${loser ? "l" : "w"}`}
            d={d}
            className={loser ? "loser" : mineLine ? "mine" : ""}
          />,
        );
      });
    }),
  );
  return (
    <svg
      className="kl-bk-lines"
      width={layout.width}
      height={layout.height}
      aria-hidden="true"
    >
      {paths}
      {mineLines}
    </svg>
  );
}

// rounds   : daftar babak dari backend (sudah berurutan)
// editable : tampilkan ikon pensil di header babak
// onEdit   : (round) => void
// mineReg  : id_pendaftaran squad milik user (tampilan peserta) -> baris squad diberi tanda
// onScore  : (match) => void; pensil skor muncul di kartu yang bisa_update_skor = true (penyelenggara)
// onReport : (match) => void; pensil lapor hasil muncul di kartu pertandingan squad pemain (peserta)
function BracketCanvas({
  rounds,
  editable = false,
  onEdit,
  mineReg = null,
  onScore,
  onReport,
}) {
  const [zoom, setZoom] = useState(1);
  const wrapRef = useRef(null);
  const layout = useMemo(() => buildLayout(rounds), [rounds]);

  const clamp = (z) =>
    Math.min(ZOOM_MAX, Math.max(ZOOM_MIN, Math.round(z * 100) / 100));
  // +/- selalu jatuh ke kelipatan 10% (…90, 100, 110…), tidak meleset karena pecahan hasil "Sesuaikan"
  const zoomIn = () =>
    setZoom((z) => clamp(Math.floor(z * 10 + 0.001) / 10 + 0.1));
  const zoomOut = () =>
    setZoom((z) => clamp(Math.ceil(z * 10 - 0.001) / 10 - 0.1));
  // Sesuaikan: muat ke lebar layar, tapi tidak pernah diperbesar melebihi 100%
  const fit = () => {
    const w = wrapRef.current?.clientWidth;
    if (w) setZoom(clamp(Math.min(1, (w - 12) / layout.width)));
  };

  // HP / layar sempit: bracket otomatis "Sesuaikan" saat dibuka atau saat jumlah babak berubah
  useEffect(() => {
    if (window.matchMedia("(max-width: 640px)").matches) fit();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [layout.width]);

  return (
    <div className="kl-bk">
      <div className="kl-bk-scroll" ref={wrapRef}>
        <div className="kl-bk-zoom" style={{ zoom, width: layout.width }}>
          <div className="kl-bk-heads" style={{ height: HEAD_H }}>
            {rounds.map((r) => (
              <div className="kl-bk-head" key={r.id} style={{ width: COL_W }}>
                <div>
                  <b>{r.name}</b>
                  <span className={roundTime(r.startTime) ? "" : "unset"}>
                    {roundTime(r.startTime) || "Belum diatur"}
                  </span>
                </div>
                {editable && (
                  <button
                    type="button"
                    className="kl-bk-edit"
                    aria-label={`Edit jadwal ${r.name}`}
                    onClick={() => onEdit(r)}
                  >
                    <BracketIcon name="pencil" size={14} />
                  </button>
                )}
              </div>
            ))}
          </div>
          <div className="kl-bk-body" style={{ height: layout.height }}>
            <Connectors rounds={rounds} layout={layout} />
            {rounds.map((r, col) =>
              r.matches.map((m) => (
                <MatchCard
                  key={m.id}
                  match={m}
                  col={col}
                  y={layout.pos.get(m.id)?.y ?? 0}
                  label={layout.label}
                  mineReg={mineReg}
                  onScore={onScore}
                  onReport={onReport}
                />
              )),
            )}
          </div>
        </div>
      </div>

      <div className="kl-bk-zoombar">
        <button type="button" aria-label="Perkecil" onClick={zoomOut}>
          <BracketIcon name="minus" size={14} />
        </button>
        <span>{Math.round(zoom * 100)}%</span>
        <button type="button" aria-label="Perbesar" onClick={zoomIn}>
          <BracketIcon name="plus" size={14} />
        </button>
        <i />
        <button type="button" className="fit" onClick={fit}>
          <BracketIcon name="fit" size={14} /> Sesuaikan
        </button>
      </div>
    </div>
  );
}

export default BracketCanvas;
