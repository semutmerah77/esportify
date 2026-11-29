import Icon from "../icon";

function PageNumbers({ page, lastPage, onChange, disabled = false }) {
  if (lastPage <= 1) return null;

  const start = Math.max(1, Math.min(page - 2, lastPage - 4));
  const end = Math.min(lastPage, start + 4);
  const numbers = [];
  for (let n = start; n <= end; n += 1) numbers.push(n);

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
      {numbers.map((n) => (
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
      ))}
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
