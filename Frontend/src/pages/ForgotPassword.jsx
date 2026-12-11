import { useEffect, useRef, useState } from "react";
import { Link, useNavigate } from "react-router-dom";
import AuthShell from "../components/auth/AuthShell";
import FormField from "../components/auth/FormField";
import Icon from "../components/icon";
import {
  resetPassword,
  sendResetCode,
  verifyResetCode,
} from "../services/passwordResetApi";
import {
  PASSWORD_RULE,
  isStrongPassword,
  passwordProblem,
} from "../utils/passwordRule";

const CODE_LENGTH = 6;
const MAX_ATTEMPTS = 5; // kontrak: setelah 5 kali salah, kode hangus
const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;
const first = (v) => (Array.isArray(v) ? v[0] : v);
const emptyCode = () => Array(CODE_LENGTH).fill("");

// "dimas@gmail.com" -> "d***s@gmail.com"
const maskEmail = (email) => {
  const [name, domain] = String(email).trim().split("@");
  if (!domain) return email;
  const masked =
    name.length <= 2 ? `${name[0] ?? ""}***` : `${name[0]}***${name.at(-1)}`;
  return `${masked}@${domain}`;
};
// 45 -> "0:45"
const clock = (s) => `${Math.floor(s / 60)}:${String(s % 60).padStart(2, "0")}`;

