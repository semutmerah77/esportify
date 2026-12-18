import { useEffect, useState } from "react";
import { useNavigate, useParams, useSearchParams } from "react-router-dom";
import Icon from "../../components/icon";
import Avatar from "../../components/user/Avatar";
import CommunityLogo from "../../components/komunitas/CommunityLogo";
import PostCard from "../../components/komunitas/PostCard";
import CommunityMembers from "../../components/komunitas/CommunityMembers";
import TrophyCards from "../../components/player/TrophyCards";
import {
  mapPost as mapPostBase,
  getAdminCommunityMembers,
} from "../../services/komunitasApi";
import { mapAdminSubmissionDetail } from "../../services/adminApi";
import { getReportedObjectView, isAbort } from "../../services/reportApi";
import { rosterLabel } from "../../utils/roster";
import "../../styles/komunitas.css";
import "../../styles/user.css";
import "../../styles/player-profile.css";
import "../../styles/report.css";

const MONTHS = [
  "Januari",
  "Februari",
  "Maret",
  "April",
  "Mei",
  "Juni",
  "Juli",
  "Agustus",
  "September",
  "Oktober",
  "November",
  "Desember",
];
const longDate = (v) => {
  const m = /^(\d{4})-(\d{2})-(\d{2})/.exec(String(v ?? ""));
  return m ? `${Number(m[3])} ${MONTHS[Number(m[2]) - 1]} ${m[1]}` : v || "-";
};
const rupiah = (v) =>
  v === null || v === undefined || v === ""
    ? "-"
    : `Rp. ${Number(v).toLocaleString("id-ID")}`;
// Mode lihat saja: tanpa menu ⋯ (Hapus/Laporkan) dan tanpa tampilan "sudah dilaporkan"
const mapPost = (p) => ({
  ...mapPostBase(p),
  canReport: false,
  reported: false,
});
const GENDER = {
  "laki-laki": "Laki-laki",
  perempuan: "Perempuan",
  rahasia: "Rahasia",
};
const initials = (name = "") =>
  name
    .trim()
    .split(/\s+/)
    .slice(0, 2)
    .map((w) => w[0]?.toUpperCase() ?? "")
    .join("") || "?";

function Field({ label, children }) {
  return (
    <section className="d-card">
      <p className="d-label">{label}</p>
      <div className="d-value">{children ?? "-"}</div>
    </section>
  );
}

