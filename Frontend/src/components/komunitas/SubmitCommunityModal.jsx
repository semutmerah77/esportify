import { useEffect, useState } from "react";
import Icon from "../icon";
import { submitCommunity } from "../../services/komunitasApi";

const NAME_MAX = 100;
const PURPOSE_MAX = 500;

// Form "Buat komunitas" dan "Ajukan ulang" (R11.06: ajukan ulang = pengajuan BARU).
// Form hanya nama + tujuan, tanpa pilihan game (R11.02).
function SubmitCommunityModal({ resubmit = null, onClose, onSubmitted }) {
  const [name, setName] = useState(resubmit?.name ?? "");
  const [purpose, setPurpose] = useState(resubmit?.purpose ?? "");
  const [agree, setAgree] = useState(false);
  const [busy, setBusy] = useState(false);
  const [errors, setErrors] = useState({});

  useEffect(() => {
    const onKey = (e) => e.key === "Escape" && !busy && onClose();
    window.addEventListener("keydown", onKey);
    return () => window.removeEventListener("keydown", onKey);
  }, [busy, onClose]);

  const ready =
    name.trim() !== "" &&
    purpose.trim() !== "" &&
    (!resubmit || resubmit.canResubmit);

  const submit = async (e) => {
    e.preventDefault();
    if (!ready || busy) return;
    if (!agree) {
      setErrors({ agree: "Kamu wajib menyetujui Aturan Esportify." });
      return;
    }
    setBusy(true);
    setErrors({});
    try {
      const res = await submitCommunity({ name, purpose, agree });
      onSubmitted(res);
    } catch (err) {
      setErrors(
        err.errors ?? { form: err.message || "Pengajuan gagal dikirim." },
      );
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
            Saya menyetujui <span className="cm-link">Aturan Esportify</span>{" "}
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
            {isResubmit ? "Ajukan ulang" : "Ajukan Komunitas"}
          </button>
        </div>
      </form>
    </div>
  );
}

export default SubmitCommunityModal;
