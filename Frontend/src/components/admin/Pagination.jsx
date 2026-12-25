import Icon from "../icon";

const pageList = (page, totalPages) => {
  if (totalPages <= 5) {
    return Array.from({ length: totalPages }, (_, i) => i + 1);
  }
  const around = [page - 1, page, page + 1].filter(
    (n) => n > 1 && n < totalPages,
  );
  const list = [1];
  if (around[0] > 2) list.push("gap-start");
  list.push(...around);
  if (around[around.length - 1] < totalPages - 1) list.push("gap-end");
  list.push(totalPages);
  return list;
};

function Pagination({ page, totalItems, pageSize, onChange }) {
  const totalPages = Math.max(1, Math.ceil(totalItems / pageSize));
  const pages = pageList(page, totalPages);

  return (
    <nav className="admin-pagination" aria-label="Pagination">
      <div className="admin-pages">
        <button
          className="admin-page-btn"
          disabled={page <= 1}
          onClick={() => onChange(page - 1)}
          aria-label="Halaman sebelumnya"
        >
          <Icon name="chevron-left" size={16} />
        </button>

        {pages.map((n) =>
          typeof n === "number" ? (
            <button
              key={n}
              className={`admin-page-btn ${n === page ? "active" : ""}`}
              onClick={() => onChange(n)}
              aria-current={n === page ? "page" : undefined}
            >
              {n}
            </button>
          ) : (
            <span key={n} className="admin-page-gap" aria-hidden="true">
              …
            </span>
          ),
        )}

        <button
          className="admin-page-btn"
          disabled={page >= totalPages}
          onClick={() => onChange(page + 1)}
          aria-label="Halaman berikutnya"
        >
          <Icon name="chevron-right" size={16} />
        </button>
      </div>
    </nav>
  );
}

export default Pagination;
