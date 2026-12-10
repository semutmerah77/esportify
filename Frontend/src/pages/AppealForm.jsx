import { useEffect, useRef, useState } from "react";
import { Navigate, useLocation, useNavigate } from "react-router-dom";
import AuthShell from "../components/auth/AuthShell";
import Icon from "../components/icon";
import { submitAppeal } from "../services/appealApi";
import { ProofPreview } from "../components/report/ReportBits";
import {
  clearAppealToken,
  getAppealToken,
  readSuspendInfo,
  saveSuspendInfo,
} from "../services/suspendStore";
import { shortDate } from "../utils/shortDate";
import "../styles/report.css";

const MAX_NAME = 100;
const MAX_NOTE = 1000;
const MAX_FILES = 3;
const MAX_SIZE = 2 * 1024 * 1024;
const first = (v) => (Array.isArray(v) ? v[0] : v);

// PB-14 (F3-US49, R18.01–R18.02): form Ajukan Banding dari halaman informasi suspend.
// Dikirim dengan token_banding (hanya di memori). Setelah berhasil -> kembali ke halaman
// informasi suspend dengan popup "Banding terkirim".
function AppealForm() {
  const navigate = useNavigate();
  const location = useLocation();
  const info = location.state?.suspend ?? readSuspendInfo();
  const token = getAppealToken();

  const [name, setName] = useState("");
  const [note, setNote] = useState("");
  const [files, setFiles] = useState([]); // [{ file, url }]
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState("");
  const [expired, setExpired] = useState(!token);
  const [busy, setBusy] = useState(false);
  const [preview, setPreview] = useState(""); // URL foto yang sedang dilihat
  const inputRef = useRef(null);

  // Bebaskan URL pratinjau hanya saat halaman ditutup
  const filesRef = useRef(files);
  filesRef.current = files;
  useEffect(
    () => () => filesRef.current.forEach((f) => URL.revokeObjectURL(f.url)),
    [],
  );

  // Tanpa info suspend atau banding tidak diizinkan: kembali ke halaman yang sesuai
  if (!info) return <Navigate to="/login" replace />;
  if (info.banding || info.boleh_banding !== true) {
    return <Navigate to="/akun-disuspend" replace state={{ suspend: info }} />;
  }

  const forever = info.selamanya === true || !info.tanggal_berakhir;
  const back = () =>
    navigate("/akun-disuspend", { replace: true, state: { suspend: info } });

  const pick = (e) => {
    const list = Array.from(e.target.files ?? []);
    e.target.value = "";
    setErrors((x) => ({ ...x, bukti: "" }));
    if (list.length > MAX_FILES - files.length) {
      setErrors((x) => ({ ...x, bukti: "Bukti banding maksimal 3 gambar." }));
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
    if (busy || expired) return;

    const check = {};
    if (!name.trim()) check.nama_lengkap = "Nama lengkap wajib diisi.";
    if (!note.trim()) check.keterangan = "Keterangan banding wajib diisi.";
    if (Object.keys(check).length) {
      setErrors(check);
      return;
    }

    setBusy(true);
    setErrors({});
    setMessage("");
    try {
      const res = await submitAppeal(info.id_riwayat_sanksi, token, {
        name,
        note,
        files: files.map((f) => f.file),
      });
      clearAppealToken(); // token banding sekali pakai
      const next = res.info
        ? saveSuspendInfo(info.message, res.info)
        : { ...info, boleh_banding: false };
      navigate("/akun-disuspend", {
        replace: true,
        state: { suspend: next, sent: true },
      });
    } catch (err) {
      setBusy(false);
      if (err.status === 401) {
        // Token banding kedaluwarsa / sudah dipakai
        clearAppealToken();
        setExpired(true);
        return;
      }
      if (err.status === 422 && Object.keys(err.fields ?? {}).length) {
        const f = err.fields;
        setErrors({
          nama_lengkap: first(f.nama_lengkap) ?? "",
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
      setMessage(err.message || "Banding gagal dikirim. Coba lagi.");
    }
  };

  return (
    <AuthShell
      heading="Bersainglah di"
      highlight="Level Tertinggi."
      description="Bergabunglah dengan ribuan pemain dan tim yang bertanding di turnamen regional terverifikasi dengan sistem anti-cheat"
    >
      <form className="ap" onSubmit={submit} noValidate>
        <h2 className="sp-title ap-title">Ajukan Banding</h2>
        <p className="ap-sub">
          Banding hanya dapat diajukan satu kali untuk setiap sanksi.
        </p>

        <dl className="ap-summary">
          <div>
            <dt>Tingkat sanksi</dt>
            <dd>
              <span className="sp-chip red">{info.tingkat_sanksi ?? "-"}</span>
            </dd>
          </div>
          <div>
            <dt>Alasan</dt>
            <dd>
              <span className="sp-chip">{info.alasan || "-"}</span>
            </dd>
          </div>
          <div>
            <dt>Mulai</dt>
            <dd>{info.tanggal_mulai ? shortDate(info.tanggal_mulai) : "-"}</dd>
          </div>
          <div>
            <dt>Berakhir</dt>
            <dd>{forever ? "Permanen" : shortDate(info.tanggal_berakhir)}</dd>
          </div>
        </dl>

        {expired && (
          <p className="auth-error">
            Sesi pengajuan banding sudah berakhir. Kembali ke login, lalu login
            ulang untuk mengajukan banding.
          </p>
        )}

        <label className="ap-label" htmlFor="ap-name">
          Nama lengkap <em>*</em>
        </label>
        <input
          id="ap-name"
          className={`ap-input ${errors.nama_lengkap ? "err" : ""}`}
          type="text"
          value={name}
          maxLength={MAX_NAME}
          placeholder="Masukkan nama lengkap"
          disabled={busy || expired}
          onChange={(e) => {
            setName(e.target.value);
            setErrors((x) => ({ ...x, nama_lengkap: "" }));
          }}
        />
        {errors.nama_lengkap && <p className="ap-err">{errors.nama_lengkap}</p>}

        <label className="ap-label" htmlFor="ap-note">
          Keterangan banding <em>*</em>
        </label>
        <textarea
          id="ap-note"
          className={`ap-input ap-note ${errors.keterangan ? "err" : ""}`}
          value={note}
          maxLength={MAX_NOTE}
          placeholder="Jelaskan mengapa sanksi ini perlu ditinjau kembali..."
          disabled={busy || expired}
          onChange={(e) => {
            setNote(e.target.value);
            setErrors((x) => ({ ...x, keterangan: "" }));
          }}
        />
        <div className="ap-note-foot">
          <span className="ap-err">{errors.keterangan}</span>
          <small>
            {note.length}/{MAX_NOTE.toLocaleString("id-ID")}
          </small>
        </div>

        <span className="ap-label">Bukti pendukung (opsional)</span>
        <div className="ro-files">
          {files.length < MAX_FILES && (
            <button
              type="button"
              className="ro-upload"
              disabled={busy || expired}
              onClick={() => inputRef.current?.click()}
              aria-label="Unggah bukti"
            >
              <Icon name="image" size={18} />
              <span>+</span>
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
        {errors.bukti && <p className="ap-err">{errors.bukti}</p>}

        {message && <p className="auth-error">{message}</p>}

        <div className="ap-actions">
          <button
            type="button"
            className="sp-btn"
            disabled={busy}
            onClick={back}
          >
            Batal
          </button>
          <button
            type="submit"
            className="sp-btn primary"
            disabled={busy || expired}
          >
            {busy ? "Mengirim..." : "Kirim Banding"}
          </button>
        </div>
      </form>
      {preview && <ProofPreview url={preview} onClose={() => setPreview("")} />}
    </AuthShell>
  );
}

export default AppealForm;