function CommunityView({ data, posts, more, onMore }) {
  const k = data.komunitas ?? {};
  const [params, setParams] = useSearchParams();
  const tabParam = params.get("tab");
  const tab =
    tabParam === "anggota" || tabParam === "tentang" ? tabParam : "beranda";
  const admins = k.admin_komunitas ?? [];
  const community = {
    id: k.id_komunitas,
    name: k.nama_komunitas ?? "-",
    logo: k.logo_url || null,
  };
  const go = (key) =>
    setParams(key === "beranda" ? {} : { tab: key }, { replace: true });

  return (
    <>
      <section className="cm-hero is-member">
        <div className="cm-hero-main">
          <CommunityLogo community={community} size={64} />
          <div className="cm-hero-text">
            <h2>{community.name}</h2>
            <p>{k.tujuan_komunitas ?? ""}</p>
            <div className="cm-hero-meta">
              <b className="green">
                <Icon name="users-round" size={16} />{" "}
                {Number(k.jumlah_anggota ?? 0).toLocaleString("id-ID")} anggota
              </b>
            </div>
          </div>
        </div>
        <nav className="cm-hero-tabs" aria-label="Menu komunitas">
          <button
            type="button"
            className={tab === "beranda" ? "on" : ""}
            onClick={() => go("beranda")}
          >
            Beranda
          </button>
          <button
            type="button"
            className={tab === "anggota" ? "on" : ""}
            onClick={() => go("anggota")}
          >
            Anggota
          </button>
          <button
            type="button"
            className={tab === "tentang" ? "on" : ""}
            onClick={() => go("tentang")}
          >
            Tentang
          </button>
        </nav>
      </section>

      {tab === "anggota" && (
        <CommunityMembers
          communityId={k.id_komunitas}
          loader={getAdminCommunityMembers}
          readOnly
        />
      )}

      {tab === "tentang" && (
        <section className="cm-panel cm-about-panel">
          <div className="cm-panel-head">
            <h3>Tentang Komunitas</h3>
          </div>
          {k.deskripsi ? (
            <p className="cm-about">{k.deskripsi}</p>
          ) : (
            <p className="cm-about muted">Admin belum menambahkan deskripsi.</p>
          )}
          <div className="cm-about-meta">
            <span>
              <Icon name="calendar" size={15} /> Dibuat{" "}
              <b>{longDate(k.tanggal_dibuat)}</b>
            </span>
            <span>
              <Icon name="user" size={15} /> Dibuat oleh{" "}
              <b>{k.pembuat?.username ? `@${k.pembuat.username}` : "-"}</b>
            </span>
          </div>
          <h4 className="cm-list-title">
            ADMIN KOMUNITAS{" "}
            <i className="cm-count">
              {k.maks_admin
                ? `${admins.length}/${k.maks_admin}`
                : admins.length}
            </i>
          </h4>
          <ul className="cm-admin-chips">
            {admins.map((a) => (
              <li key={a.id_user ?? a.username}>
                <Avatar src={a.avatar_url} name={a.username} size={28} />@
                {a.username}
              </li>
            ))}
          </ul>
        </section>
      )}

      {tab === "beranda" && (
        <>
          {posts.length === 0 ? (
            <section className="cm-panel">
              <p className="cm-empty-text">
                Belum ada posting di komunitas ini.
              </p>
            </section>
          ) : (
            posts.map((p) => <PostCard key={p.id} post={p} detail />)
          )}
          {onMore && (
            <div className="cm-more-wrap">
              <button
                type="button"
                className="cm-btn"
                disabled={more}
                onClick={onMore}
              >
                {more ? "Memuat..." : "Muat lebih banyak"}
              </button>
            </div>
          )}
        </>
      )}
    </>
  );
}

const SUBMISSION_STATUS = {
  disetujui: "Disetujui",
  "sedang ditinjau": "Sedang Ditinjau",
  "menunggu verifikasi": "Menunggu Verifikasi",
};