// PB-16: Lupa password dengan kode OTP.
// Langkah: email -> verifikasi kode (6 kotak, otomatis) -> password baru -> popup berhasil -> Login
function ForgotPassword() {
  const navigate = useNavigate();
  const [step, setStep] = useState("email"); // email | kode | password
  const [email, setEmail] = useState("");
  const [busy, setBusy] = useState(false);
  const [message, setMessage] = useState("");
  const [emailError, setEmailError] = useState("");

  // Langkah kode
  const [code, setCode] = useState(emptyCode);
  const [codeError, setCodeError] = useState("");
  const [expired, setExpired] = useState(false);
  const [wrongCount, setWrongCount] = useState(0);
  const [resendIn, setResendIn] = useState(0);
  const [validMinutes, setValidMinutes] = useState(10);
  const [expiresAt, setExpiresAt] = useState(0);
  const boxes = useRef([]);
  const lastTried = useRef("");

  // Langkah password
  const [verifiedCode, setVerifiedCode] = useState("");
  const [pass, setPass] = useState({ password: "", confirm: "" });
  const [show, setShow] = useState({ password: false, confirm: false });
  const [passErrors, setPassErrors] = useState({});
  const [done, setDone] = useState(false);

  // Hitung mundur tombol Kirim ulang
  useEffect(() => {
    if (resendIn <= 0) return undefined;
    const t = setTimeout(() => setResendIn((n) => n - 1), 1000);
    return () => clearTimeout(t);
  }, [resendIn]);

  // Kode berlaku sesuai berlaku_menit: lewat waktunya -> tampilan kedaluwarsa
  useEffect(() => {
    if (step !== "kode" || !expiresAt || expired) return undefined;
    const t = setTimeout(
      () => setExpired(true),
      Math.max(0, expiresAt - Date.now()),
    );
    return () => clearTimeout(t);
  }, [step, expiresAt, expired]);

  // Fokus kotak pertama saat masuk langkah kode
  useEffect(() => {
    if (step === "kode") boxes.current[0]?.focus();
  }, [step]);

  const close = () => navigate("/login");

  // Kirim kode (juga untuk Kirim ulang)
  const send = async () => {
    if (busy) return;
    setBusy(true);
    setMessage("");
    setEmailError("");
    try {
      const res = await sendResetCode(email);
      setResendIn(res.resendIn);
      setValidMinutes(res.validMinutes);
      setExpiresAt(Date.now() + res.validMinutes * 60000);
      setCode(emptyCode());
      setCodeError("");
      setExpired(false);
      setWrongCount(0);
      lastTried.current = "";
      setStep("kode");
    } catch (err) {
      if (err.status === 429) {
        const wait = Number(err.data?.sisa_detik ?? 0);
        if (wait > 0) setResendIn(wait);
        setMessage(err.message || "Terlalu banyak percobaan. Tunggu sebentar.");
      } else if (err.status === 422) {
        setEmailError(first(err.fields?.email) || err.message);
      } else {
        setMessage(err.message || "Kode gagal dikirim. Coba lagi.");
      }
    } finally {
      setBusy(false);
    }
  };

  const submitEmail = (e) => {
    e.preventDefault();
    if (!emailPattern.test(email.trim())) {
      setEmailError("Format email tidak valid.");
      return;
    }
    send();
  };

  // Verifikasi otomatis begitu 6 digit terisi (sekali per kombinasi kode)
  const verify = async (value) => {
    if (busy || expired || value === lastTried.current) return;
    lastTried.current = value;
    setBusy(true);
    setCodeError("");
    setMessage("");
    try {
      await verifyResetCode(email, value);
      setVerifiedCode(value);
      setStep("password");
    } catch (err) {
      setCode(emptyCode());
      lastTried.current = "";
      if (err.status === 422) {
        const wrong = wrongCount + 1;
        setWrongCount(wrong);
        // sisa_percobaan / kode_hangus dari BE bila ada; selain itu dihitung di FE
        const left = Number(err.data?.sisa_percobaan ?? MAX_ATTEMPTS - wrong);
        const gone =
          err.data?.kode_hangus === true ||
          left <= 0 ||
          (expiresAt && Date.now() > expiresAt);
        if (gone) {
          setExpired(true);
        } else {
          setCodeError(`Kode salah. Sisa percobaan ${left} kali.`);
          setTimeout(() => boxes.current[0]?.focus(), 0);
        }
      } else {
        setMessage(err.message || "Kode gagal diverifikasi. Coba lagi.");
      }
    } finally {
      setBusy(false);
    }
  };

  const setDigits = (start, digits) => {
    const next = [...code];
    digits.forEach((d, i) => {
      if (start + i < CODE_LENGTH) next[start + i] = d;
    });
    setCode(next);
    setCodeError("");
    const nextIndex = Math.min(start + digits.length, CODE_LENGTH - 1);
    boxes.current[nextIndex]?.focus();
    const value = next.join("");
    if (value.length === CODE_LENGTH && !next.includes("")) verify(value);
  };

  const onBoxChange = (i, e) => {
    const digits = e.target.value.replace(/\D/g, "").split("");
    if (digits.length === 0) {
      const next = [...code];
      next[i] = "";
      setCode(next);
      return;
    }
    setDigits(i, digits.slice(-CODE_LENGTH));
  };

  const onBoxKey = (i, e) => {
    if (e.key === "Backspace" && !code[i] && i > 0) {
      const next = [...code];
      next[i - 1] = "";
      setCode(next);
      boxes.current[i - 1]?.focus();
    } else if (e.key === "ArrowLeft" && i > 0) {
      boxes.current[i - 1]?.focus();
    } else if (e.key === "ArrowRight" && i < CODE_LENGTH - 1) {
      boxes.current[i + 1]?.focus();
    }
  };

  const onPaste = (e) => {
    const digits = e.clipboardData.getData("text").replace(/\D/g, "").split("");
    if (!digits.length) return;
    e.preventDefault();
    setDigits(0, digits.slice(0, CODE_LENGTH));
  };

  const changeEmail = () => {
    setStep("email");
    setCode(emptyCode());
    setCodeError("");
    setExpired(false);
    setMessage("");
  };

  // Simpan password baru
  const submitPassword = async (e) => {
    e.preventDefault();
    if (busy) return;
    const check = {};
    if (!isStrongPassword(pass.password))
      check.password = passwordProblem(pass.password);
    if (pass.confirm !== pass.password) check.confirm = "Password tidak sama.";
    if (Object.keys(check).length) {
      setPassErrors(check);
      return;
    }
    setBusy(true);
    setPassErrors({});
    setMessage("");
    try {
      await resetPassword(email, verifiedCode, pass.password, pass.confirm);
      setDone(true);
    } catch (err) {
      const fieldMsg =
        first(err.fields?.password_baru) ||
        first(err.fields?.konfirmasi_password);
      if (err.status === 422 && fieldMsg) {
        setPassErrors({ password: fieldMsg });
      } else if (err.status === 422) {
        // Kode sudah kedaluwarsa / dipakai -> kembali ke langkah kode untuk kirim ulang
        setCode(emptyCode());
        setExpired(true);
        setStep("kode");
      } else {
        setMessage(err.message || "Password gagal diubah. Coba lagi.");
      }
    } finally {
      setBusy(false);
    }
  };

  const eye = (key) => (
    <button
      type="button"
      className="field-toggle"
      onClick={() => setShow((s) => ({ ...s, [key]: !s[key] }))}
      aria-label={show[key] ? "Sembunyikan password" : "Tampilkan password"}
    >
      <Icon name={show[key] ? "eye-off" : "eye"} size={16} />
    </button>
  );

  const confirmMismatch =
    pass.confirm !== "" && pass.confirm !== pass.password
      ? "Password tidak sama."
      : "";

  return (
    <AuthShell
      heading="Bersainglah di"
      highlight="Level Tertinggi."
      description="Bergabunglah dengan ribuan pemain dan tim yang bertanding di turnamen regional terverifikasi dengan sistem anti-cheat"
    >
      <div className="login-page">
        <button
          type="button"
          className="login-back"
          onClick={close}
          aria-label="Tutup"
        >
          <Icon name="x" size={20} />
        </button>
      </div>

      {step === "email" && (
        <>
          <h2 className="auth-title">Lupa Password?</h2>
          <p className="auth-subtitle fp-sub">
            Masukkan email akun kamu, kami akan mengirim kode verifikasi 6
            angka.
          </p>
          <form onSubmit={submitEmail} noValidate>
            <FormField
              label="Email"
              icon="mail"
              name="email"
              type="email"
              placeholder="Masukkan Email Anda"
              value={email}
              onChange={(e) => {
                setEmail(e.target.value);
                setEmailError("");
                setMessage("");
              }}
              error={emailError}
              autoComplete="email"
            />
            {message && <p className="auth-error">{message}</p>}
            <button
              type="submit"
              className="btn btn-primary btn-block auth-submit"
              disabled={busy}
            >
              {busy ? "Mengirim..." : "Kirim Kode"}
              {!busy && <Icon name="arrow-right" size={16} />}
            </button>
          </form>
          <p className="auth-switch fp-switch">
            Ingat password? <Link to="/login">Masuk</Link>
          </p>
        </>
      )}

      {step === "kode" && (
        <>
          <h2 className="auth-title">Verifikasi Kode</h2>
          <p className="auth-subtitle fp-sub">
            Jika email terdaftar, kode telah dikirim ke {maskEmail(email)}. Kode
            berlaku {validMinutes} menit.
          </p>

          <span className="fp-label">KODE VERIFIKASI</span>
          <div className="fp-otp" onPaste={onPaste}>
            {code.map((d, i) => (
              <input
                key={i}
                ref={(el) => (boxes.current[i] = el)}
                className={`fp-box ${codeError ? "err" : ""}`}
                value={d}
                inputMode="numeric"
                autoComplete={i === 0 ? "one-time-code" : "off"}
                maxLength={CODE_LENGTH}
                disabled={busy || expired}
                aria-label={`Digit ${i + 1}`}
                onChange={(e) => onBoxChange(i, e)}
                onKeyDown={(e) => onBoxKey(i, e)}
                onFocus={(e) => e.target.select()}
              />
            ))}
          </div>

          {codeError && <p className="fp-err">{codeError}</p>}
          {expired && (
            <p className="fp-expired">
              Kode sudah tidak berlaku karena kedaluwarsa atau sudah 5 kali
              salah. Silakan minta kode baru.
            </p>
          )}
          {message && <p className="auth-error">{message}</p>}

          <p className="fp-resend">
            {resendIn > 0 ? (
              <>
                Kirim ulang kode dalam <b>{clock(resendIn)}</b>
              </>
            ) : (
              <>
                Tidak menerima kode?{" "}
                <button type="button" disabled={busy} onClick={send}>
                  Kirim ulang
                </button>
              </>
            )}
          </p>

          <p className="auth-switch fp-switch">
            Salah email?{" "}
            <button type="button" className="fp-link" onClick={changeEmail}>
              Ubah email
            </button>
          </p>
        </>
      )}

      {step === "password" && (
        <>
          <h2 className="auth-title">Buat Password Baru</h2>
          <p className="auth-subtitle fp-sub">
            Kode terverifikasi. Buat password baru untuk akun kamu.
          </p>
          <form onSubmit={submitPassword} noValidate>
            <FormField
              label="Password Baru"
              icon="lock"
              name="password_baru"
              type={show.password ? "text" : "password"}
              placeholder="••••••••••••"
              value={pass.password}
              onChange={(e) => {
                setPass((p) => ({ ...p, password: e.target.value }));
                setPassErrors((x) => ({ ...x, password: "" }));
              }}
              error={
                passErrors.password ||
                (pass.password && !isStrongPassword(pass.password)
                  ? passwordProblem(pass.password)
                  : "")
              }
              autoComplete="new-password"
              right={eye("password")}
            />
            {!passErrors.password && !pass.password && (
              <p className="fp-hint">{PASSWORD_RULE}</p>
            )}

            <FormField
              label="Konfirmasi Password"
              icon="lock"
              name="konfirmasi_password"
              type={show.confirm ? "text" : "password"}
              placeholder="••••••••••••"
              value={pass.confirm}
              onChange={(e) => {
                setPass((p) => ({ ...p, confirm: e.target.value }));
                setPassErrors((x) => ({ ...x, confirm: "" }));
              }}
              error={passErrors.confirm || confirmMismatch}
              autoComplete="new-password"
              right={eye("confirm")}
            />

            {message && <p className="auth-error">{message}</p>}

            <button
              type="submit"
              className="btn btn-primary btn-block auth-submit"
              disabled={busy}
            >
              {busy ? "Menyimpan..." : "Simpan Password"}
              {!busy && <Icon name="arrow-right" size={16} />}
            </button>
          </form>
        </>
      )}

      {done && (
        <div className="fp-ov">
          <div className="fp-done" role="dialog" aria-modal="true">
            <span className="fp-done-ic">
              <Icon name="check" size={22} />
            </span>
            <h3>Password berhasil diubah</h3>
            <p>Silakan masuk menggunakan password baru kamu.</p>
            <button
              type="button"
              className="btn btn-primary btn-block"
              onClick={() => navigate("/login", { replace: true })}
            >
              Ke Halaman Login
            </button>
          </div>
        </div>
      )}
    </AuthShell>
  );
}

export default ForgotPassword;
