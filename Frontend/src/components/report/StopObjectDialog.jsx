import { useState } from "react";
import Icon from "../icon";
import { TourStatus } from "./ReportBits";

// Popup "Hentikan Komunitas?" / "Hentikan Turnamen?" (R17.03–R17.05, revisi PB-11).
// Komunitas: Admin Platform memilih Admin Komunitas yang disuspend (bawaan semua tercentang).
// Turnamen: bila penyelenggara masih punya turnamen aktif lain -> masa banding 7 hari.
// onConfirm(note, adminIds) — adminIds undefined bila BE belum mengirim daftar_admin.
function StopObjectDialog({ detail, busy, error, onConfirm, onClose }) {
  const [note, setNote] = useState("");
  const isCommunity = detail.jenis === "komunitas";
  const o = detail.object;
  const askNote = detail.needNote;
  const adminList = detail.admins ?? [];
  const useChecks = isCommunity && detail.hasAdminList;
  const [picked, setPicked] = useState(
    () => new Set(adminList.filter((a) => a.checked).map((a) => a.id)),
  );

  const chosen = adminList.filter((a) => picked.has(a.id));
  const allChecked = adminList.length > 0 && chosen.length === adminList.length;
  const blocked = !isCommunity && detail.inAppeal; // penyelenggara sedang masa banding
  const canSend = !busy && !blocked && (!askNote || note.trim() !== "");
  const who = isCommunity ? "Admin Komunitas" : "penyelenggara";
  const admins = (o.admins ?? []).map((a) => `@${a.username}`).join(", ");
  const host = o.organizer?.username ? `@${o.organizer.username}` : "";
  const counted = detail.topCount
    ? ` (${detail.topCount} dari ${detail.count} pelapor)`
    : "";

  const toggle = (id) =>
    setPicked((prev) => {
      const next = new Set(prev);
      if (next.has(id)) next.delete(id);
      else next.add(id);
      return next;
    });
  const toggleAll = () =>
    setPicked(allChecked ? new Set() : new Set(adminList.map((a) => a.id)));

  // Komunitas: hanya turnamen milik admin yang dicentang
  const chosenNames = new Set(chosen.map((a) => a.username.toLowerCase()));
  // Hanya turnamen milik admin yang dicentang (cocokkan id_user penyelenggara)
  const chosenHasTour = chosen.some((a) => a.activeCount > 0);
  const tours = useChecks
    ? detail.activeTournaments.filter((t) =>
        t.hostId != null
          ? picked.has(t.hostId)
          : t.host
            ? chosenNames.has(t.host.toLowerCase())
            : chosenHasTour,
      )
    : detail.activeTournaments;
  const appeal = isCommunity
    ? chosen.some((a) => a.appealPeriod || a.activeCount > 0)
    : detail.appealPeriod;
  const suspendSomeone = !useChecks || chosen.length > 0;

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
          useChecks ? (
            <p>
              Komunitas <b>{o.name}</b> akan dihentikan dan tidak dapat diakses
              lagi. Pilih Admin Komunitas yang akan mendapat sanksi{" "}
              <b>Suspend Selamanya</b>.
            </p>
          ) : (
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
          )
        ) : detail.appealPeriod ? (
          <p>
            Turnamen <b>{o.name}</b> dan turnamen aktif lain milik penyelenggara
            {host ? (
              <>
                {" "}
                (<b>{host}</b>)
              </>
            ) : (
              ""
            )}{" "}
            akan berstatus <b>Dalam Peninjauan</b>. Penyelenggara diberi waktu{" "}
            <b>7 hari</b> untuk mengajukan banding. Jika banding tidak diajukan
            atau ditolak, akun mendapat sanksi <b>Suspend Selamanya</b> dan
            turnamen dihentikan.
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

        {blocked && (
          <p className="lp-err">
            Penyelenggara sedang dalam masa banding turnamen. Tunggu hasil
            banding sebelum menindak laporan ini.
          </p>
        )}

        {useChecks && (
          <div className="lp-adm">
            <div className="lp-adm-head">
              <label className="lp-adm-all">
                <input
                  type="checkbox"
                  checked={allChecked}
                  disabled={busy || adminList.length === 0}
                  onChange={toggleAll}
                />{" "}
                Pilih semua
              </label>
              <small>
                {chosen.length} dari {adminList.length} dipilih
              </small>
            </div>
            <ul>
              {adminList.map((a) => (
                <li key={a.id}>
                  <label
                    className={`lp-adm-row ${picked.has(a.id) ? "on" : ""}`}
                  >
                    <input
                      type="checkbox"
                      checked={picked.has(a.id)}
                      disabled={busy}
                      onChange={() => toggle(a.id)}
                    />
                    <b>@{a.username}</b>
                    {a.activeCount > 0 && (
                      <span className="lp-adm-tag amber">
                        Menyelenggarakan turnamen
                        {a.activeCount > 1 ? ` (${a.activeCount})` : ""}
                      </span>
                    )}
                    {a.inAppeal && (
                      <span className="lp-adm-tag blue">
                        Sedang masa banding
                      </span>
                    )}
                  </label>
                </li>
              ))}
            </ul>
            {chosen.length === 0 && (
              <p className="lp-hint">
                Tidak ada Admin Komunitas yang disuspend. Komunitas tetap
                dihentikan.
              </p>
            )}
          </div>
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

        {tours.length > 0 && (
          <div className="lp-tours">
            <b className="lp-tours-title">
              <Icon name="alert" size={16} />{" "}
              {appeal
                ? isCommunity
                  ? "Turnamen aktif akan masuk Dalam Peninjauan"
                  : "Turnamen aktif lain akan masuk Dalam Peninjauan"
                : isCommunity
                  ? "Turnamen aktif akan ikut dihentikan"
                  : "Turnamen aktif lain akan ikut dihentikan"}
            </b>
            <p>
              {isCommunity
                ? appeal
                  ? "Admin Komunitas terpilih menyelenggarakan turnamen aktif berikut. Admin tersebut diberi masa banding 7 hari dan turnamennya berstatus Dalam Peninjauan:"
                  : "Admin Komunitas berikut menyelenggarakan turnamen yang masih aktif. Turnamen ini akan ikut dihentikan:"
                : `${host || "Penyelenggara"} juga menyelenggarakan turnamen aktif berikut:`}
            </p>
            <ul>
              {tours.map((t) => {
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
              {appeal
                ? "Jika banding tidak diajukan atau ditolak, turnamen dihentikan dan peserta menerima notifikasi berisi kontak penanggung jawab."
                : isCommunity
                  ? "Peserta akan menerima notifikasi berisi nama dan nomor telepon penanggung jawab. Tidak ada pengembalian dana melalui sistem."
                  : "Peserta turnamen tersebut juga menerima notifikasi kontak penyelenggara."}
            </small>
          </div>
        )}

        {error && <p className="lp-err">{error}</p>}

        <div className="lp-warn">
          <Icon name="alert" size={15} />{" "}
          {isCommunity
            ? "Admin Komunitas dapat mengajukan banding penghentian satu kali."
            : appeal
              ? "Sanksi berlaku jika banding tidak diajukan dalam 7 hari atau ditolak."
              : "Penghentian bersifat final dan tidak dapat dipulihkan."}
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
            onClick={() =>
              onConfirm(
                askNote ? note.trim() : "",
                useChecks ? chosen.map((a) => a.id) : undefined,
              )
            }
          >
            {busy
              ? "Memproses..."
              : suspendSomeone
                ? "Hentikan & Suspend"
                : "Hentikan Komunitas"}
          </button>
        </div>
      </div>
    </div>
  );
}

export default StopObjectDialog;
