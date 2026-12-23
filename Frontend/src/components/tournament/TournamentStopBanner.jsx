import { useState } from "react";
import Icon from "../icon";
import { longDate } from "../../utils/date";
import "../../styles/tournament-stop-info.css";

function CopyButton({ text }) {
  const [done, setDone] = useState(false);

  const copy = async () => {
    try {
      await navigator.clipboard.writeText(text);
    } catch {
      const area = document.createElement("textarea");
      area.value = text;
      document.body.appendChild(area);
      area.select();
      document.execCommand("copy");
      area.remove();
    }
    setDone(true);
    setTimeout(() => setDone(false), 1500);
  };

  return (
    <button type="button" className="ts-copy" onClick={copy}>
      {done && <Icon name="check" size={13} />}
      {done ? "Tersalin" : "Salin"}
    </button>
  );
}

function TournamentStopBanner({ info, viewer = "peserta" }) {
  const isHost = viewer === "penyelenggara";

  const rows = isHost
    ? [
        { label: "Alasan penghentian", value: info?.reason || "-" },
        {
          label: "Tanggal dihentikan",
          value: info?.stoppedAt ? longDate(info.stoppedAt) : "",
        },
      ]
    : [
        { label: "Alasan penghentian", value: info?.reason || "-" },
        { label: "Penanggung jawab", value: info?.contactName || "-" },
        {
          label: "Nomor telepon",
          value: info?.contactPhone || "-",
          copy: Boolean(info?.contactPhone),
        },
      ];

  return (
    <div className="cancel-banner danger ts-banner">
      <Icon name="ban" size={20} />
      <div className="ts-body">
        <b>Turnamen dihentikan</b>
        <small>Turnamen ini dihentikan oleh Admin Platform.</small>
        <dl className="ts-rows">
          {rows
            .filter((r) => r.value)
            .map((r) => (
              <div key={r.label}>
                <dt>{r.label}</dt>
                <dd>
                  <span>{r.value}</span>
                  {r.copy && <CopyButton text={r.value} />}
                </dd>
              </div>
            ))}
        </dl>
        <p className="ts-foot">
          {isHost
            ? "Kelola bracket, skor, laporan, dan pengumuman tidak tersedia lagi. Peserta turnamen akan menghubungi kamu untuk meminta pertanggungjawaban."
            : "Hubungi penyelenggara untuk meminta pertanggungjawaban."}
        </p>
      </div>
    </div>
  );
}

export default TournamentStopBanner;
