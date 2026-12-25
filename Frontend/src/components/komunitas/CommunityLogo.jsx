import { useEffect, useState } from "react";

const TONES = [
  { bg: "#16233f", fg: "#5b9bff", bd: "#2a3f6b" },
  { bg: "#2b1a24", fg: "#f0627a", bd: "#5a2a3a" },
  { bg: "#12302b", fg: "#34d6a3", bd: "#1f5b4d" },
  { bg: "#2e2214", fg: "#f2a93b", bd: "#5e4420" },
  { bg: "#2a1a4a", fg: "#c084fc", bd: "#4c2f86" },
  { bg: "#10303a", fg: "#2dd4e0", bd: "#1d5966" },
];

export function communityInitials(name) {
  const words = String(name ?? "")
    .trim()
    .split(/\s+/)
    .filter(Boolean);
  if (words.length === 0) return "?";
  if (words.length === 1) return words[0].slice(0, 3).toUpperCase();
  return words
    .slice(0, 3)
    .map((w) => w[0])
    .join("")
    .toUpperCase();
}

export const communityTone = (id) =>
  TONES[Math.abs(Number(id) || 0) % TONES.length];

function CommunityLogo({ community, size = 44 }) {
  const [broken, setBroken] = useState(false);
  useEffect(() => setBroken(false), [community.logo]);
  const tone = communityTone(community.id);
  const showImage = community.logo && !broken;

  return (
    <span
      className="cm-logo"
      style={{
        width: size,
        height: size,
        background: tone.bg,
        borderColor: tone.bd,
        color: tone.fg,
        fontSize: Math.round(size * 0.34),
      }}
    >
      {showImage ? (
        <img
          src={community.logo}
          alt=""
          loading="lazy"
          width={size}
          height={size}
          onError={() => setBroken(true)}
        />
      ) : (
        communityInitials(community.name)
      )}
    </span>
  );
}

export default CommunityLogo;
