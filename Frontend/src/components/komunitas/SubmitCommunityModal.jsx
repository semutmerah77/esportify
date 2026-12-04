import { useCallback, useEffect, useState } from "react";
import Icon from "../icon";
import TermsModal from "../auth/TermsModal";
import { submitCommunity } from "../../services/komunitasApi";

const NAME_MAX = 100;
const PURPOSE_MAX = 500;
export const PENDING_LIMIT = 3;
export const LIMIT_MESSAGE =
  "Kamu sudah memiliki 3 pengajuan yang menunggu peninjauan. Tunggu hasilnya sebelum mengajukan lagi.";

// Form "Buat komunitas" dan "Ajukan ulang" (R11.06: ajukan ulang = pengajuan BARU).
// Nama + tujuan + persetujuan S&K wajib (R11.02). Maks 3 pengajuan Menunggu (R11.08).
function SubmitCommunityModal({
  resubmit = null,
  limitReached = false,
  onClose,
  onSubmitted,
}) {
  const [name, setName] = useState(resubmit?.name ?? "");
  const [purpose, setPurpose] = useState(resubmit?.purpose ?? "");
  const [agree, setAgree] = useState(false);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState({});
  const [showTerms, setShowTerms] = useState(false);
  const closeTerms = useCallback(() => setShowTerms(false), []);

  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && !busy && !showTerms && onClose();
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [busy, showTerms, onClose]);

  const ready =
    name.trim() !== "" &&
    purpose.trim() !== "" &&
    agree &&
    !limitReached &&
    (!resubmit || resubmit.canResubmit);

  const submit = async (e) => {
    e.preventDefault();
    if (!ready || busy) return;
    setBusy(true);
    setErrors({});
    try {
      const res = await submitCommunity({ name, purpose, agree });
      onSubmitted(res);
    } catch (err) {
      const fe = err.errors ?? {};
      setErrors({
        ...fe,
        agree: fe.agree ?? fe.setuju_ketentuan,
        form:
          fe.form ??
          (err.errors ? "" : err.message || "Pengajuan gagal dikirim."),
      });
      setBusy(false);
    }
  };

  const isResubmit = Boolean(resubmit);

  return (
    <div
      className="cm-ov"
      onMouseDown={(e) => e.target === e.currentTarget && !busy && onClose()}
    >
      <form
        className="cm-dialog cm-form"
        role="dialog"
        aria-modal="true"
        aria-labelledby="cm-form-title"
        onSubmit={submit}
        noValidate
      >
        <h3 id="cm-form-title">
          {isResubmit ? "Ajukan ulang komunitas" : "Buat komunitas"}
        </h3>
        <p className="cm-form-sub">
          {isResubmit
            ? "Perbaiki pengajuanmu sesuai alasan dari admin, lalu ajukan lagi."
            : "Komunitas akan ditinjau admin sebelum aktif."}
        </p>

        {limitReached && (
          <div className="cm-reason">
            <b>
              <Icon name="info" size={14} /> Batas pengajuan tercapai
            </b>
            <p>{LIMIT_MESSAGE}</p>
          </div>
        )}

        {isResubmit && resubmit.reason && (
          <div className="cm-reason">
            <b>
              <Icon name="info" size={14} /> Alasan penolakan
            </b>
            <p>{resubmit.reason}</p>
          </div>
        )}

        <label htmlFor="cm-name">
          Nama komunitas <i>*</i>
        </label>
        <input
          id="cm-name"
          type="text"
          autoFocus
          maxLength={NAME_MAX}
          placeholder="Contoh: MLBB Jawa Timur"
          value={name}
          onChange={(e) => setName(e.target.value)}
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

        <label htmlFor="cm-purpose">
          Tujuan komunitas <i>*</i>
        </label>
        <textarea
          id="cm-purpose"
          rows={4}
          maxLength={PURPOSE_MAX}
          placeholder="Ceritakan tujuan komunitas ini, misalnya untuk mabar, cari tim, atau info turnamen."
          value={purpose}
          onChange={(e) => setPurpose(e.target.value)}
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
              setErrors((prev) => ({ ...prev, agree: undefined }));
            }}
          />
          <span>
            Saya menyetujui{" "}
            <button
              type="button"
              className="cm-link cm-link-btn"
              onClick={() => setShowTerms(true)}
            >
              Syarat dan Ketentuan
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
            {busy
              ? "Mengirim..."
              : isResubmit
                ? "Ajukan ulang"
                : "Ajukan Komunitas"}
          </button>
        </div>
      </form>

      {showTerms && <TermsModal onClose={closeTerms} />}
    </div>
  );
}

export default SubmitCommunityModal;
