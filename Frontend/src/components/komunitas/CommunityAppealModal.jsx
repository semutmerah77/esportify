import { useEffect, useRef, useState } from "react";
import Icon from "../icon";
import { ProofPreview } from "../report/ReportBits";
import { submitCommunityAppeal } from "../../services/komunitasApi";
import { shortDate } from "../../utils/shortDate";

const MAX_SIZE = 2 * 1024 * 1024;
const first = (v) => (Array.isArray(v) ? v[0] : v);

// PB-18 (R18.08): pop up Ajukan Banding Komunitas (Admin Komunitas yang tidak disuspend).
// onSent(res) setelah berhasil; onFail(message) bila server menolak (403/422 non-validasi).
function CommunityAppealModal({ stop, onClose, onSent, onFail }) {
  const maxNote = stop.maxNote || 1000;
  const maxFiles = stop.maxFiles || 3;
  const [note, setNote] = useState("");
  const [files, setFiles] = useState([]); // [{ file, url }]
  const [errors, setErrors] = useState({});
  const [busy, setBusy] = useState(false);
  const [preview, setPreview] = useState("");
  const inputRef = useRef(null);

  // Bebaskan URL pratinjau saat pop up ditutup
  const filesRef = useRef(files);
  filesRef.current = files;
  useEffect(
    () => () => filesRef.current.forEach((f) => URL.revokeObjectURL(f.url)),
    [],
  );

  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && !busy && !preview && onClose();
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [busy, preview, onClose]);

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

  const submit = async (e) => {
    e.preventDefault();
    if (busy) return;
    if (!note.trim()) {
      setErrors({ keterangan: "Keterangan banding wajib diisi." });
      return;
    }
    setBusy(true);
    setErrors({});
    try {
      const res = await submitCommunityAppeal(stop.id, {
        note,
        files: files.map((f) => f.file),
      });
      onSent(res);
    } catch (err) {
      setBusy(false);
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
      onFail(err.message || "Banding komunitas gagal dikirim.");
    }
  };

  return (
    <div
      className="cm-ov"
      onMouseDown={(e) => e.target === e.currentTarget && !busy && onClose()}
    >
      <form
        className="cm-dialog cm-form cm-ap"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cm-ap-title"
        onSubmit={submit}
        noValidate
      >
        <div className="cm-ap-head">
          <h3 id="cm-ap-title">Ajukan Banding Komunitas</h3>
          <button
            type="button"
            className="cm-ap-x"
            aria-label="Tutup"
            disabled={busy}
            onClick={onClose}
          >
            <Icon name="x" size={18} />
          </button>
        </div>

        <dl className="cm-ap-info">
          <div>
            <dt>Komunitas</dt>
            <dd>{stop.name}</dd>
          </div>
          <div>
            <dt>Alasan penghentian</dt>
            <dd>{stop.reason || "-"}</dd>
          </div>
          <div>
            <dt>Tanggal dihentikan</dt>
            <dd>{stop.stoppedAt ? shortDate(stop.stoppedAt) : "-"}</dd>
          </div>
        </dl>

        <label htmlFor="cm-ap-note">
          Keterangan banding <i>*</i>
        </label>
        <textarea
          id="cm-ap-note"
          rows={4}
          maxLength={maxNote}
          className={errors.keterangan ? "err" : ""}
          placeholder="Jelaskan alasan komunitas ini seharusnya dipulihkan..."
          value={note}
          disabled={busy}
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
            disabled={busy}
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
                  disabled={busy}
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
          <button
            type="button"
            className="cm-btn"
            disabled={busy}
            onClick={onClose}
          >
            Batal
          </button>
          <button type="submit" className="cm-btn primary" disabled={busy}>
            {busy ? "Mengirim..." : "Kirim Banding"}
          </button>
        </div>
      </form>

      {preview && <ProofPreview url={preview} onClose={() => setPreview("")} />}
    </div>
  );
}

export default CommunityAppealModal;
