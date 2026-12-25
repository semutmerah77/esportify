import { useEffect, useState } from "react";
import Icon from "../icon";
import { GavelIcon, LEVEL_CLASS, TourStatus } from "./ReportBits";
import {
  SANCTION_LEVELS,
  applySanction,
  getSanctionForm,
  isAbort,
} from "../../services/reportApi";

const LEVEL_TEXT = {
  Peringatan: "Akun menerima notifikasi peringatan beserta alasannya.",
  "Suspend 7 Hari": "Akun tidak dapat login selama 7 hari.",
  "Suspend 30 Hari": "Akun tidak dapat login selama 30 hari.",
  "Suspend Selamanya": "Akun tidak dapat login secara permanen.",
};

// "Riwayat: 1 Peringatan, 1 Suspend 7 Hari"
const historyText = (list) => {
  if (!list.length) return "Riwayat: belum pernah disanksi";
  const count = {};
  list.forEach((s) => (count[s.level] = (count[s.level] ?? 0) + 1));
  return `Riwayat: ${Object.entries(count)
    .map(([lv, n]) => `${n} ${lv}`)
    .join(", ")}`;
};

// PB-12: popup "Jatuhkan Sanksi" + popup "Turnamen akan ikut dihentikan" (bila ada turnamen aktif).
// onDone({ level, username }) saat berhasil; onFail(err) untuk error di luar validasi form.
function SanctionDialog({ detail, onDone, onFail, onClose }) {
  const o = detail.object;
  const [form, setForm] = useState(null);
  const [level, setLevel] = useState("");
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState("");
  const [warn, setWarn] = useState(false); // popup konfirmasi turnamen

  useEffect(() => {
    const ctrl = new AbortController();
    getSanctionForm(o.id, { signal: ctrl.signal })
      .then(setForm)
      .catch((err) => !isAbort(err) && onFail(err));
    return () => ctrl.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [o.id]);

  const askNote = form?.needNote ?? detail.needNote;
  const maxNote = form?.maxNote ?? detail.maxNote;
  const canSend = !busy && form && level && (!askNote || note.trim() !== "");
  const counted = detail.topCount
    ? ` (${detail.topCount} dari ${detail.count} pelapor)`
    : "";

  const send = async (confirm = false) => {
    setBusy(true);
    setError("");
    try {
      const res = await applySanction(o.id, {
        level,
        note: askNote ? note : "",
        confirm,
      });
      onDone({
        level: res.level,
        username: res.username || o.username,
        appealPeriod: res.appealPeriod,
        message: res.message,
      });
    } catch (err) {
      setBusy(false);
      if (err.status === 409) {
        setWarn(true);
        return;
      }
      const f = err.fields ?? {};
      const msg = f.keterangan_pelanggaran ?? f.tingkat_sanksi;
      if (err.status === 422 && msg) {
        setWarn(false);
        setError(Array.isArray(msg) ? msg[0] : msg);
        return;
      }
      onFail(err);
    }
  };

  // Suspend + ada turnamen aktif -> tampilkan popup peringatan dulu
  const confirm = () => {
    if (!canSend) return;
    if (level !== "Peringatan" && (form?.activeCount ?? 0) > 0) setWarn(true);
    else send(false);
  };

  if (warn) {
    const list = form?.activeTournaments ?? [];
    return (
      <div className="lp-ov">
        <div className="lp-dialog" role="dialog" aria-modal="true">
          <span className="lp-dlg-ic amber">
            <Icon name="alert" size={18} />
          </span>
          <h3>Turnamen akan ikut dihentikan</h3>
          <p>
            Akun <b>{o.username}</b> menyelenggarakan{" "}
            {form?.activeCount || list.length} turnamen aktif. Jika sanksi{" "}
            <b>{level}</b> diterapkan, turnamen berikut akan ikut Dihentikan:
          </p>
          {list.length > 0 && (
            <ul className="lp-tour-cards">
              {list.map((t) => (
                <li key={t.id}>
                  <span className="lp-trophy">
                    <Icon name="trophy" size={15} />
                  </span>
                  <b>{t.name}</b>
                  <TourStatus status={t.status} />
                </li>
              ))}
            </ul>
          )}
          <p className="lp-hint">
            Peserta akan menerima notifikasi berisi nama dan nomor telepon
            penyelenggara. Tidak ada pengembalian dana melalui sistem.
          </p>
          <div className="lp-foot">
            <button
              type="button"
              className="lp-btn ghost"
              disabled={busy}
              onClick={() => setWarn(false)}
            >
              Batal
            </button>
            <button
              type="button"
              className="lp-btn danger"
              disabled={busy}
              onClick={() => send(true)}
            >
              {busy ? "Memproses..." : "Konfirmasi"}
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div
      className="lp-ov"
      onMouseDown={(e) => e.target === e.currentTarget && !busy && onClose()}
    >
      <div className="lp-dialog lp-sanction" role="dialog" aria-modal="true">
        <div className="lp-sanc-head">
          <span className="lp-dlg-ic danger">
            <GavelIcon size={17} />
          </span>
          <div>
            <h3>Jatuhkan Sanksi</h3>
            <span>Pada {o.username}</span>
          </div>
          <button
            type="button"
            className="lp-x"
            aria-label="Tutup"
            disabled={busy}
            onClick={onClose}
          >
            <Icon name="x" size={16} />
          </button>
        </div>
        <p className="lp-hint">{historyText(detail.sanctions)}</p>

        <span className="lp-label">
          Tingkat sanksi <i>*</i>
        </span>
        {!form ? (
          <div className="lp-levels" aria-hidden="true">
            {[0, 1, 2, 3].map((n) => (
              <span key={n} className="lp-skel" style={{ height: 88 }} />
            ))}
          </div>
        ) : (
          <div className="lp-levels" role="radiogroup">
            {(form.levels.length ? form.levels : SANCTION_LEVELS).map((lv) => {
              const locked = form.inAppeal && lv !== "Peringatan";
              return (
                <label
                  key={lv}
                  className={`lp-level ${level === lv ? "on" : ""} ${locked ? "locked" : ""}`}
                >
                  <input
                    type="radio"
                    name="tingkat-sanksi"
                    checked={level === lv}
                    disabled={locked}
                    onChange={() => setLevel(lv)}
                  />
                  <span className="lp-level-top">
                    <i aria-hidden="true" />
                    <span className={`lp-lv ${LEVEL_CLASS[lv] ?? ""}`}>
                      {lv}
                    </span>
                  </span>
                  <small>{LEVEL_TEXT[lv] ?? ""}</small>
                </label>
              );
            })}
          </div>
        )}
        {form?.inAppeal && (
          <p className="lp-hint">
            Akun sedang dalam masa banding turnamen. Sanksi Suspend tidak dapat
            dijatuhkan sampai banding selesai.
          </p>
        )}

        <div className="lp-reason">
          <small>Alasan sanksi</small>
          <span className="lp-chip big">
            {form?.topCategory || detail.topCategory || "-"}
          </span>
          <p>Diambil otomatis dari kategori terbanyak{counted}.</p>
          <p className="dim">Alasan ini ditampilkan kepada pemilik akun.</p>
        </div>

        {askNote && (
          <div className="lp-note-wrap">
            <label className="lp-label" htmlFor="lp-sanc-note">
              Keterangan <i>*</i>
            </label>
            <textarea
              id="lp-sanc-note"
              className="lp-note"
              value={note}
              maxLength={maxNote}
              placeholder="Jelaskan pelanggaran karena kategori terbanyak adalah Lainnya..."
              onChange={(e) => setNote(e.target.value)}
              aria-invalid={Boolean(error)}
            />
            <div className="lp-note-foot">
              <small>Keterangan ditampilkan kepada pemilik akun.</small>
              <small>
                {note.length}/{maxNote}
              </small>
            </div>
          </div>
        )}

        {error && <p className="lp-err">{error}</p>}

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
            onClick={confirm}
          >
            {busy ? "Memproses..." : "Konfirmasi"}
          </button>
        </div>
      </div>
    </div>
  );
}

export default SanctionDialog;
