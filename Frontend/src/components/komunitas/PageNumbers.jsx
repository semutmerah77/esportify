import Icon from "../icon";

// Daftar nomor halaman: 1 2 3 ... 62
function pageList(page, last) {
  if (last <= 5) return Array.from({ length: last }, (_, i) => i + 1);
  if (page <= 2) return [1, 2, 3, "…", last];
  if (page === 3) return [1, 2, 3, 4, "…", last];
  if (page >= last - 2) return [1, "…", last - 2, last - 1, last];
  return [1, "…", page - 1, page, page + 1, "…", last];
}

function PageNumbers({ page, lastPage, onChange, disabled = false }) {
  if (lastPage <= 1) return null;

  return (
    <nav className="cm-pager" aria-label="Halaman">
      <button
        type="button"
        aria-label="Halaman sebelumnya"
        disabled={disabled || page <= 1}
        onClick={() => onChange(page - 1)}
      >
        <Icon name="chevron-left" size={16} />
      </button>
      {pageList(page, lastPage).map((n, i) =>
        n === "…" ? (
          <span key={`gap-${i}`} className="cm-ellipsis" aria-hidden="true">
            …
          </span>
        ) : (
          <button
            key={n}
            type="button"
            className={n === page ? "on" : ""}
            aria-current={n === page ? "page" : undefined}
            disabled={disabled}
            onClick={() => onChange(n)}
          >
            {n}
          </button>
        ),
      )}
      <button
        type="button"
        aria-label="Halaman berikutnya"
        disabled={disabled || page >= lastPage}
        onClick={() => onChange(page + 1)}
      >
        <Icon name="chevron-right" size={16} />
      </button>
    </nav>
  );
}

export default PageNumbers;
