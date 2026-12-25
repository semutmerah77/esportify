import { useCallback, useEffect, useRef, useState } from "react";
import { getCommunityMembers, isAbort } from "../services/komunitasApi";

// Saran @username saat mengetik: minimal 2 karakter setelah "@", debounce 400 ms,
// cache per kata kunci, request lama dibatalkan. Sumber: pencarian anggota komunitas.
export default function useTagCheck(communityId) {
  const [hint, setHint] = useState(null); // {name,start,end,status,items}
  const cache = useRef(new Map());
  const timer = useRef(null);
  const ctrl = useRef(null);

  useEffect(
    () => () => {
      clearTimeout(timer.current);
      ctrl.current?.abort();
    },
    [],
  );

  const clear = useCallback(() => {
    clearTimeout(timer.current);
    ctrl.current?.abort();
    setHint(null);
  }, []);

  const check = useCallback(
    (text, caret) => {
      clearTimeout(timer.current);
      ctrl.current?.abort();
      const before = String(text).slice(0, caret);
      const m = /(?:^|[^A-Za-z0-9_.])@([A-Za-z0-9_.]{2,})$/.exec(before);
      if (!m) {
        setHint(null);
        return;
      }
      const name = m[1];
      const key = name.toLowerCase();
      const base = { name, start: caret - name.length - 1, end: caret };
      const done = (items) =>
        setHint({ ...base, status: items.length ? "list" : "none", items });

      if (cache.current.has(key)) {
        done(cache.current.get(key));
        return;
      }
      setHint({ ...base, status: "loading", items: [] });
      timer.current = setTimeout(async () => {
        ctrl.current = new AbortController();
        try {
          const res = await getCommunityMembers(communityId, {
            keyword: name,
            page: 1,
            signal: ctrl.current.signal,
          });
          // username yang diawali ketikan tampil lebih dulu
          const items = res.items
            .slice()
            .sort(
              (a, b) =>
                Number(b.username.toLowerCase().startsWith(key)) -
                Number(a.username.toLowerCase().startsWith(key)),
            )
            .slice(0, 5);
          cache.current.set(key, items);
          done(items);
        } catch (err) {
          if (!isAbort(err)) setHint(null);
        }
      }, 400);
    },
    [communityId],
  );

  return { hint, check, clear };
}
