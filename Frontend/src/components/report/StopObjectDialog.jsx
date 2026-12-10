import { useState } from "react";
import Icon from "../icon";
import { TourStatus } from "./ReportBits";

// Popup "Hentikan Komunitas?" / "Hentikan Turnamen?" (R17.03–R17.05).
// Alasan = kategori terbanyak; bila "Lainnya" admin wajib menulis keterangan.
function StopObjectDialog({ detail, busy, error, onConfirm, onClose }) {
  const [note, setNote] = useState("");
  const isCommunity = detail.jenis === "komunitas";
  const o = detail.object;
  const askNote = detail.needNote;
  const canSend = !busy && (!askNote || note.trim() !== "");
  const who = isCommunity ? "Admin Komunitas" : "penyelenggara";
  const admins = (o.admins ?? []).map((a) => `@${a.username}`).join(", ");
  const host = o.organizer?.username ? `@${o.organizer.username}` : "";
  const counted = detail.topCount
    ? ` (${detail.topCount} dari ${detail.count} pelapor)`
    : "";

  const noteField = (
    <>
      <label className="lp-label" htmlFor="lp-stop-note">
        Keterangan{isCommunity ? "" : " pelanggaran"} <i>*</i>
      </label>
      <textarea
        id="lp-stop-note"
        className="lp-note"
        value={note}
        maxLength={detail.maxNote}
        placeholder="Jelaskan pelanggaran karena kategori terbanyak adalah Lainnya..."
        onChange={(e) => setNote(e.target.value)}
        aria-invalid={Boolean(error)}
      />
      <small className="lp-count">
        {note.length}/{detail.maxNote}
      </small>
    </>
  );

  return (
    <div
      className="lp-ov"
      onMouseDown={(e) => e.target === e.currentTarget && !busy && onClose()}
    >
      <div className="lp-dialog" role="dialog" aria-modal="true">
        <span className="lp-dlg-ic danger">
          <Icon name="ban" size={18} />
        </span>
        <h3>{isCommunity ? "Hentikan Komunitas?" : "Hentikan Turnamen?"}</h3>
        {isCommunity ? (
          <p>
            Komunitas <b>{o.name}</b> akan dihentikan dan tidak dapat diakses
            lagi. Seluruh Admin Komunitas
            {admins ? (
              <>
                {" "}
                (<b>{admins}</b>)
              </>
            ) : (
              ""
            )}{" "}
            akan mendapat sanksi <b>Suspend Selamanya</b>.
          </p>
        ) : (
          <p>
            Turnamen <b>{o.name}</b> akan dihentikan beserta seluruh
            aktivitasnya. Penyelenggara
            {host ? (
              <>
                {" "}
                (<b>{host}</b>)
              </>
            ) : (
              ""
            )}{" "}
            akan mendapat sanksi <b>Suspend Selamanya</b>.
          </p>
        )}

        <div className="lp-reason">
          <small>Alasan penghentian</small>
          <span className="lp-chip big">{detail.topCategory || "-"}</span>
          {askNote && !isCommunity ? (
            <p>
              Kategori terbanyak adalah Lainnya{counted}. Isi keterangan di
              bawah sebagai alasan yang ditampilkan kepada {who} saat mencoba
              login.
            </p>
          ) : (
            <>
              <p>Diambil otomatis dari kategori terbanyak{counted}.</p>
              <p className="dim">
                Alasan ini ditampilkan kepada {who} saat mencoba login.
              </p>
            </>
          )}
          {askNote && !isCommunity && noteField}
        </div>

        {askNote && isCommunity && (
          <div className="lp-note-wrap">
            {noteField}
            <p className="lp-hint">
              Keterangan ditampilkan kepada Admin Komunitas saat mencoba login.
            </p>
          </div>
        )}

        {detail.activeTournaments.length > 0 && (
          <div className="lp-tours">
            <b className="lp-tours-title">
              <Icon name="alert" size={16} />{" "}
              {isCommunity
                ? "Turnamen aktif akan ikut dihentikan"
                : "Turnamen aktif lain akan ikut dihentikan"}
            </b>
            <p>
              {isCommunity
                ? "Admin Komunitas berikut menyelenggarakan turnamen yang masih aktif. Turnamen ini akan ikut dihentikan:"
                : `${host || "Penyelenggara"} juga menyelenggarakan turnamen aktif berikut:`}
            </p>
            <ul>
              {detail.activeTournaments.map((t) => {
                const sub = [
                  t.game,
                  t.teams != null ? `${t.teams} tim` : "",
                ].filter(Boolean);
                return (
                  <li key={t.id}>
                    <Icon name="trophy" size={15} />
                    <span className="lp-tour-text">
                      <b>{t.name}</b>
                      {sub.length > 0 && <small>{sub.join(" • ")}</small>}
                    </span>
                    {t.host && <span className="lp-tour-host">@{t.host}</span>}
                    <TourStatus status={t.status} />
                  </li>
                );
              })}
            </ul>
            <small>
              {isCommunity
                ? "Peserta akan menerima notifikasi berisi nama dan nomor telepon penanggung jawab. Tidak ada pengembalian dana melalui sistem."
                : "Peserta turnamen tersebut juga menerima notifikasi kontak penyelenggara."}
            </small>
          </div>
        )}

        {error && <p className="lp-err">{error}</p>}

        <div className="lp-warn">
          <Icon name="alert" size={15} /> Penghentian bersifat final dan tidak
          dapat dipulihkan.
        </div>

        <div className="lp-foot">
          <button
            type="button"
            className="lp-btn ghost"
            disabled={busy}
            onClick={onClose}
          >
            Batal
          </button>
          <button
            type="button"
            className="lp-btn danger"
            disabled={!canSend}
            onClick={() => onConfirm(askNote ? note.trim() : "")}
          >
            {busy ? "Memproses..." : "Hentikan & Suspend"}
          </button>
        </div>
      </div>
    </div>
  );
}

export default StopObjectDialog;
