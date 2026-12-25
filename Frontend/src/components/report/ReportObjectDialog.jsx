import { useEffect, useRef, useState } from "react";
import Icon from "../icon";
import { REPORT_CATEGORIES, reportObject } from "../../services/reportApi";
import { ProofPreview } from "./ReportBits";
import "../../styles/report.css";

const MAX_NOTE = 500;
const MAX_FILES = 3;
const MAX_SIZE = 2 * 1024 * 1024;
const LABEL = { komunitas: "Komunitas", turnamen: "Turnamen", akun: "Akun" };

// PB-10: popup Laporkan Komunitas / Turnamen / Akun
// (kategori, keterangan wajib bila "Lainnya", maks 3 bukti JPG/PNG @2 MB).
// name: nama objek untuk subjudul ("MLBB Surabaya", "@rizky_pratama").
// onDone({ message, note }) saat berhasil; onFail(err) untuk error di luar validasi form.
function ReportObjectDialog({ kind, id, name, onDone, onFail, onClose }) {
  const categories = REPORT_CATEGORIES[kind] ?? [];
  const [category, setCategory] = useState("");
  const [note, setNote] = useState("");
  const [files, setFiles] = useState([]); // [{ file, url }]
  const [busy, setBusy] = useState(false);
  const [error, setError] = useState(""); // error bukti / umum
  const [noteError, setNoteError] = useState("");
  const [preview, setPreview] = useState(""); // URL foto yang sedang dilihat
  const inputRef = useRef(null);
  const other = category === "Lainnya";
  const noteMissing = other && note.trim() === "";
  const canSend = !busy && category && !noteMissing;

  // Bebaskan URL pratinjau hanya saat dialog ditutup
  const filesRef = useRef(files);
  filesRef.current = files;
  useEffect(
    () => () => filesRef.current.forEach((f) => URL.revokeObjectURL(f.url)),
    [],
  );

  const pick = (e) => {
    const list = Array.from(e.target.files ?? []);
    e.target.value = "";
    setError("");
    if (list.length > MAX_FILES - files.length) {
      setError("Bukti laporan maksimal 3 gambar.");
      return;
    }
    for (const f of list) {
      if (!["image/jpeg", "image/png"].includes(f.type)) {
        setError("Bukti laporan harus berformat JPG atau PNG.");
        return;
      }
      if (f.size > MAX_SIZE) {
        setError("Ukuran setiap bukti laporan maksimal 2 MB.");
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

  const submit = async () => {
    if (!canSend) return;
    setBusy(true);
    setError("");
    setNoteError("");
    try {
      const res = await reportObject(kind, id, {
        category,
        note,
        files: files.map((f) => f.file),
      });
      onDone(res);
    } catch (err) {
      if (err.status === 422) {
        const f = err.fields ?? {};
        const pickMsg = (v) => (Array.isArray(v) ? v[0] : v);
        if (f.keterangan) setNoteError(pickMsg(f.keterangan));
        const other422 =
          f.bukti ??
          f["bukti.0"] ??
          f["bukti.1"] ??
          f["bukti.2"] ??
          f.kategori_laporan;
        if (other422 || !f.keterangan)
          setError(pickMsg(other422) || err.message);
        setBusy(false);
        return;
      }
      onFail(err);
    }
  };

  const showNoteError =
    noteError || (noteMissing ? "Keterangan wajib diisi" : "");

  return (
    <div
      className="ro-ov"
      onMouseDown={(e) => e.target === e.currentTarget && !busy && onClose()}
    >
      <div
        className="ro-dialog"
        role="dialog"
        aria-modal="true"
        aria-labelledby="ro-title"
      >
        <div className="ro-body">
          <div className="ro-head">
            <h3 id="ro-title">Laporkan {LABEL[kind]}</h3>
            <button
              type="button"
              className="ro-x"
              aria-label="Tutup"
              disabled={busy}
              onClick={onClose}
            >
              <Icon name="x" size={18} />
            </button>
          </div>
          <p className="ro-sub">
            Pilih alasan kamu melaporkan {name || `${kind} ini`}.
          </p>

          <div className="ro-list" role="radiogroup">
            {categories.map((c) => (
              <label key={c} className={`ro-opt ${category === c ? "on" : ""}`}>
                <input
                  type="radio"
                  name="alasan-objek"
                  checked={category === c}
                  onChange={() => {
                    setCategory(c);
                    setNoteError("");
                  }}
                />
                <i aria-hidden="true" />
                <span>{c}</span>
              </label>
            ))}
          </div>

          <label className="ro-label" htmlFor="ro-note">
            {other ? (
              <>
                Keterangan <em>*</em>
              </>
            ) : (
              "Keterangan (opsional)"
            )}
          </label>
          <textarea
            id="ro-note"
            className={`ro-note ${showNoteError ? "err" : ""}`}
            value={note}
            maxLength={MAX_NOTE}
            placeholder="Jelaskan lebih lanjut..."
            onChange={(e) => {
              setNote(e.target.value);
              setNoteError("");
            }}
          />
          <div className="ro-note-foot">
            {showNoteError ? (
              <span className="ro-err">{showNoteError}</span>
            ) : (
              <i>Keterangan wajib diisi jika memilih Lainnya.</i>
            )}
            <span>
              {note.length}/{MAX_NOTE}
            </span>
          </div>

          <span className="ro-label">Bukti (opsional)</span>
          <div className="ro-files">
            {files.length < MAX_FILES && (
              <button
                type="button"
                className="ro-upload"
                disabled={busy}
                onClick={() => inputRef.current?.click()}
              >
                <Icon name="image" size={16} />
                <span>+ Upload</span>
              </button>
            )}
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
          <small className="ro-hint">
            Maks. 3 gambar JPG/PNG, 2 MB per gambar
          </small>
          <input
            ref={inputRef}
            type="file"
            accept="image/jpeg,image/png"
            multiple
            hidden
            onChange={pick}
          />

          {error && <p className="ro-err block">{error}</p>}
        </div>

        <div className="ro-foot">
          <button
            type="button"
            className="ro-btn ghost"
            disabled={busy}
            onClick={onClose}
          >
            Batal
          </button>
          <button
            type="button"
            className="ro-btn danger"
            disabled={!canSend}
            onClick={submit}
          >
            {busy ? "Mengirim..." : "Laporkan"}
          </button>
        </div>
      </div>
      {preview && <ProofPreview url={preview} onClose={() => setPreview("")} />}
    </div>
  );
}

export default ReportObjectDialog;
