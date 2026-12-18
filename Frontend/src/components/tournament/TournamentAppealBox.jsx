import { useEffect, useRef, useState } from "react";
import Icon from "../icon";
import { shortDate } from "../../utils/shortDate";
import "../../styles/tournament-appeal.css";

// "3 hari 4 jam" / "2 jam 10 menit" / "4 menit 12 detik"
export const formatLeft = (sec) => {
  const s = Math.max(0, Math.floor(Number(sec) || 0));
  const d = Math.floor(s / 86400);
  const h = Math.floor((s % 86400) / 3600);
  const m = Math.floor((s % 3600) / 60);
  const r = s % 60;
  if (d > 0) return `${d} hari ${h} jam`;
  if (h > 0) return `${h} jam ${m} menit`;
  return `${m} menit ${r} detik`;
};

// Hitung mundur dari sisa_detik. onEnd dipanggil sekali saat waktu habis.
export function Countdown({ seconds, onEnd }) {
  const [left, setLeft] = useState(seconds ?? 0);
  const ended = useRef(false);
  const endRef = useRef(onEnd);
  endRef.current = onEnd;

  useEffect(() => {
    setLeft(seconds ?? 0);
    ended.current = false;
  }, [seconds]);

  useEffect(() => {
    const t = setInterval(() => setLeft((v) => Math.max(0, v - 1)), 1000);
    return () => clearInterval(t);
  }, []);

  useEffect(() => {
    if (left <= 0 && !ended.current) {
      ended.current = true;
      endRef.current?.();
    }
  }, [left]);

  return (
    <b className="ta-left">{left > 0 ? formatLeft(left) : "Waktu habis"}</b>
  );
}

function TourList({ tours }) {
  if (!tours.length) return null;
  return (
    <ul className="ta-tours">
      {tours.map((t) => (
        <li key={t.id}>
          <Icon name="trophy" size={15} />
          <b>{t.name}</b>
          <span className="ta-chip">Dalam Peninjauan</span>
        </li>
      ))}
    </ul>
  );
}

// PB-19: kotak di atas pencarian/filter Turnamen Kelolaan.
// Belum Diajukan -> merah (timer + tombol banding). Menunggu -> biru (tanpa timer & tombol).
function TournamentAppealBox({ data, onAppeal, onExpired }) {
  if (!data) return null;
  const st = String(data.status ?? "").toLowerCase();

  if (st === "menunggu") {
    return (
      <section className="ta-box wait" role="status">
        <div className="ta-box-head">
          <span className="ta-ic">
            <Icon name="info" size={18} />
          </span>
          <div>
            <h3>Banding sedang ditinjau Admin Platform</h3>
            <p>
              Selama peninjauan, turnamen di bawah berstatus Dalam Peninjauan
              dan tidak dapat dikelola. Kamu akan menerima notifikasi setelah
              keputusan keluar.
            </p>
          </div>
        </div>
        <TourList tours={data.tours} />
      </section>
    );
  }

  if (!data.active || (st && st !== "belum diajukan")) return null;

  return (
    <section className="ta-box" role="alert">
      <div className="ta-box-head">
        <span className="ta-ic">
          <Icon name="alert" size={18} />
        </span>
        <div>
          <h3>Turnamen kamu dalam masa banding</h3>
          <p>
            {data.action ||
              "Akunmu akan disuspend dan turnamen yang kamu selenggarakan akan dihentikan jika banding tidak diajukan dalam 7 hari."}
          </p>
        </div>
      </div>

      <dl className="ta-rows">
        {data.sanction.level && (
          <div>
            <dt>Sanksi</dt>
            <dd>{data.sanction.level}</dd>
          </div>
        )}
        <div>
          <dt>Alasan</dt>
          <dd>{data.reason || "-"}</dd>
        </div>
        {data.source && (
          <div>
            <dt>Sumber</dt>
            <dd>{data.source}</dd>
          </div>
        )}
      </dl>

      <TourList tours={data.tours} />

      <div className="ta-foot">
        <div className="ta-timer">
          <span>
            <Icon name="calendar" size={14} /> Sisa waktu
          </span>
          {data.secondsLeft != null ? (
            <Countdown seconds={data.secondsLeft} onEnd={onExpired} />
          ) : (
            <b className="ta-left">-</b>
          )}
          {data.deadline && (
            <small>Batas pengajuan {shortDate(data.deadline)}</small>
          )}
        </div>
        {data.canAppeal && (
          <button type="button" className="ta-btn danger" onClick={onAppeal}>
            Ajukan Banding Turnamen
          </button>
        )}
      </div>
    </section>
  );
}

// Pop up setelah login (R17.19): muncul setiap login sampai banding diajukan
export function AppealPeriodPopup({ info, onView, onLater }) {
  return (
    <div className="ta-ov">
      <div className="ta-pop" role="dialog" aria-modal="true">
        <span className="ta-pop-ic">
          <Icon name="alert" size={22} />
        </span>
        <h3>Turnamenmu masuk masa banding</h3>
        <p>
          Akunmu akan disuspend dan turnamen yang kamu selenggarakan akan
          dihentikan jika banding tidak diajukan dalam 7 hari.
        </p>
        <dl className="ta-rows">
          <div>
            <dt>Sisa waktu</dt>
            <dd>
              {info.secondsLeft != null ? (
                <Countdown seconds={info.secondsLeft} />
              ) : (
                "-"
              )}
            </dd>
          </div>
          <div>
            <dt>Batas pengajuan</dt>
            <dd>{info.deadline ? shortDate(info.deadline) : "-"}</dd>
          </div>
          {info.reason && (
            <div>
              <dt>Alasan</dt>
              <dd>{info.reason}</dd>
            </div>
          )}
        </dl>
        <div className="ta-pop-actions">
          <button type="button" className="ta-btn ghost" onClick={onLater}>
            Nanti
          </button>
          <button type="button" className="ta-btn danger" onClick={onView}>
            Lihat
          </button>
        </div>
      </div>
    </div>
  );
}

export default TournamentAppealBox;
