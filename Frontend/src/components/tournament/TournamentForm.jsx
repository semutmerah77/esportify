import { useEffect, useState } from "react";
import Icon from "../icon";
import FormSection from "./FormSection";
import UploadButton from "./UploadButton";
import GameSelect from "./GameSelect";
import {
  getGameOptions,
  getProvinces,
  getCities,
} from "../../services/tournamentApi";
import { addDays, toISO } from "../../utils/date";
import { newSponsor, MAX_SPONSOR } from "../../utils/sponsor";
import {
  newRincian,
  newRincianRows,
  rincianPlaceholder,
  MIN_RINCIAN,
  MAX_RINCIAN,
} from "../../utils/rincian";
import { newHadiah, MAX_HADIAH } from "../../utils/hadiah";
import { MIN_ROSTER_LIMIT, MAX_ROSTER_LIMIT } from "../../utils/roster";
import FilePreview from "./FilePreview";
import useKtpPreview from "../../hooks/useKtpPreview";

const FUNDING_OPTIONS = [
  { value: "sponsor", label: "Sponsor" },
  { value: "dana_pribadi", label: "Dana Pribadi" },
  { value: "biaya_peserta", label: "Biaya Pendaftaran Peserta" },
];
const PAYMENT_OPTIONS = [
  { value: "qris", label: "QRIS" },
  { value: "transfer", label: "Transfer Bank" },
  { value: "qris_transfer", label: "QRIS dan Transfer Bank" },
];

const FIELD_MAP = {
  poster: "poster",
  nama_turnamen: "name",
  nama_penyelenggara: "organizer",
  nomor_telepon_penyelenggara: "organizerPhone",
  perwakilan_instansi: "isAgency",
  nama_instansi: "agencyName",
  nomor_instansi: "agencyPhone",
  id_game: "gameId",
  tipe_turnamen: "type",
  id_kota: "city",
  deskripsi_lokasi: "address",
  min_roster: "minRoster",
  maks_roster: "maksRoster",
  slot: "slot",
  jadwal_pendaftaran_tutup: "closeDate",
  jadwal_main: "matchDate",
  deskripsi_turnamen: "description",
  total_hadiah: "prize",
  rincian: "rincian",
  rincian_pendanaan: "rincian",
  sumber_pendanaan: "funding",
  sponsor: "funding",
  jenis_biaya: "fee",
  biaya_pendaftaran: "feeAmount",
  metode_pembayaran: "paymentMethod",
  qris: "qris",
  no_rekening: "account",
  ktp: "ktp",
  setuju_pertanggungjawaban: "agree",
};
const mapKey = (k) => FIELD_MAP[k] ?? FIELD_MAP[k.replace(/\.\d+$/, "")] ?? k;

export const emptyForm = {
  poster: null,
  name: "",
  organizer: "",
  organizerPhone: "",
  isAgency: false,
  agencyName: "",
  agencyPhone: "",
  gameId: null,
  type: "",
  province: "",
  city: "",
  address: "",
  minRoster: "",
  maksRoster: "",
  slot: "",
  closeDate: "",
  matchDate: "",
  description: "",
  prize: "",
  hadiahLainnya: [],
  funding: [],
  sponsors: [newSponsor()],
  rincian: newRincianRows(),
  fee: "",
  feeAmount: "",
  paymentMethod: "",
  qris: null,
  account: "",
  ktp: null,
  agree: false,
};

const MIN_CLOSE_DAYS = 6;
const MIN_GAP_DAYS = 1;
const MAX_MONEY = 9999999999;
const MAX_SLOT = 4294967295;
const MAX_TEXT = 5000;
const MONEY_DIGITS = 10;
const digits = (v) => v.replace(/\D/g, "");
const Req = () => (
  <span className="t-required" aria-hidden="true">
    {" "}
    *
  </span>
);

