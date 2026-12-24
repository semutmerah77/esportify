import { useEffect, useState } from "react";
import Icon from "../../components/icon";
import AddUserModal from "../../components/admin/AddUserModal";
import { useAuth } from "../../context/AuthContext";
import Pagination from "../../components/admin/Pagination";
import { ResultDialog } from "../../components/report/ReportBits";
import {
  getUsers,
  updateUsers,
  deleteUser,
  createUser,
} from "../../services/adminApi";
import "../../styles/report.css";

const errorText = (err) =>
  err.status === 403 ? err.message || "Aksi ini tidak diizinkan." : err.message;

const PAGE_SIZE = 5;

const ROLE_OPTIONS = [
  { value: "admin", label: "Admin" },
  { value: "player", label: "Player" },
];

const ROLE_VALUES = ROLE_OPTIONS.map((r) => r.value);

const roleLabel = (role) =>
  ROLE_OPTIONS.find((r) => r.value === role)?.label ?? role;

function AdminUsers() {
  const { user: me } = useAuth();
  const [users, setUsers] = useState([]);
  const [page, setPage] = useState(1);
  const [search, setSearch] = useState("");
  const [roleFilter, setRoleFilter] = useState("");
  const [statusFilter, setStatusFilter] = useState("");
  const [loading, setLoading] = useState(true);
  const [showAdd, setShowAdd] = useState(false);
  const [result, setResult] = useState(null);
  const [confirm, setConfirm] = useState(null);
  const [busy, setBusy] = useState(false);

  const showSuccess = (title, text) =>
    setResult({ tone: "success", title, text });
  const showError = (title, text) => setResult({ tone: "error", title, text });

  const isSelf = (user) => me?.id != null && String(user.id) === String(me.id);

  const reloadUsers = async () => {
    try {
      setUsers(await getUsers());
    } catch (err) {
      showError("Data user gagal dimuat", errorText(err));
    }
  };

  useEffect(() => {
    getUsers()
      .then(setUsers)
      .catch((err) => showError("Data user gagal dimuat", errorText(err)))
      .finally(() => setLoading(false));
  }, []);

  const roleFilterOptions = [
    ...new Set([...ROLE_VALUES, ...users.map((u) => u.role).filter(Boolean)]),
  ];

  const keyword = search.toLowerCase();
  const filtered = users.filter(
    (u) =>
      (u.username.toLowerCase().includes(keyword) ||
        u.email.toLowerCase().includes(keyword)) &&
      (!roleFilter || u.role === roleFilter) &&
      (!statusFilter || u.status === statusFilter),
  );

  const totalPages = Math.max(1, Math.ceil(filtered.length / PAGE_SIZE));
  const safePage = Math.min(page, totalPages);
  const startIndex = (safePage - 1) * PAGE_SIZE;
  const visible = filtered.slice(startIndex, startIndex + PAGE_SIZE);

  const saveInline = async (user, field, value) => {
    const previous = user[field];
    const apply = (v) =>
      setUsers((prev) =>
        prev.map((u) => (u.id === user.id ? { ...u, [field]: v } : u)),
      );

    apply(value);

    const { failed, notes } = await updateUsers([
      {
        id: user.id,
        role: field === "role" ? value : user.role,
        status: field === "status" ? value : user.status,
        roleChanged: field === "role",
        statusChanged: field === "status",
      },
    ]);

    if (failed.length > 0) {
      apply(previous);
      showError(
        field === "role" ? "Role gagal diubah" : "Status gagal diubah",
        failed[0].message,
      );
      return;
    }

    if (field === "role") {
      showSuccess(
        "Role berhasil diubah",
        notes?.[user.id] ||
          `Role ${user.username} sekarang ${roleLabel(value)}. User perlu login ulang.`,
      );
      await reloadUsers();
    } else {
      showSuccess(
        "Status berhasil diubah",
        `Status ${user.username} sekarang ${value}.`,
      );
    }
  };

  const handleInline = (user, field, value) => {
    if (isSelf(user)) {
      showError(
        "Tidak dapat diubah",
        field === "role"
          ? "Kamu tidak dapat mengubah role akunmu sendiri. Minta admin lain untuk mengubahnya."
          : "Kamu tidak dapat menonaktifkan akunmu sendiri.",
      );
      return;
    }
    saveInline(user, field, value);
  };

  const handleDelete = (user) => {
    if (isSelf(user)) {
      showError(
        "Tidak dapat menghapus",
        "Kamu tidak dapat menghapus akunmu sendiri.",
      );
      return;
    }
    setConfirm({ user });
  };

  const runConfirm = async () => {
    if (!confirm) return;
    const { user } = confirm;
    setBusy(true);
    try {
      await deleteUser(user.id);
      setUsers((prev) => prev.filter((u) => u.id !== user.id));
      showSuccess(
        "User berhasil dihapus",
        `User ${user.username} sudah dihapus.`,
      );
    } catch (err) {
      showError("User gagal dihapus", errorText(err));
    } finally {
      setBusy(false);
      setConfirm(null);
    }
  };

  const closeConfirm = () => {
    if (!busy) setConfirm(null);
  };

  const handleCreate = async (form) => {
    await createUser(form);
    try {
      setUsers(await getUsers());
      showSuccess(
        "User berhasil ditambahkan",
        "User baru sudah masuk ke daftar.",
      );
    } catch {
      showError(
        "Daftar gagal dimuat ulang",
        "User berhasil dibuat, tetapi daftar gagal dimuat ulang. Muat ulang halaman.",
      );
    }
  };

  return (
    <>
      <h1 className="admin-title">Users</h1>

      <section className="admin-panel">
        <div className="admin-filters">
          <div className="admin-search">
            <Icon name="search" size={18} />
            <input
              type="text"
              placeholder="Cari users"
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setPage(1);
              }}
            />
          </div>

          <select
            className="admin-filter-select"
            value={roleFilter}
            onChange={(e) => {
              setRoleFilter(e.target.value);
              setPage(1);
            }}
          >
            <option value="">Semua Role</option>
            {roleFilterOptions.map((role) => (
              <option key={role} value={role}>
                {roleLabel(role)}
              </option>
            ))}
          </select>

          <select
            className="admin-filter-select"
            value={statusFilter}
            onChange={(e) => {
              setStatusFilter(e.target.value);
              setPage(1);
            }}
          >
            <option value="">Semua Status</option>
            <option value="aktif">Aktif</option>
            <option value="nonaktif">Nonaktif</option>
          </select>

          <button
            className="admin-outline-btn"
            onClick={() => setShowAdd(true)}
          >
            <Icon name="plus" size={16} /> Tambah User
          </button>
        </div>

        <div className="admin-table-wrap">
          <table className="admin-table">
            <thead>
              <tr>
                <th>No</th>
                <th>Username</th>
                <th>Email</th>
                <th>Role</th>
                <th>Status</th>
                <th className="col-action">Aksi</th>
              </tr>
            </thead>
            <tbody>
              {visible.map((user, index) => {
                const self = isSelf(user);
                const customRole =
                  user.role && !ROLE_VALUES.includes(user.role);
                return (
                  <tr key={user.id}>
                    <td>{startIndex + index + 1}</td>
                    <td>{user.username}</td>
                    <td>{user.email}</td>
                    <td>
                      <select
                        className="admin-select role-select"
                        value={user.role}
                        disabled={self}
                        title={
                          self
                            ? "Role akunmu sendiri hanya bisa diubah admin lain"
                            : undefined
                        }
                        onChange={(e) =>
                          handleInline(user, "role", e.target.value)
                        }
                      >
                        {customRole && (
                          <option value={user.role} disabled>
                            {user.role}
                          </option>
                        )}
                        {ROLE_OPTIONS.map((r) => (
                          <option key={r.value} value={r.value}>
                            {r.label}
                          </option>
                        ))}
                      </select>
                    </td>
                    <td>
                      <select
                        className={`admin-select status-${user.status}`}
                        value={user.status}
                        title={
                          self
                            ? "Kamu tidak dapat menonaktifkan akunmu sendiri"
                            : undefined
                        }
                        onChange={(e) =>
                          handleInline(user, "status", e.target.value)
                        }
                      >
                        <option value="aktif">Aktif</option>
                        <option value="nonaktif" disabled={self}>
                          Nonaktif
                        </option>
                      </select>
                    </td>
                    <td className="col-action">
                      <div className="admin-actions">
                        <button
                          className="admin-icon-btn delete"
                          onClick={() => handleDelete(user)}
                          aria-label={`Hapus ${user.username}`}
                        >
                          <Icon name="trash" size={18} />
                        </button>
                      </div>
                    </td>
                  </tr>
                );
              })}
              {loading && (
                <tr>
                  <td colSpan={6} className="admin-empty">
                    Memuat...
                  </td>
                </tr>
              )}
              {!loading && filtered.length === 0 && (
                <tr>
                  <td colSpan={6} className="admin-empty">
                    Data user tidak ditemukan.
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>
      </section>
      <Pagination
        page={safePage}
        totalItems={filtered.length}
        pageSize={PAGE_SIZE}
        onChange={setPage}
      />
      {showAdd && (
        <AddUserModal
          onSubmit={handleCreate}
          onClose={() => setShowAdd(false)}
        />
      )}
      {confirm && (
        <div
          className="admin-modal-backdrop"
          onMouseDown={(e) => e.target === e.currentTarget && closeConfirm()}
        >
          <div
            className="admin-modal admin-confirm admin-notice"
            role="dialog"
            aria-modal="true"
            aria-labelledby="user-confirm-title"
          >
            <span className="admin-confirm-icon danger">
              <Icon name="trash" size={26} />
            </span>
            <h2 id="user-confirm-title">Hapus user?</h2>
            <div className="admin-confirm-text">
              <p>
                User <b>{confirm.user.username}</b> akan dihapus dan tidak dapat
                dikembalikan.
              </p>
            </div>
            <div className="admin-modal-actions">
              <button
                type="button"
                className="admin-cancel-btn"
                disabled={busy}
                onClick={closeConfirm}
              >
                Batal
              </button>
              <button
                type="button"
                className="admin-danger-btn"
                disabled={busy}
                onClick={runConfirm}
              >
                {busy ? "Memproses..." : "Ya, hapus"}
              </button>
            </div>
          </div>
        </div>
      )}
      {result && (
        <ResultDialog
          tone={result.tone}
          title={result.title}
          text={result.text}
          button="Tutup"
          onClose={() => setResult(null)}
        />
      )}
    </>
  );
}

export default AdminUsers;