function TournamentView({ data }) {
  const s = mapAdminSubmissionDetail(data.pengajuan ?? {});
  const statusKey = String(s.status ?? "").toLowerCase();
  return (
    <div className="d-wrap">
      <h1 className="admin-title">Detail Pengajuan Turnamen</h1>
      <section className="d-card">
        <p className="d-label">Status Pengajuan saat ini</p>
        <div className="d-box">
          {SUBMISSION_STATUS[statusKey] ?? (s.status || "-")}
        </div>
        <p className="d-label">Tanggal Diajukan</p>
        <div className="d-box">{longDate(s.createdAt)}</div>
      </section>
      <section className="d-card d-center">
        <p className="d-label">Poster Turnamen</p>
        {s.posterUrl ? (
          <img
            className="d-poster"
            src={s.posterUrl}
            alt={`Poster ${s.name}`}
          />
        ) : (
          <p className="admin-message">Poster tidak tersedia.</p>
        )}
      </section>
      <Field label="Nama Turnamen">{s.name}</Field>
      <section className="d-card">
        <p className="d-label">Nama Lengkap Penyelenggara</p>
        <div className="d-value">{s.organizer || "-"}</div>
        <p className="d-label">Nomor Telepon Penyelenggara</p>
        <div className="d-value">{s.organizerPhone || "-"}</div>
        {s.agencyName && (
          <>
            <p className="d-label">Nama Instansi</p>
            <div className="d-value">{s.agencyName}</div>
            <p className="d-label">Nomor Telepon Instansi</p>
            <div className="d-value">{s.agencyPhone || "-"}</div>
          </>
        )}
      </section>
      <Field label="Game">{s.game}</Field>
      <Field label="Tipe">{s.type === "offline" ? "Offline" : "Online"}</Field>
      {s.type === "offline" && (
        <section className="d-card">
          <p className="d-label">Lokasi</p>
          <p className="d-row">
            <span>Provinsi</span> <b>{s.province || "-"}</b>
          </p>
          <p className="d-row">
            <span>Kota</span> <b>{s.city || "-"}</b>
          </p>
          <div className="d-value">{s.address || "-"}</div>
        </section>
      )}
      <Field label="Jumlah Pemain per Squad">
        {rosterLabel(s.minRoster, s.maksRoster)}
      </Field>
      <Field label="Slot">{s.slot}</Field>
      <section className="d-card">
        <p className="d-label">Pendaftaran</p>
        <div className="d-value">{longDate(s.closeDate)}</div>
        <p className="d-label">Hari Pertandingan</p>
        <div className="d-value">{longDate(s.matchDate)}</div>
      </section>
      <Field label="Deskripsi">{s.description}</Field>
      <Field label="Total Hadiah">{rupiah(s.prize)}</Field>
      {s.hadiahLainnya.length > 0 && (
        <section className="d-card">
          <p className="d-label">Hadiah Lainnya</p>
          {s.hadiahLainnya.map((h, i) => (
            <div key={i} className="d-sponsor">
              <p className="d-sponsor-title">Hadiah {i + 1}</p>
              <div className="d-value">{h.nama_hadiah}</div>
              {h.keterangan && <p className="d-label">{h.keterangan}</p>}
            </div>
          ))}
        </section>
      )}
      <section className="d-card">
        <p className="d-label">Sumber Pendanaan</p>
        <div className="d-value">
          {s.funding.length ? s.funding.join(", ") : "-"}
        </div>
        {s.sponsors.map((sp, i) => (
          <div key={i} className="d-sponsor">
            <p className="d-sponsor-title">Sponsor {i + 1}</p>
            <p className="d-label">Nama Sponsor</p>
            <div className="d-value">{sp.name || "-"}</div>
            <p className="d-label">Contact Person Sponsor</p>
            <div className="d-value">{sp.contact || "-"}</div>
          </div>
        ))}
      </section>
      {s.rincian.length > 0 && (
        <section className="d-card">
          <p className="d-label">Rincian Pendanaan</p>
          {s.rincian.map((r, i) => (
            <div key={i} className="d-sponsor">
              <p className="d-sponsor-title">{r.peruntukanDana}</p>
              <div className="d-value">{rupiah(r.nominal)}</div>
              {r.keterangan && <p className="d-label">{r.keterangan}</p>}
            </div>
          ))}
        </section>
      )}
      <section className="d-card">
        <p className="d-label">Biaya Pendaftaran</p>
        <div className="d-value">
          {s.feeType === "berbayar" ? "Berbayar" : "Gratis"}
        </div>
        {s.feeType === "berbayar" && (
          <>
            <p className="d-label">Nominal Pendaftaran</p>
            <div className="d-value">{rupiah(s.fee)}</div>
          </>
        )}
      </section>
    </div>
  );
}