function TournamentForm({
  mode = "create",
  initial = emptyForm,
  existing = null,
  submitLabel,
  onSubmit,
  header,
}) {
  const edit = mode === "edit";
  const [form, setForm] = useState(initial);
  const [errors, setErrors] = useState({});
  const [message, setMessage] = useState("");
  const [submitting, setSubmitting] = useState(false);
  const [games, setGames] = useState([]);
  const [provinces, setProvinces] = useState([]);
  const [cities, setCities] = useState([]);
  const [loadError, setLoadError] = useState("");
  const ktp = useKtpPreview(existing?.id);
  const [confirmOpen, setConfirmOpen] = useState(false);

  const minClose = addDays(toISO(new Date()), MIN_CLOSE_DAYS);
  const minMatch = form.closeDate
    ? addDays(form.closeDate, MIN_GAP_DAYS)
    : minClose;

  useEffect(() => {
    Promise.all([getGameOptions(), getProvinces()])
      .then(([g, p]) => {
        setGames(g);
        setProvinces(p);
      })
      .catch((err) => setLoadError(err.message));
  }, []);

  useEffect(() => {
    if (!form.province) {
      setCities([]);
      return undefined;
    }
    let active = true;
    setCities([]);
    getCities(Number(form.province))
      .then((list) => active && setCities(list))
      .catch(() => active && setCities([]));
    return () => {
      active = false;
    };
  }, [form.province]);

  const set = (key, value) => {
    setForm((prev) => ({ ...prev, [key]: value }));
    setErrors((prev) => ({ ...prev, [key]: "" }));
    setMessage("");
  };
  const text = (key) => ({
    value: form[key],
    onChange: (e) => set(key, e.target.value),
  });
  const number = (key, maxLength = MONEY_DIGITS) => ({
    value: form[key],
    onChange: (e) => set(key, digits(e.target.value)),
    inputMode: "numeric",
    maxLength,
  });

  const phone = (key) => ({
    value: form[key],
    onChange: (e) => set(key, e.target.value.replace(/[^0-9+\-\s()]/g, "")),
    inputMode: "tel",
    maxLength: 20,
  });
  const setError = (key) => (msg) =>
    setErrors((prev) => ({ ...prev, [key]: msg }));

  const useQris = ["qris", "qris_transfer"].includes(form.paymentMethod);
  const useBank = ["transfer", "qris_transfer"].includes(form.paymentMethod);

  const clearSponsorErrors = () =>
    setErrors((prev) =>
      Object.fromEntries(
        Object.entries(prev).filter(([k]) => !k.startsWith("sponsor.")),
      ),
    );

  const updateSponsor = (index, field, value) => {
    setForm((prev) => ({
      ...prev,
      sponsors: prev.sponsors.map((s, i) =>
        i === index ? { ...s, [field]: value } : s,
      ),
    }));
    setErrors((prev) => ({ ...prev, [`sponsor.${index}.${field}`]: "" }));
    setMessage("");
  };

  const addSponsor = () =>
    setForm((prev) =>
      prev.sponsors.length < MAX_SPONSOR
        ? { ...prev, sponsors: [...prev.sponsors, newSponsor()] }
        : prev,
    );

  const removeSponsor = (index) => {
    setForm((prev) => ({
      ...prev,
      sponsors: prev.sponsors.filter((_, i) => i !== index),
    }));
    clearSponsorErrors();
  };

  const toggleFunding = (value) => {
    const next = form.funding.includes(value)
      ? form.funding.filter((x) => x !== value)
      : [...form.funding, value];
    set("funding", next);
    if (next.includes("biaya_peserta") && form.fee !== "berbayar") {
      set("fee", "berbayar");
    }
    if (!next.includes("sponsor")) {
      set("sponsors", [newSponsor()]);
      clearSponsorErrors();
    }
  };

  const clearRincianErrors = () =>
    setErrors((prev) =>
      Object.fromEntries(
        Object.entries(prev).filter(([k]) => !k.startsWith("rincian.")),
      ),
    );

  const updateRincian = (index, field, value) => {
    setForm((prev) => ({
      ...prev,
      rincian: prev.rincian.map((r, i) =>
        i === index ? { ...r, [field]: value } : r,
      ),
    }));
    setErrors((prev) => ({ ...prev, [`rincian.${index}.${field}`]: "" }));
    setMessage("");
  };

  const addRincian = () =>
    setForm((prev) =>
      prev.rincian.length < MAX_RINCIAN
        ? { ...prev, rincian: [...prev.rincian, newRincian()] }
        : prev,
    );

  const removeRincian = (index) => {
    setForm((prev) =>
      prev.rincian.length > MIN_RINCIAN
        ? { ...prev, rincian: prev.rincian.filter((_, i) => i !== index) }
        : prev,
    );
    clearRincianErrors();
  };

  const totalRincian = form.rincian.reduce(
    (sum, r) => sum + (Number(r.nominal) || 0),
    0,
  );

  const clearHadiahErrors = () =>
    setErrors((prev) =>
      Object.fromEntries(
        Object.entries(prev).filter(([k]) => !k.startsWith("hadiah_lainnya")),
      ),
    );

  const updateHadiah = (index, field, value) => {
    setForm((prev) => ({
      ...prev,
      hadiahLainnya: prev.hadiahLainnya.map((h, i) =>
        i === index ? { ...h, [field]: value } : h,
      ),
    }));
    setErrors((prev) => ({
      ...prev,
      [`hadiah_lainnya.${index}.${field}`]: "",
    }));
    setMessage("");
  };

  const addHadiah = () =>
    setForm((prev) =>
      prev.hadiahLainnya.length < MAX_HADIAH
        ? { ...prev, hadiahLainnya: [...prev.hadiahLainnya, newHadiah()] }
        : prev,
    );

  const removeHadiah = (index) => {
    setForm((prev) => ({
      ...prev,
      hadiahLainnya: prev.hadiahLainnya.filter((_, i) => i !== index),
    }));
    clearHadiahErrors();
  };

  const changePayment = (value) => {
    set("paymentMethod", value);
    if (!["qris", "qris_transfer"].includes(value)) set("qris", null);
    if (!["transfer", "qris_transfer"].includes(value)) set("account", "");
  };

  const validate = () => {
    const e = {};
    if (!edit && !form.poster) e.poster = "Poster wajib diunggah.";
    if (form.name.trim().length < 3)
      e.name = "Nama turnamen minimal 3 karakter.";
    if (form.organizer.trim().length < 3)
      e.organizer = "Nama penyelenggara minimal 3 karakter.";
    if (!/\d/.test(form.organizerPhone))
      e.organizerPhone = "Isi nomor telepon penyelenggara.";
    if (form.isAgency) {
      if (form.agencyName.trim().length < 3)
        e.agencyName = "Nama instansi minimal 3 karakter.";
      if (!/^\+?[0-9\s-]{8,20}$/.test(form.agencyPhone.trim()))
        e.agencyPhone = "Isi nomor telepon instansi yang valid (8-20 digit).";
    }
    if (!form.gameId) e.gameId = "Pilih game.";
    if (!form.type) e.type = "Pilih tipe turnamen.";
    if (form.type === "offline") {
      if (!form.province) e.province = "Pilih provinsi.";
      if (!form.city) e.city = "Pilih kota.";
      if (form.address.trim().length < 5)
        e.address = "Alamat lokasi wajib diisi.";
    }
    const minR = Number(form.minRoster);
    const maxR = Number(form.maksRoster);
    const inLimit = (n) => n >= MIN_ROSTER_LIMIT && n <= MAX_ROSTER_LIMIT;
    if (!inLimit(minR))
      e.minRoster = `Minimal pemain harus ${MIN_ROSTER_LIMIT} sampai ${MAX_ROSTER_LIMIT}.`;
    if (!inLimit(maxR))
      e.maksRoster = `Maksimal pemain harus ${MIN_ROSTER_LIMIT} sampai ${MAX_ROSTER_LIMIT}.`;
    else if (!e.minRoster && minR > maxR)
      e.maksRoster =
        "Maksimal pemain tidak boleh lebih kecil dari minimal pemain.";
    if (!(Number(form.slot) >= 1)) e.slot = "Slot minimal 1.";
    else if (Number(form.slot) > MAX_SLOT)
      e.slot = "Slot maksimal 4.294.967.295.";

    const closeChanged = form.closeDate !== initial.closeDate;
    const matchChanged = form.matchDate !== initial.matchDate || closeChanged;
    if (!form.closeDate) e.closeDate = "Tetapkan tanggal pendaftaran ditutup.";
    else if (closeChanged && form.closeDate < minClose) {
      e.closeDate = "Pendaftaran ditutup paling cepat 6 hari dari hari ini.";
    }
    if (!form.matchDate) e.matchDate = "Tetapkan hari pertandingan.";
    else if (matchChanged && form.closeDate && form.matchDate < minMatch) {
      e.matchDate =
        "Hari pertandingan minimal 1 hari setelah pendaftaran ditutup.";
    }

    if (form.description.trim().length < 10)
      e.description = "Deskripsi minimal 10 karakter.";
    else if (form.description.length > MAX_TEXT)
      e.description = "Deskripsi turnamen maksimal 5.000 karakter.";
    if (form.type === "offline" && form.address.length > MAX_TEXT)
      e.address = "Deskripsi lokasi maksimal 5.000 karakter.";
    if (form.prize === "") e.prize = "Isi total hadiah (0 jika tidak ada).";
    else if (Number(form.prize) > MAX_MONEY)
      e.prize = "Total hadiah maksimal Rp9.999.999.999.";
    form.hadiahLainnya.forEach((h, i) => {
      if (!h.nama_hadiah.trim())
        e[`hadiah_lainnya.${i}.nama_hadiah`] = "Nama hadiah wajib diisi.";
    });
    if (form.funding.length === 0)
      e.funding = "Pilih minimal satu sumber pendanaan.";
    if (form.funding.includes("sponsor")) {
      form.sponsors.forEach((s, i) => {
        if (!s.nama_sponsor.trim())
          e[`sponsor.${i}.nama_sponsor`] = "Nama sponsor wajib diisi.";
        if (!s.kontak_sponsor.trim())
          e[`sponsor.${i}.kontak_sponsor`] =
            "Contact person sponsor wajib diisi.";
      });
    }
    if (form.rincian.length < MIN_RINCIAN)
      e.rincian = `Isi minimal ${MIN_RINCIAN} peruntukan dana.`;
    form.rincian.forEach((r, i) => {
      if (!r.peruntukanDana.trim())
        e[`rincian.${i}.peruntukanDana`] = "Peruntukan dana wajib diisi.";
      if (!(Number(r.nominal) > 0))
        e[`rincian.${i}.nominal`] = "Nominal harus lebih dari 0.";
      else if (Number(r.nominal) > MAX_MONEY)
        e[`rincian.${i}.nominal`] =
          "Nominal rincian pendanaan maksimal Rp9.999.999.999.";
    });
    if (!form.fee) e.fee = "Pilih biaya pendaftaran.";
    if (form.fee === "gratis" && form.funding.includes("biaya_peserta"))
      e.fee =
        "Sumber dana Biaya Pendaftaran Peserta tidak bisa dipakai jika pendaftaran gratis.";
    if (form.fee === "berbayar") {
      if (!(Number(form.feeAmount) > 0))
        e.feeAmount = "Nominal pendaftaran harus lebih dari 0.";
      else if (Number(form.feeAmount) > MAX_MONEY)
        e.feeAmount = "Biaya pendaftaran maksimal Rp9.999.999.999.";
      if (!form.paymentMethod) e.paymentMethod = "Pilih metode pembayaran.";
      if (useQris && !form.qris && !existing?.qrisName)
        e.qris = "QRIS wajib diunggah.";
      if (useBank && form.account.trim().length < 5) {
        e.account = "Isi nomor rekening, nama bank, dan atas nama.";
      }
    }
    if (!edit && !form.ktp) e.ktp = "KTP wajib diunggah.";
    if (!form.agree) e.agree = "Pernyataan harus disetujui.";
    return e;
  };

  const scrollToError = () =>
    setTimeout(
      () =>
        document
          .querySelector(".t-form-section.has-error, .t-line.has-error")
          ?.scrollIntoView({ behavior: "smooth", block: "center" }),
      0,
    );

  const doSubmit = async () => {
    setConfirmOpen(false);
    setSubmitting(true);
    try {
      await onSubmit(form);
    } catch (err) {
      const fieldErrors = {};
      Object.entries(err.fields || {}).forEach(([k, v]) => {
        fieldErrors[mapKey(k)] = Array.isArray(v) ? v[0] : v;
      });
      setErrors(fieldErrors);
      setMessage(err.message || "Gagal menyimpan pengajuan.");
      if (Object.keys(fieldErrors).length > 0) scrollToError();
    } finally {
      setSubmitting(false);
    }
  };

  const handleSubmit = (ev) => {
    ev.preventDefault();
    if (submitting || !form.agree) return;

    const found = validate();
    setErrors(found);
    if (Object.keys(found).length > 0) {
      setMessage("Periksa kembali isian yang ditandai merah.");
      scrollToError();
      return;
    }

    setConfirmOpen(true);
  };

  const radio = (key, value, label, disabled = false) => (
    <label className={`t-radio ${disabled ? "is-disabled" : ""}`}>
      <input
        type="radio"
        name={key}
        checked={form[key] === value}
        disabled={disabled}
        onChange={() => set(key, value)}
      />
      {label}
    </label>
  );
  const underline = (key, props = {}) => (
    <input className={`t-line ${errors[key] ? "has-error" : ""}`} {...props} />
  );

  return (
    <form onSubmit={handleSubmit} noValidate className="t-form">
      {header}
      {loadError && <p className="admin-message error">{loadError}</p>}

      <FormSection title={<>Poster{!edit && <Req />}</>} error={errors.poster}>
        <UploadButton
          hint="FORMAT JPG, PNG, WEBP • MAKS 5 MB"
          maxMB={5}
          file={form.poster}
          existing={
            edit && existing?.posterUrl
              ? { name: "Poster saat ini", url: existing.posterUrl }
              : null
          }
          onChange={(f) => set("poster", f)}
          onError={setError("poster")}
        />
      </FormSection>

      <FormSection
        title={
          <>
            Nama Turnamen
            <Req />
          </>
        }
        error={errors.name}
      >
        {underline("name", {
          placeholder: "Masukkan nama turnamen",
          ...text("name"),
        })}
      </FormSection>

      <FormSection
        title={
          <>
            Nama Lengkap Penyelenggara
            <Req />
          </>
        }
        error={errors.organizer}
      >
        {underline("organizer", {
          placeholder: "Masukkan nama lengkap Anda",
          ...text("organizer"),
        })}

        <label className="t-label">
          Nomor Telepon Penyelenggara <Req />
        </label>
        {underline("organizerPhone", {
          placeholder: "Contoh: 081234567890",
          ...phone("organizerPhone"),
        })}
        {errors.organizerPhone && (
          <p className="t-field-error">{errors.organizerPhone}</p>
        )}
        <p className="t-upload-hint" style={{ justifyContent: "flex-start" }}>
          Nomor ini akan ditampilkan di halaman turnamen.
        </p>

        <label className="t-radio">
          <input
            type="checkbox"
            checked={form.isAgency}
            onChange={(e) => set("isAgency", e.target.checked)}
          />
          Saya mewakili suatu instansi
        </label>

        {form.isAgency && (
          <>
            <label className="t-label">
              Nama Instansi <Req />
            </label>
            {underline("agencyName", {
              placeholder: "Contoh: Himpunan Mahasiswa Informatika",
              ...text("agencyName"),
            })}
            {errors.agencyName && (
              <p className="t-field-error">{errors.agencyName}</p>
            )}

            <label className="t-label">
              Nomor Telepon Instansi <Req />
            </label>
            {underline("agencyPhone", {
              placeholder: "Contoh: 081234567890",
              inputMode: "tel",
              ...text("agencyPhone"),
            })}
            {errors.agencyPhone && (
              <p className="t-field-error">{errors.agencyPhone}</p>
            )}
          </>
        )}
      </FormSection>

      <FormSection
        title={
          <>
            Pilih Game
            <Req />
          </>
        }
        error={errors.gameId}
      >
        <GameSelect
          games={games}
          value={form.gameId}
          onChange={(id) => set("gameId", id)}
        />
      </FormSection>

      <FormSection
        title={
          <>
            Tipe
            <Req />
          </>
        }
        error={errors.type}
      >
        {radio("type", "online", "Online")}
        {radio("type", "offline", "Offline")}

        {form.type === "offline" && (
          <>
            <h3>
              Lokasi <Req />
            </h3>
            <select
              className={`t-dropdown ${errors.province ? "has-error" : ""}`}
              value={form.province}
              onChange={(e) => {
                set("province", e.target.value);
                set("city", "");
              }}
            >
              <option value="">Provinsi</option>
              {provinces.map((p) => (
                <option key={p.id} value={String(p.id)}>
                  {p.name}
                </option>
              ))}
            </select>
            {errors.province && (
              <p className="t-field-error">{errors.province}</p>
            )}

            <select
              className={`t-dropdown ${errors.city ? "has-error" : ""}`}
              value={form.city}
              disabled={!form.province}
              onChange={(e) => set("city", e.target.value)}
            >
              <option value="">Kota</option>
              {cities.map((c) => (
                <option key={c.id} value={String(c.id)}>
                  {c.name}
                </option>
              ))}
            </select>
            {errors.city && <p className="t-field-error">{errors.city}</p>}

            <textarea
              className={`t-box ${errors.address ? "has-error" : ""}`}
              rows={3}
              placeholder="Masukkan nama gedung atau tempat, alamat jalan, dan detail lokasi yang membantu peserta menemukan venue."
              maxLength={MAX_TEXT}
              {...text("address")}
            />
            {errors.address && (
              <p className="t-field-error">{errors.address}</p>
            )}
          </>
        )}
      </FormSection>

      <FormSection
        title={
          <>
            Jumlah Pemain per Squad
            <Req />
          </>
        }
      >
        <p className="t-upload-hint" style={{ justifyContent: "flex-start" }}>
          Jumlah pemain (termasuk cadangan) yang wajib didaftarkan setiap squad,
          antara {MIN_ROSTER_LIMIT} sampai {MAX_ROSTER_LIMIT} pemain.
        </p>
        <div
          style={{
            display: "grid",
            gridTemplateColumns: "1fr 1fr",
            gap: 16,
          }}
        >
          <div>
            <label className="t-label">
              Minimal pemain <Req />
            </label>
            {underline("minRoster", {
              placeholder: "Contoh: 5",
              maxLength: 2,
              ...number("minRoster", 2),
            })}
            {errors.minRoster && (
              <p className="t-field-error">{errors.minRoster}</p>
            )}
          </div>
          <div>
            <label className="t-label">
              Maksimal pemain <Req />
            </label>
            {underline("maksRoster", {
              placeholder: "Contoh: 7",
              maxLength: 2,
              ...number("maksRoster", 2),
            })}
            {errors.maksRoster && (
              <p className="t-field-error">{errors.maksRoster}</p>
            )}
          </div>
        </div>
      </FormSection>

      <FormSection
        title={
          <>
            Slot
            <Req />
          </>
        }
        error={errors.slot}
      >
        {underline("slot", { placeholder: "Contoh: 32", ...number("slot") })}
        <p className="t-upload-hint" style={{ justifyContent: "flex-start" }}>
          Jumlah squad yang dapat mengikuti turnamen.
        </p>
      </FormSection>

      <FormSection
        title={
          <>
            Jadwal Turnamen
            <Req />
          </>
        }
      >
        <label className="t-label">Pendaftaran ditutup</label>
        <div className="t-date">
          <Icon name="calendar" size={18} />
          {underline("closeDate", {
            type: "date",
            min: minClose,
            value: form.closeDate,
            onChange: (e) => {
              set("closeDate", e.target.value);
              if (
                form.matchDate &&
                form.matchDate < addDays(e.target.value, MIN_GAP_DAYS)
              )
                set("matchDate", "");
            },
          })}
        </div>
        {errors.closeDate && (
          <p className="t-field-error">{errors.closeDate}</p>
        )}
        <label className="t-label">Hari Pertandingan</label>{" "}
        <div className="t-date">
          <Icon name="calendar" size={18} />
          {underline("matchDate", {
            type: "date",
            min: minMatch,
            ...text("matchDate"),
          })}
        </div>
        {errors.matchDate && (
          <p className="t-field-error">{errors.matchDate}</p>
        )}
      </FormSection>

      <FormSection
        title={
          <>
            Deskripsi
            <Req />
          </>
        }
        error={errors.description}
      >
        <textarea
          className={`t-box ${errors.description ? "has-error" : ""}`}
          rows={4}
          placeholder="Jelaskan konsep, format pertandingan, aturan, dan informasi penting lainnya."
          maxLength={MAX_TEXT}
          {...text("description")}
        />
      </FormSection>

      <FormSection
        title={
          <>
            Total Hadiah
            <Req />
          </>
        }
        error={errors.prize}
      >
        <div className="t-money">
          <span>Rp.</span>
          {underline("prize", {
            placeholder: "Masukkan nominal hadiah turnamen",
            ...number("prize"),
          })}
        </div>

        <div className="t-sub">
          <div className="t-sub-head">
            <div>
              <p className="t-sub-title">Hadiah Lainnya (opsional)</p>
              <p className="t-sub-hint">
                Isi kalau ada hadiah selain uang tunai, misalnya trofi,
                merchandise, atau voucher.
              </p>
            </div>
            {form.hadiahLainnya.length < MAX_HADIAH && (
              <button type="button" className="t-sub-add" onClick={addHadiah}>
                + Tambah
              </button>
            )}
          </div>

          {form.hadiahLainnya.map((h, i) => {
            const nKey = `hadiah_lainnya.${i}.nama_hadiah`;
            return (
              <div key={h.key} className="t-sponsor-item">
                <div className="t-sponsor-head">
                  <span className="t-sponsor-title">Hadiah {i + 1}</span>
                  <button
                    type="button"
                    className="t-sponsor-remove"
                    onClick={() => removeHadiah(i)}
                  >
                    ✕ Hapus
                  </button>
                </div>

                <label className="t-label">
                  Nama Hadiah <Req />
                </label>
                {underline(nKey, {
                  placeholder: "Contoh: Trofi dan medali",
                  value: h.nama_hadiah,
                  onChange: (e) =>
                    updateHadiah(i, "nama_hadiah", e.target.value),
                })}
                {errors[nKey] && (
                  <p className="t-field-error">{errors[nKey]}</p>
                )}

                <label className="t-label">Keterangan (opsional)</label>
                {underline(`hadiah_lainnya.${i}.keterangan`, {
                  placeholder: "Contoh: Untuk juara 1, 2, dan 3",
                  value: h.keterangan,
                  onChange: (e) =>
                    updateHadiah(i, "keterangan", e.target.value),
                })}
              </div>
            );
          })}
        </div>
      </FormSection>

      <FormSection
        title={
          <>
            Sumber Pendanaan
            <Req />
          </>
        }
        error={errors.funding}
      >
        {FUNDING_OPTIONS.map((o) => {
          const locked = o.value === "biaya_peserta" && form.fee === "gratis";
          return (
            <label
              key={o.value}
              className={`t-radio ${locked ? "is-disabled" : ""}`}
            >
              <input
                type="checkbox"
                checked={form.funding.includes(o.value)}
                disabled={locked}
                onChange={() => toggleFunding(o.value)}
              />
              {o.label}
            </label>
          );
        })}

        {form.funding.includes("sponsor") && (
          <>
            <h3>Informasi Sponsor</h3>

            {form.sponsors.map((s, i) => {
              const nKey = `sponsor.${i}.nama_sponsor`;
              const kKey = `sponsor.${i}.kontak_sponsor`;
              return (
                <div key={s.key} className="t-sponsor-item">
                  <div className="t-sponsor-head">
                    <span className="t-sponsor-title">Sponsor {i + 1}</span>
                    {form.sponsors.length > 1 && (
                      <button
                        type="button"
                        className="t-sponsor-remove"
                        onClick={() => removeSponsor(i)}
                      >
                        ✕ Hapus
                      </button>
                    )}
                  </div>

                  <label className="t-label">
                    Nama Sponsor <Req />
                  </label>
                  {underline(nKey, {
                    placeholder: "Nama perusahaan atau pihak sponsor",
                    value: s.nama_sponsor,
                    onChange: (e) =>
                      updateSponsor(i, "nama_sponsor", e.target.value),
                  })}
                  {errors[nKey] && (
                    <p className="t-field-error">{errors[nKey]}</p>
                  )}

                  <label className="t-label">
                    Contact Person Sponsor <Req />
                  </label>
                  {underline(kKey, {
                    placeholder: "Nomer Hp/email",
                    value: s.kontak_sponsor,
                    onChange: (e) =>
                      updateSponsor(i, "kontak_sponsor", e.target.value),
                  })}
                  {errors[kKey] && (
                    <p className="t-field-error">{errors[kKey]}</p>
                  )}
                </div>
              );
            })}

            {form.sponsors.length < MAX_SPONSOR && (
              <button
                type="button"
                className="t-sponsor-add"
                onClick={addSponsor}
              >
                + Tambah Sponsor
              </button>
            )}
          </>
        )}
      </FormSection>

      <FormSection
        title={
          <>
            Rincian Pendanaan
            <Req />
          </>
        }
        error={errors.rincian}
      >
        <p className="t-upload-hint" style={{ justifyContent: "flex-start" }}>
          Jelaskan dana ini didistribusikan ke mana saja (minimal {MIN_RINCIAN}{" "}
          peruntukan).
        </p>

        {form.rincian.map((r, i) => {
          const pKey = `rincian.${i}.peruntukanDana`;
          const nKey = `rincian.${i}.nominal`;
          const ph = rincianPlaceholder(i);
          return (
            <div key={r.key} className="t-sponsor-item">
              <div className="t-sponsor-head">
                <span className="t-sponsor-title">Rincian {i + 1}</span>
                {form.rincian.length > MIN_RINCIAN && (
                  <button
                    type="button"
                    className="t-sponsor-remove"
                    onClick={() => removeRincian(i)}
                  >
                    ✕ Hapus
                  </button>
                )}
              </div>

              <label className="t-label">
                Peruntukan Dana <Req />
              </label>
              {underline(pKey, {
                placeholder: ph.peruntukanDana,
                value: r.peruntukanDana,
                onChange: (e) =>
                  updateRincian(i, "peruntukanDana", e.target.value),
              })}
              {errors[pKey] && <p className="t-field-error">{errors[pKey]}</p>}

              <label className="t-label">Keterangan (opsional)</label>
              {underline(`rincian.${i}.keterangan`, {
                placeholder: ph.keterangan,
                value: r.keterangan,
                onChange: (e) => updateRincian(i, "keterangan", e.target.value),
              })}

              <label className="t-label">
                Nominal <Req />
              </label>
              <div className="t-money">
                <span>Rp.</span>
                {underline(nKey, {
                  placeholder: "Masukkan nominal",
                  inputMode: "numeric",
                  maxLength: MONEY_DIGITS,
                  value: r.nominal,
                  onChange: (e) =>
                    updateRincian(i, "nominal", digits(e.target.value)),
                })}
              </div>
              {errors[nKey] && <p className="t-field-error">{errors[nKey]}</p>}
            </div>
          );
        })}

        {form.rincian.length < MAX_RINCIAN && (
          <button type="button" className="t-sponsor-add" onClick={addRincian}>
            + Tambah Rincian
          </button>
        )}

        <p className="t-total">
          Total alokasi: <b>Rp. {totalRincian.toLocaleString("id-ID")}</b>
        </p>
        {Number(form.prize) > 0 && totalRincian < Number(form.prize) && (
          <p className="t-upload-hint" style={{ justifyContent: "flex-start" }}>
            Perhatian: total alokasi masih lebih kecil dari total hadiah.
          </p>
        )}
      </FormSection>

      <FormSection
        title={
          <>
            Biaya Pendaftaran
            <Req />
          </>
        }
        error={errors.fee}
      >
        {radio(
          "fee",
          "gratis",
          "Gratis",
          form.funding.includes("biaya_peserta"),
        )}
        {radio("fee", "berbayar", "Berbayar")}

        {form.fee === "berbayar" && (
          <>
            <h3>
              Nominal Pendaftaran <Req />
            </h3>
            <div className="t-money">
              <span>Rp.</span>
              {underline("feeAmount", {
                placeholder: "Masukkan nominal pendaftaran Turnamen",
                ...number("feeAmount"),
              })}
            </div>
            {errors.feeAmount && (
              <p className="t-field-error">{errors.feeAmount}</p>
            )}

            <h3>
              Metode Pembayaran <Req />
            </h3>
            <select
              className={`t-dropdown ${errors.paymentMethod ? "has-error" : ""}`}
              value={form.paymentMethod}
              onChange={(e) => changePayment(e.target.value)}
            >
              <option value="">Pilih metode pembayaran</option>
              {PAYMENT_OPTIONS.map((m) => (
                <option key={m.value} value={m.value}>
                  {m.label}
                </option>
              ))}
            </select>
            {errors.paymentMethod && (
              <p className="t-field-error">{errors.paymentMethod}</p>
            )}

            {useQris && (
              <>
                <div className="t-upload-frame">
                  <UploadButton
                    hint="FORMAT FILE PNG, JPG, WEBP • MAKS 5 MB"
                    maxMB={5}
                    file={form.qris}
                    existing={
                      edit && existing?.qrisName
                        ? { name: existing.qrisName, url: existing.qrisUrl }
                        : null
                    }
                    onChange={(f) => set("qris", f)}
                    onError={setError("qris")}
                  />
                </div>
                {errors.qris && <p className="t-field-error">{errors.qris}</p>}
              </>
            )}

            {useBank && (
              <>
                <h3>
                  Nomor Rekening <Req />
                </h3>{" "}
                {underline("account", {
                  placeholder: "Contoh: 1234567890 - BCA - Budi Santoso",
                  ...text("account"),
                })}
                <p className="t-upload-hint">
                  Tulis nomor rekening, nama bank, dan atas nama.
                </p>
                {errors.account && (
                  <p className="t-field-error">{errors.account}</p>
                )}
              </>
            )}
          </>
        )}
      </FormSection>

      <FormSection title={<>Upload KTP{!edit && <Req />}</>} error={errors.ktp}>
        {" "}
        <div className="t-upload-frame">
          <UploadButton
            hint="JPG, PNG, atau PDF • maks 5 MB. Pastikan KTP terbaca jelas."
            maxMB={5}
            accept=".jpg,.jpeg,.png,.pdf"
            allowedTypes={["image/jpeg", "image/png", "application/pdf"]}
            file={form.ktp}
            existing={edit ? { name: "KTP sudah diunggah", url: null } : null}
            onViewExisting={edit && existing?.id ? ktp.open : undefined}
            viewLoading={ktp.loading}
            onChange={(f) => set("ktp", f)}
            onError={setError("ktp")}
          />
          {ktp.error && <p className="t-field-error">{ktp.error}</p>}
        </div>
        {ktp.preview && <FilePreview file={ktp.preview} onClose={ktp.close} />}
      </FormSection>

      <label className={`t-agree ${errors.agree ? "has-error" : ""}`}>
        <input
          type="checkbox"
          checked={form.agree}
          onChange={(e) => set("agree", e.target.checked)}
        />
        Saya menyatakan data pengajuan, identitas, dan rincian pendanaan yang
        diberikan benar serta dapat dipertanggungjawabkan.
      </label>
      {errors.agree && <p className="t-field-error">{errors.agree}</p>}

      {message && <p className="admin-message error">{message}</p>}

      <div className="t-submit-row">
        <button
          type="submit"
          className="t-submit"
          disabled={submitting || !form.agree}
        >
          {submitting ? "Mengirim..." : submitLabel}
        </button>
      </div>
      {confirmOpen && (
        <div
          role="dialog"
          aria-modal="true"
          onClick={() => setConfirmOpen(false)}
          style={{
            position: "fixed",
            inset: 0,
            zIndex: 300,
            display: "grid",
            placeItems: "center",
            padding: 16,
            background: "rgba(5, 8, 14, 0.8)",
          }}
        >
          <div
            onClick={(e) => e.stopPropagation()}
            style={{
              width: "min(420px, 100%)",
              padding: 24,
              border: "1px solid #243049",
              borderRadius: 12,
              background: "#121826",
              color: "#f1f5f9",
              textAlign: "center",
            }}
          >
            <h3 style={{ margin: "0 0 8px" }}>
              {edit ? "Kirim Ulang Pengajuan?" : "Ajukan Turnamen?"}
            </h3>
            <p
              style={{ margin: "0 0 20px", color: "#94a3b8", lineHeight: 1.5 }}
            >
              Pengajuan akan diverifikasi oleh admin maksimal 5 hari kerja
              setelah dikirim.
            </p>
            <div style={{ display: "flex", gap: 12, justifyContent: "center" }}>
              <button
                type="button"
                onClick={() => setConfirmOpen(false)}
                style={{
                  height: 38,
                  padding: "0 18px",
                  border: "1px solid #243049",
                  borderRadius: 8,
                  background: "#182033",
                  color: "#f1f5f9",
                  cursor: "pointer",
                }}
              >
                Periksa Lagi
              </button>
              <button
                type="button"
                onClick={doSubmit}
                style={{
                  height: 38,
                  padding: "0 18px",
                  border: 0,
                  borderRadius: 8,
                  background: "#16a34a",
                  color: "#fff",
                  fontWeight: 600,
                  cursor: "pointer",
                }}
              >
                Ya, Ajukan
              </button>
            </div>
          </div>
        </div>
      )}
    </form>
  );
}

export default TournamentForm;
