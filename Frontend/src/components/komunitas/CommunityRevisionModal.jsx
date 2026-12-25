import { useCallback, useEffect, useState } from "react";
import Icon from "../icon";
import TermsModal from "../auth/TermsModal";
import {
  getRevisionForm,
  isAbort,
  resubmitRevision,
} from "../../services/komunitasApi";
import { shortDate } from "../../utils/shortDate";

const NAME_MAX = 100;
const PURPOSE_MAX = 500;

// Tanggal BE "YYYY-MM-DD HH:mm:ss" (WIB) atau ISO -> waktu
const toTime = (v) => {
  if (!v) return NaN;
  const s = String(v);
  const iso = /[zZ]|[+-]\d\d:?\d\d$/.test(s)
    ? s
    : `${s.replace(" ", "T")}+07:00`;
  return new Date(iso).getTime();
};

// Sisa waktu revisi: "sisa 11 hari" / "sisa 3 jam" / "sisa 4 menit"
export function remainingText(deadline) {
  const ms = toTime(deadline) - Date.now();
  if (Number.isNaN(ms)) return "";
  if (ms <= 0) return "waktu habis";
  const min = Math.ceil(ms / 60000);
  if (min < 60) return `sisa ${min} menit`;
  const hours = Math.ceil(min / 60);
  if (hours < 24) return `sisa ${hours} jam`;
  return `sisa ${Math.ceil(hours / 24)} hari`;
}

// PB-17 (R11.10): form revisi pengajuan berstatus Perlu Revisi.
// onDone(item) setelah terkirim; onExpired(message) bila batas revisi terlewati (otomatis Ditolak).
function CommunityRevisionModal({
  submission,
  onClose,
  onDone,
  onExpired,
  onFail,
}) {
  const [form, setForm] = useState(null); // data form dari BE
  const [name, setName] = useState("");
  const [purpose, setPurpose] = useState("");
  const [agree, setAgree] = useState(false);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState({});
  const [showTerms, setShowTerms] = useState(false);
  const closeTerms = useCallback(() => setShowTerms(false), []);

  // Ambil data form revisi (alasan & batas terbaru dari BE)
  useEffect(() => {
    const ctrl = new AbortController();
    getRevisionForm(submission.id, { signal: ctrl.signal })
      .then((d) => {
        setForm(d);
        setName(d.name || submission.name);
        setPurpose(d.purpose || submission.purpose);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        if (err.status === 422 && /batas waktu revisi/i.test(err.message || ""))
          onExpired(err.message);
        else onFail(err.message || "Form revisi gagal dimuat.");
      });
    return () => ctrl.abort();
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [submission.id]);

  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && !busy && !showTerms && onClose();
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [busy, showTerms, onClose]);

  const ready = form && name.trim() !== "" && purpose.trim() !== "" && agree;

  const submit = async (e) => {
    e.preventDefault();
    if (!ready || busy) return;
    setBusy(true);
    setErrors({});
    try {
      const res = await resubmitRevision(submission.id, {
        name,
        purpose,
        agree,
      });
      onDone(res);
    } catch (err) {
      if (err.status === 422 && /batas waktu revisi/i.test(err.message || "")) {
        onExpired(err.message);
        return;
      }
      const fe = err.errors ?? {};
      setErrors({
        ...fe,
        form:
          fe.form && !fe.name && !fe.purpose && !fe.agree
            ? fe.form
            : err.errors
              ? ""
              : err.message || "Revisi gagal dikirim.",
      });
      setBusy(false);
    }
  };

  const deadline = form?.revisionDeadline || submission.revisionDeadline;
  const reason = form?.revisionReason || submission.revisionReason;

  return (
    <div
      className="cm-ov"
      onMouseDown={(e) => e.target === e.currentTarget && !busy && onClose()}
    >
      <form
        className="cm-dialog cm-form"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cm-rv-title"
        onSubmit={submit}
        noValidate
      >
        <h3 id="cm-rv-title">Revisi pengajuan komunitas</h3>
        <p className="cm-form-sub">
          Perbaiki pengajuanmu sesuai alasan revisi dari admin, lalu kirim
          ulang.
        </p>

        <div className="cm-rv-box">
          <b>
            <Icon name="info" size={15} /> Alasan perlu revisi
          </b>
          {form || reason ? (
            <p>{reason || "-"}</p>
          ) : (
            <i className="cm-skel line" aria-hidden="true" />
          )}
          {deadline && (
            <small>
              Batas revisi: <strong>{shortDate(deadline)}</strong> (
              {remainingText(deadline)}). Jika tidak dikirim ulang, pengajuan
              otomatis ditolak.
            </small>
          )}
        </div>

        <label htmlFor="cm-rv-name">
          Nama komunitas <i>*</i>
        </label>
        <input
          id="cm-rv-name"
          type="text"
          maxLength={NAME_MAX}
          value={name}
          disabled={!form}
          onChange={(e) => {
            setName(e.target.value);
            setErrors((x) => ({ ...x, name: undefined }));
          }}
          aria-invalid={Boolean(errors.name)}
        />
        <div className="cm-field-foot">
          {errors.name ? (
            <span className="cm-err">{errors.name}</span>
          ) : (
            <span />
          )}
          <em>
            {name.length}/{NAME_MAX}
          </em>
        </div>

        <label htmlFor="cm-rv-purpose">
          Tujuan komunitas <i>*</i>
        </label>
        <textarea
          id="cm-rv-purpose"
          rows={4}
          maxLength={PURPOSE_MAX}
          value={purpose}
          disabled={!form}
          onChange={(e) => {
            setPurpose(e.target.value);
            setErrors((x) => ({ ...x, purpose: undefined }));
          }}
          aria-invalid={Boolean(errors.purpose)}
        />
        <div className="cm-field-foot">
          {errors.purpose ? (
            <span className="cm-err">{errors.purpose}</span>
          ) : (
            <span />
          )}
          <em>
            {purpose.length}/{PURPOSE_MAX}
          </em>
        </div>

        <label className="cm-agree">
          <input
            type="checkbox"
            checked={agree}
            onChange={(e) => {
              setAgree(e.target.checked);
              setErrors((x) => ({ ...x, agree: undefined }));
            }}
          />
          <span>
            Saya menyetujui{" "}
            <button
              type="button"
              className="cm-link cm-link-btn"
              onClick={() => setShowTerms(true)}
            >
              Aturan Esportify
            </button>{" "}
            dan memastikan komunitas ini tidak melanggarnya.
          </span>
        </label>
        {errors.agree && <p className="cm-err block">{errors.agree}</p>}
        {errors.form && <p className="cm-err block">{errors.form}</p>}

        <div className="cm-form-actions">
          <button
            type="button"
            className="cm-btn"
            onClick={onClose}
            disabled={busy}
          >
            Batal
          </button>
          <button
            type="submit"
            className="cm-btn primary"
            disabled={!ready || busy}
          >
            {busy ? "Mengirim..." : "Kirim ulang revisi"}
          </button>
        </div>
      </form>

      {showTerms && <TermsModal onClose={closeTerms} />}
    </div>
  );
}

export default CommunityRevisionModal;