function AccountView({ data }) {
  const squads = data.squad ?? [];
  const gender = GENDER[String(data.jenis_kelamin ?? "").toLowerCase()];
  return (
    <div className="pr-page lp-acc-view">
      <section className="pr-card pp-hero">
        <div className="pp-hero-ring">
          <Avatar src={data.avatar_url} name={data.username ?? "?"} size={72} />
        </div>
        <div className="pp-hero-main">
          <div className="pp-hero-name">
            <h2>{data.username ?? "-"}</h2>
            {gender && <span className="pp-gender">{gender}</span>}
          </div>
          {data.bio && <p>{data.bio}</p>}
        </div>
      </section>

      <section className="pr-card">
        <div className="pr-head">
          <h3>Prestasi</h3>
          <p>Piala kemenangan Pemain.</p>
        </div>
        <TrophyCards
          trophies={{
            gold: Number(data.piala?.gold ?? 0),
            silver: Number(data.piala?.silver ?? 0),
            bronze: Number(data.piala?.bronze ?? 0),
          }}
        />
      </section>

      <section className="pr-card">
        <div className="pr-head">
          <h3>Squad</h3>
          <p>Squad yang diikuti.</p>
        </div>
        {squads.length === 0 ? (
          <p className="pp-empty">Belum bergabung di squad mana pun.</p>
        ) : (
          <div className="pp-squads">
            {squads.map((s) => (
              <div key={s.id_squad} className="pp-squad lp-static">
                <span className="pp-squad-logo">
                  {initials(s.nama_squad)}
                  {s.logo_url && (
                    <img
                      src={s.logo_url}
                      alt=""
                      width="44"
                      height="44"
                      loading="lazy"
                      onError={(e) => (e.currentTarget.style.display = "none")}
                    />
                  )}
                </span>
                <span className="pp-squad-name">
                  {s.nama_squad ?? "-"}
                  {s.jumlah_anggota != null && (
                    <small className="lp-squad-count">
                      {s.jumlah_anggota} Anggota
                    </small>
                  )}
                </span>
                <code>ID: {s.kode_squad ?? "-"}</code>
              </div>
            ))}
          </div>
        )}
      </section>
    </div>
  );
}

// PB-11: halaman objek yang dilaporkan dalam mode lihat saja (tanpa tombol aksi)
function AdminReportObjectView() {
  const { jenis, id } = useParams();
  const navigate = useNavigate();
  const [state, setState] = useState({ data: null, error: "" });
  const [posts, setPosts] = useState([]);
  const [page, setPage] = useState(1);
  const [lastPage, setLastPage] = useState(1);
  const [more, setMore] = useState(false);

  useEffect(() => {
    const ctrl = new AbortController();
    setState({ data: null, error: "" });
    getReportedObjectView(jenis, id, { page: 1, signal: ctrl.signal })
      .then((res) => {
        setState({ data: res.data, error: "" });
        setPosts((res.data.posting ?? []).map(mapPost));
        setPage(res.page);
        setLastPage(res.lastPage);
      })
      .catch((err) => {
        if (isAbort(err)) return;
        setState({ data: null, error: err.message || "Data gagal dimuat." });
      });
    return () => ctrl.abort();
  }, [jenis, id]);

  const loadMore = async () => {
    if (more || page >= lastPage) return;
    setMore(true);
    try {
      const res = await getReportedObjectView(jenis, id, { page: page + 1 });
      setPosts((list) => {
        const seen = new Set(list.map((p) => p.id));
        return [
          ...list,
          ...(res.data.posting ?? [])
            .map(mapPost)
            .filter((p) => !seen.has(p.id)),
        ];
      });
      setPage(res.page);
      setLastPage(res.lastPage);
    } catch {
      /* biarkan tombol bisa dicoba lagi */
    } finally {
      setMore(false);
    }
  };

  const { data, error } = state;

  return (
    <div className={`lp-page lp-view ${jenis === "turnamen" ? "d-page" : ""}`}>
      <div className="lp-viewbar">
        <button
          type="button"
          className="lp-btn small"
          onClick={() => navigate(`/admin/laporan/${jenis}/${id}`)}
        >
          <Icon name="arrow-left" size={12} /> Kembali ke Tinjau Laporan
        </button>
        <span>
          <Icon name="eye" size={15} /> Mode lihat saja – Admin Platform
        </span>
      </div>

      {error && <p className="admin-message error">{error}</p>}
      {!data && !error && (
        <>
          <div className="lp-card lp-skel" style={{ height: 140 }} />
          <div className="lp-card lp-skel" style={{ height: 260 }} />
        </>
      )}

      {data && jenis === "komunitas" && (
        <CommunityView
          data={data}
          posts={posts}
          more={more}
          onMore={page < lastPage ? loadMore : null}
        />
      )}
      {data && jenis === "turnamen" && <TournamentView data={data} />}
      {data && jenis === "akun" && <AccountView data={data} />}
    </div>
  );
}

export default AdminReportObjectView;
