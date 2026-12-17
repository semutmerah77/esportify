import { useEffect, useState } from "react";
import Icon from "../icon";
import PageNumbers from "./PageNumbers";
import {
  getAdminSubmissionDetail,
  getAdminSubmissionHistory,
  isAbort,
} from "../../services/komunitasApi";
import { shortDate } from "../../utils/shortDate";

const STATUS_OPTIONS = [
  ["", "Semua Status"],
  ["Disetujui", "Disetujui"],
  ["Ditolak", "Ditolak"],
  ["Perlu Revisi", "Perlu Revisi"],
];
const STATUS_CLASS = {
  Menunggu: "wait",
  "Perlu Revisi": "rev",
  Disetujui: "ok",
  Ditolak: "no",
};

// PB-17 (R11.12): tab Riwayat Pengajuan Komunitas (Admin Platform), mode lihat saja.
// Filter status & halaman dikirim ke BE; urut tanggal keputusan terbaru.
function CommunitySubmissionHistory() {
  const [status, setStatus] = useState("");
  const [page, setPage] = useState(1);
  const [query, setQuery] = useState(""); // isi kolom cari
  const [keyword, setKeyword] = useState(""); // dikirim ke BE (debounce 400 ms)
  const [data, setData] = useState(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [reload, setReload] = useState(0);
  const [selectedId, setSelectedId] = useState(null);
  const [details, setDetails] = useState({}); // id -> detail (alasan revisi, tanggal diproses)

  // Ketik nama -> tunggu 400 ms -> kirim ke BE, mulai dari halaman 1
  useEffect(() => {
    const t = setTimeout(() => {
      const k = query.trim();
      if (k !== keyword) {
        setKeyword(k);
        setPage(1);
      }
    }, 400);
    return () => clearTimeout(t);
  }, [query, keyword]);

  useEffect(() => {
    const ctrl = new AbortController();
    setLoading(true);
    setError("");
    getAdminSubmissionHistory({ status, keyword, page, signal: ctrl.signal })
      .then((res) => {
        setData(res);
        // Baris pertama otomatis terpilih
        setSelectedId(res.items[0]?.id ?? null);
        setLoading(false);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setError(err.message || "Riwayat pengajuan gagal dimuat.");
        setLoading(false);
      });
    return () => ctrl.abort();
  }, [status, keyword, page, reload]);

  const items = data?.items ?? [];

  const index = items.findIndex((i) => i.id === selectedId);
  const selected =
    index >= 0 ? { ...items[index], ...(details[selectedId] ?? {}) } : null;

  // Detail lengkap dimuat saat baris dipilih (lihatDetailPengajuanKomunitas)
  useEffect(() => {
    if (!selectedId || details[selectedId]) return undefined;
    const ctrl = new AbortController();
    getAdminSubmissionDetail(selectedId, { signal: ctrl.signal })
      .then((d) => setDetails((all) => ({ ...all, [selectedId]: d })))
      .catch(() => {});
    return () => ctrl.abort();
  }, [selectedId, details]);

  const reasonLabel =
    selected?.status === "Ditolak"
      ? "ALASAN PENOLAKAN"
      : selected?.status === "Perlu Revisi"
        ? "ALASAN REVISI"
        : "";
  const reasonText =
    selected?.status === "Ditolak"
      ? selected.reason
      : selected?.status === "Perlu Revisi"
        ? selected.revisionReason
        : "";

  return (
    <>
      {error && (
        <div className="cm-banner" role="alert">
          <span>{error}</span>
          <button
            type="button"
            className="cm-btn"
            onClick={() => setReload((n) => n + 1)}
          >
            Coba lagi
          </button>
        </div>
      )}

      <div className="cm-admin-grid">
        <div>
          <div className="cm-table dark">
            <div className="cm-table-tools">
              <label className="cm-search small">
                <Icon name="search" size={16} />
                <input
                  type="text"
                  placeholder="Cari komunitas..."
                  value={query}
                  onChange={(e) => setQuery(e.target.value)}
                />
              </label>
              <label className="cm-select">
                <span>Status:</span>
                <select
                  value={status}
                  onChange={(e) => {
                    setStatus(e.target.value);
                    setPage(1);
                  }}
                >
                  {STATUS_OPTIONS.map(([v, l]) => (
                    <option key={v} value={v}>
                      {l}
                    </option>
                  ))}
                </select>
              </label>
            </div>

            <div className="cm-row head adm">
              <span>NAMA KOMUNITAS</span>
              <span>TANGGAL PENGAJUAN</span>
              <span className="right">STATUS</span>
            </div>

            {loading &&
              !data &&
              [0, 1, 2, 3, 4].map((n) => (
                <div key={n} className="cm-row adm">
                  <span className="cm-skel line" />
                  <span className="cm-skel line" />
                  <span className="cm-skel line short" />
                </div>
              ))}

            {data && items.length === 0 && (
              <div className="cm-empty flat">
                <p>
                  {keyword
                    ? "Pengajuan tidak ditemukan."
                    : "Belum ada riwayat pengajuan komunitas."}
                </p>
              </div>
            )}

            <div className={loading && data ? "cm-busy" : ""}>
              {items.map((s) => (
                <button
                  key={s.id}
                  type="button"
                  className={`cm-row adm pick ${s.id === selectedId ? "sel" : ""}`}
                  onClick={() => setSelectedId(s.id)}
                >
                  <b>{s.name}</b>
                  <span>{shortDate(s.submittedAt)}</span>
                  <span className="right">
                    <span
                      className={`cm-status ${STATUS_CLASS[s.status] ?? ""}`}
                    >
                      <i /> {s.status}
                    </span>
                  </span>
                </button>
              ))}
            </div>
          </div>
          {data && (
            <PageNumbers
              page={data.page}
              lastPage={data.lastPage}
              disabled={loading}
              onChange={setPage}
            />
          )}
        </div>

        <aside className="cm-detail">
          <div className="cm-detail-head">
            <h3>Detail pengajuan</h3>
            {selected && (
              <span
                className={`cm-status ${STATUS_CLASS[selected.status] ?? ""}`}
              >
                <i /> {selected.status}
              </span>
            )}
          </div>

          {!selected ? (
            <div className="cm-detail-empty">
              <span className="cm-lock-ic">
                <Icon name="clipboard-check" size={22} />
              </span>
              <b>Pilih pengajuan untuk dilihat</b>
              <p>Klik baris di tabel untuk melihat detail keputusannya.</p>
            </div>
          ) : (
            <>
              <dl className="cm-meta">
                <div>
                  <dt>Pengirim</dt>
                  <dd>{selected.submitter?.username ?? "-"}</dd>
                </div>
                <div>
                  <dt>Diajukan</dt>
                  <dd>{shortDate(selected.submittedAt)}</dd>
                </div>
                <div>
                  <dt>Diproses</dt>
                  <dd>
                    {selected.decidedAt ? shortDate(selected.decidedAt) : "-"}
                  </dd>
                </div>
              </dl>

              <div className="cm-detail-body">
                <small>DATA KOMUNITAS YANG DIAJUKAN</small>
                <label>Nama komunitas</label>
                <div className="cm-box strong">{selected.name}</div>
                <label>Tujuan komunitas</label>
                <div className="cm-box">{selected.purpose}</div>
              </div>

              {reasonLabel && reasonText && (
                <div className="cm-detail-body">
                  <small>{reasonLabel}</small>
                  <div
                    className={`cm-reason-box ${selected.status === "Ditolak" ? "no" : "rev"}`}
                  >
                    {reasonText}
                  </div>
                </div>
              )}

              <div className="cm-nav">
                <button
                  type="button"
                  className="cm-btn"
                  disabled={index <= 0}
                  onClick={() => setSelectedId(items[index - 1].id)}
                >
                  <Icon name="chevron-left" size={14} /> Sebelumnya
                </button>
                <span>
                  {index + 1} dari {items.length}
                </span>
                <button
                  type="button"
                  className="cm-btn"
                  disabled={index >= items.length - 1}
                  onClick={() => setSelectedId(items[index + 1].id)}
                >
                  Berikutnya <Icon name="chevron-right" size={14} />
                </button>
              </div>
            </>
          )}
        </aside>
      </div>
    </>
  );
}

export default CommunitySubmissionHistory;
