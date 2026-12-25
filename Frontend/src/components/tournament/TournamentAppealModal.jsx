import { useEffect, useRef, useState } from "react";
import Icon from "../icon";
import { ProofPreview } from "../report/ReportBits";
import { submitTournamentAppeal } from "../../services/tournamentAppealApi";
import { shortDate } from "../../utils/shortDate";
import "../../styles/komunitas.css";
import "../../styles/report.css";
import "../../styles/tournament-appeal.css";

const MAX_SIZE = 2 * 1024 * 1024;
const first = (v) => (Array.isArray(v) ? v[0] : v);

// PB-19: pop up Ajukan Banding Turnamen + konfirmasi sebelum kirim.
// onSent(res) setelah berhasil; onFail(message) bila server menolak (non-validasi).
function TournamentAppealModal({ data, onClose, onSent, onFail }) {
  const maxNote = data.maxNote || 1000;
  const maxFiles = data.maxFiles || 3;
  const [note, setNote] = useState("");
  const [files, setFiles] = useState([]); // [{ file, url }]
  const [errors, setErrors] = useState({});
  const [confirming, setConfirming] = useState(false);
  const [busy, setBusy] = useState(false);
  const [preview, setPreview] = useState("");
  const inputRef = useRef(null);

  const filesRef = useRef(files);
  filesRef.current = files;
  useEffect(
    () => () => filesRef.current.forEach((f) => URL.revokeObjectURL(f.url)),
    [],
  );

  const pick = (e) => {
    const list = Array.from(e.target.files ?? []);
    e.target.value = "";
    setErrors((x) => ({ ...x, bukti: "" }));
    if (list.length > maxFiles - files.length) {
      setErrors((x) => ({
        ...x,
        bukti: `Bukti banding maksimal ${maxFiles} gambar.`,
      }));
      return;
    }
    for (const f of list) {
      if (!["image/jpeg", "image/png"].includes(f.type)) {
        setErrors((x) => ({
          ...x,
          bukti: "Bukti banding harus berformat JPG atau PNG.",
        }));
        return;
      }
      if (f.size > MAX_SIZE) {
        setErrors((x) => ({
          ...x,
          bukti: "Ukuran setiap bukti banding maksimal 2 MB.",
        }));
        return;
      }
    }
    setFiles((cur) => [
      ...cur,
      ...list.map((file) => ({ file, url: URL.createObjectURL(file) })),
    ]);
  };

  const remove = (i) =>
    setFiles((cur) => {
      URL.revokeObjectURL(cur[i].url);
      return cur.filter((_, n) => n !== i);
    });

  // Validasi dulu, lalu tampilkan konfirmasi
  const review = (e) => {
    e.preventDefault();
    if (!note.trim()) {
      setErrors({ keterangan: "Keterangan banding wajib diisi." });
      return;
    }
    setConfirming(true);
  };

  const send = async () => {
    if (busy) return;
    setBusy(true);
    setErrors({});
    try {
      const res = await submitTournamentAppeal(data.sanctionId, {
        note,
        files: files.map((f) => f.file),
      });
      onSent(res);
    } catch (err) {
      setBusy(false);
      setConfirming(false);
      const f = err.fields ?? {};
      if (err.status === 422 && Object.keys(f).length) {
        setErrors({
          keterangan: first(f.keterangan) ?? "",
          bukti:
            first(f.bukti) ??
            first(f["bukti.0"]) ??
            first(f["bukti.1"]) ??
            first(f["bukti.2"]) ??
            "",
        });
        return;
      }
      onFail(err.message || "Banding turnamen gagal dikirim.");
    }
  };

  if (confirming) {
    return (
      <div className="cm-ov">
        <div className="cm-dialog cm-act" role="dialog" aria-modal="true">
          <h3>Kirim banding turnamen?</h3>
          <p>
            Banding hanya bisa dikirim sekali dan tidak bisa diubah. Pastikan
            keterangan dan bukti sudah benar.
          </p>
          <div className="cm-form-actions">
            <button
              type="button"
              className="cm-btn"
              disabled={busy}
              onClick={() => setConfirming(false)}
            >
              Periksa lagi
            </button>
            <button
              type="button"
              className="cm-btn primary"
              disabled={busy}
              onClick={send}
            >
              {busy ? "Mengirim..." : "Ya, Kirim Banding"}
            </button>
          </div>
        </div>
      </div>
    );
  }

  return (
    <div
      className="cm-ov"
      onMouseDown={(e) => e.target === e.currentTarget && onClose()}
    >
      <form
        className="cm-dialog cm-form cm-ap"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ta-ap-title"
        onSubmit={review}
        noValidate
      >
        <div className="cm-ap-head">
          <h3 id="ta-ap-title">Ajukan Banding Turnamen</h3>
          <button
            type="button"
            className="cm-ap-x"
            aria-label="Tutup"
            onClick={onClose}
          >
            <Icon name="x" size={18} />
          </button>
        </div>

        <dl className="cm-ap-info">
          <div>
            <dt>Alasan</dt>
            <dd>{data.reason || "-"}</dd>
          </div>
          {data.sanction.level && (
            <div>
              <dt>Sanksi</dt>
              <dd>{data.sanction.level}</dd>
            </div>
          )}
          <div>
            <dt>Turnamen terdampak</dt>
            <dd>{data.tours.map((t) => t.name).join(", ") || "-"}</dd>
          </div>
          <div>
            <dt>Batas pengajuan</dt>
            <dd>{data.deadline ? shortDate(data.deadline) : "-"}</dd>
          </div>
        </dl>

        <label htmlFor="ta-ap-note">
          Keterangan banding <i>*</i>
        </label>
        <textarea
          id="ta-ap-note"
          rows={4}
          maxLength={maxNote}
          className={errors.keterangan ? "err" : ""}
          placeholder="Jelaskan alasan turnamen kamu seharusnya tidak dihentikan..."
          value={note}
          aria-invalid={Boolean(errors.keterangan)}
          onChange={(e) => {
            setNote(e.target.value);
            setErrors((x) => ({ ...x, keterangan: "" }));
          }}
        />
        <div className="cm-field-foot">
          {errors.keterangan ? (
            <span className="cm-err">{errors.keterangan}</span>
          ) : (
            <span />
          )}
          <em>
            {note.length}/{maxNote}
          </em>
        </div>

        <label>Bukti pendukung (opsional)</label>
        {files.length < maxFiles && (
          <button
            type="button"
            className="cm-ap-drop"
            onClick={() => inputRef.current?.click()}
          >
            <Icon name="image" size={20} />
            <span>
              Unggah gambar JPG/PNG, maks. {maxFiles} file, 2 MB per file
            </span>
          </button>
        )}
        {files.length > 0 && (
          <div className="ro-files cm-ap-files">
            {files.map((f, i) => (
              <span key={f.url} className="ro-thumb">
                <img
                  src={f.url}
                  alt={`Bukti ${i + 1}`}
                  className="ro-thumb-img"
                  title="Lihat foto"
                  onClick={() => setPreview(f.url)}
                />
                <button
                  type="button"
                  aria-label="Hapus bukti"
                  onClick={() => remove(i)}
                >
                  <Icon name="x" size={10} />
                </button>
              </span>
            ))}
          </div>
        )}
        <input
          ref={inputRef}
          type="file"
          accept="image/jpeg,image/png"
          multiple
          hidden
          onChange={pick}
        />
        {errors.bukti && <p className="cm-err block">{errors.bukti}</p>}

        <div className="cm-form-actions">
          <button type="button" className="cm-btn" onClick={onClose}>
            Batal
          </button>
          <button type="submit" className="cm-btn primary">
            Kirim Banding
          </button>
        </div>
      </form>

      {preview && <ProofPreview url={preview} onClose={() => setPreview("")} />}
    </div>
  );
}

export default TournamentAppealModal;
