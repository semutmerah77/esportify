import { useState } from "react";
import Icon from "../icon";
import { isStrongPassword, passwordProblem } from "../../utils/passwordRule";

const emailPattern = /^[^\s@]+@[^\s@]+\.[^\s@]+$/;

const fieldMap = { password_confirmation: "confirmPassword" };

const ROLE_OPTIONS = [
  { value: "admin", label: "Admin" },
  { value: "player", label: "Player" },
];

function AddUserModal({ onSubmit, onClose }) {
  const [form, setForm] = useState({
    username: "",
    email: "",
    password: "",
    confirmPassword: "",
    role: "",
  });
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState("");
  const [loading, setLoading] = useState(false);

  const passwordValid = isStrongPassword(form.password);
  const confirmFilled = form.confirmPassword.length > 0;
  const passwordMatch = confirmFilled && form.password === form.confirmPassword;

  const handleChange = (e) => {
    const { name, value } = e.target;
    setForm((prev) => ({ ...prev, [name]: value }));
    setErrors((prev) => ({ ...prev, [name]: "" }));
    setMessage("");
  };

  const validate = () => {
    const result = {};
    const username = form.username.trim();
    if (username.length < 3) result.username = "Username minimal 3 karakter.";
    else if (username.length > 50)
      result.username = "Username maksimal 50 karakter.";
    if (!emailPattern.test(form.email))
      result.email = "Format email tidak valid.";
    else if (form.email.length > 255)
      result.email = "Email maksimal 255 karakter.";
    if (!passwordValid) result.password = passwordProblem(form.password);
    if (!passwordMatch)
      result.confirmPassword = "Konfirmasi password tidak sama.";
    if (!form.role) result.role = "Role wajib dipilih.";
    return result;
  };

  const handleSubmit = async (e) => {
    e.preventDefault();
    if (loading) return;

    const result = validate();
    if (Object.keys(result).length > 0) {
      setErrors(result);
      return;
    }

    setLoading(true);
    try {
      await onSubmit({ ...form, username: form.username.trim() });
      onClose();
    } catch (err) {
      const fieldErrors = {};
      Object.entries(err.fields || {}).forEach(([key, value]) => {
        fieldErrors[fieldMap[key] || key] = Array.isArray(value)
          ? value[0]
          : value;
      });
      setErrors(fieldErrors);
      setMessage(
        Object.keys(fieldErrors).length > 0
          ? "Periksa kembali data yang kamu isi."
          : err.message || "Gagal menambah user.",
      );
    } finally {
      setLoading(false);
    }
  };

  const passwordError =
    errors.password ||
    (form.password && !passwordValid ? passwordProblem(form.password) : "");

  const field = ({
    name,
    label,
    type = "text",
    placeholder = "",
    maxLength,
    error,
    hint,
    below,
  }) => (
    <div className="admin-form-field">
      <label htmlFor={`add-${name}`}>{label}</label>
      <input
        id={`add-${name}`}
        name={name}
        type={type}
        placeholder={placeholder}
        value={form[name]}
        maxLength={maxLength}
        onChange={handleChange}
        className={error ? "has-error" : ""}
        autoComplete={type === "password" ? "new-password" : "off"}
      />
      {hint && !error && <p className="admin-hint">{hint}</p>}
      {error && <p className="admin-form-error">{error}</p>}
      {below}
    </div>
  );

  return (
    <div className="admin-modal-backdrop" onMouseDown={onClose}>
      <div
        className="admin-modal"
        role="dialog"
        aria-modal="true"
        aria-labelledby="add-user-title"
        onMouseDown={(e) => e.stopPropagation()}
      >
        <div className="admin-modal-head">
          <h2 id="add-user-title">Tambah User</h2>
          <button
            className="admin-modal-close"
            onClick={onClose}
            aria-label="Tutup"
          >
            <Icon name="x" size={20} />
          </button>
        </div>

        <form onSubmit={handleSubmit} noValidate>
          {field({
            name: "username",
            label: "Username",
            placeholder: "Masukkan Username",
            maxLength: 50,
            error: errors.username,
          })}
          {field({
            name: "email",
            label: "Email",
            type: "email",
            placeholder: "Masukkan Email",
            maxLength: 255,
            error: errors.email,
          })}
          {field({
            name: "password",
            label: "Password",
            type: "password",
            placeholder: "••••••••",
            error: passwordError,
            hint: "Min. 8, A-Z, 0-9 & simbol",
          })}
          {field({
            name: "confirmPassword",
            label: "Konfirmasi Password",
            type: "password",
            placeholder: "••••••••",
            error: errors.confirmPassword,
            below:
              confirmFilled && !errors.confirmPassword ? (
                <p
                  className={passwordMatch ? "admin-hint" : "admin-form-error"}
                >
                  {passwordMatch ? "Password sesuai" : "Password belum sama"}
                </p>
              ) : null,
          })}

          <div className="admin-form-field">
            <label htmlFor="add-role">Role</label>
            <select
              id="add-role"
              name="role"
              value={form.role}
              onChange={handleChange}
              className={errors.role ? "has-error" : ""}
            >
              <option value="">Pilih role</option>
              {ROLE_OPTIONS.map((r) => (
                <option key={r.value} value={r.value}>
                  {r.label}
                </option>
              ))}
            </select>
            {errors.role && <p className="admin-form-error">{errors.role}</p>}
          </div>

          {message && <p className="admin-form-error">{message}</p>}

          <div className="admin-modal-actions">
            <button
              type="button"
              className="admin-cancel-btn"
              onClick={onClose}
            >
              Batal
            </button>
            <button type="submit" className="admin-save-btn" disabled={loading}>
              {loading ? "Menyimpan..." : "Tambah User"}
            </button>
          </div>
        </form>
      </div>
    </div>
  );
}

export default AddUserModal;
