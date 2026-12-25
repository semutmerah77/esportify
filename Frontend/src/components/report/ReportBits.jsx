import Icon from "../icon";
import Avatar from "../user/Avatar";
import CommunityLogo from "../komunitas/CommunityLogo";

// Ikon kecil yang belum ada di components/icon
const svg = {
  fill: "none",
  stroke: "currentColor",
  strokeWidth: 2,
  strokeLinecap: "round",
  strokeLinejoin: "round",
  "aria-hidden": true,
};
export const FlagIcon = ({ size = 13 }) => (
  <svg {...svg} width={size} height={size} viewBox="0 0 24 24">
    <path d="M4 22V4" />
    <path d="M4 4h13l-2 4 2 4H4" />
  </svg>
);
export const GavelIcon = ({ size = 18 }) => (
  <svg {...svg} width={size} height={size} viewBox="0 0 24 24">
    <path d="m14 13-8.5 8.5a2.1 2.1 0 0 1-3-3L11 10" />
    <path d="m16 16 6-6" />
    <path d="m8 8 6-6" />
    <path d="m9 7 8 8" />
    <path d="m21 11-8-8" />
  </svg>
);

export const LEVEL_CLASS = {
  Peringatan: "warn",
  "Suspend 7 Hari": "s7",
  "Suspend 30 Hari": "s30",
  "Suspend Selamanya": "perm",
};

export const TOUR_STATUS = {
  pendaftaran: "Pendaftaran",
  berlangsung: "Berlangsung",
  selesai: "Selesai",
  dibatalkan: "Dibatalkan",
  dihentikan: "Dihentikan",
};

// Logo / avatar objek laporan: komunitas = logo, turnamen = ikon piala, akun = avatar
export function ObjectAvatar({ jenis, object, size = 32 }) {
  if (jenis === "komunitas") {
    return (
      <CommunityLogo
        community={{ id: object.id, name: object.name, logo: object.logo }}
        size={size}
      />
    );
  }
  if (jenis === "akun") {
    return <Avatar src={object.avatar} name={object.username} size={size} />;
  }
  return (
    <span className="lp-trophy" style={{ width: size, height: size }}>
      <Icon name="trophy" size={Math.round(size * 0.45)} />
    </span>
  );
}

export function TourStatus({ status }) {
  const key = String(status || "").toLowerCase();
  return (
    <span className={`lp-tstat ${key}`}>{TOUR_STATUS[key] ?? status}</span>
  );
}

// Popup hasil (berhasil / ditolak / gagal) dengan tombol penuh
export function ResultDialog({
  tone = "success",
  title,
  text,
  chips = [],
  button = "Kembali ke Daftar Laporan",
  onClose,
}) {
  return (
    <div
      className="lp-ov"
      onMouseDown={(e) => e.target === e.currentTarget && onClose()}
    >
      <div className="lp-result" role="dialog" aria-modal="true">
        <span className={`lp-result-ic ${tone}`}>
          <Icon
            name={
              tone === "success" ? "check" : tone === "error" ? "alert" : "info"
            }
            size={22}
          />
        </span>
        <h3>{title}</h3>
        {text && <p>{text}</p>}
        {chips.length > 0 && (
          <div className="lp-result-chips">
            {chips.map((c, i) => (
              <span key={c.label} className="lp-result-chip-wrap">
                {i > 0 && <i aria-hidden="true">•</i>}
                <span className={`lp-chip ${c.cls ?? ""}`}>{c.label}</span>
              </span>
            ))}
          </div>
        )}
        <button type="button" className="lp-btn primary wide" onClick={onClose}>
          {button}
        </button>
      </div>
    </div>
  );
}

// Pratinjau bukti laporan
export function ProofPreview({ url, onClose }) {
  return (
    <div
      className="lp-ov"
      onMouseDown={(e) => e.target === e.currentTarget && onClose()}
    >
      <div className="lp-preview" role="dialog" aria-modal="true">
        <div className="lp-preview-head">
          <b>Bukti laporan</b>
          <a href={url} target="_blank" rel="noreferrer">
            Buka di tab baru
          </a>
          <button
            type="button"
            className="lp-x"
            aria-label="Tutup"
            onClick={onClose}
          >
            <Icon name="x" size={16} />
          </button>
        </div>
        <img src={url} alt="Bukti laporan" />
      </div>
    </div>
  );
}
