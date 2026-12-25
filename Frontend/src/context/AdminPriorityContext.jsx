import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useMemo,
  useRef,
  useState,
} from "react";
import { useLocation } from "react-router-dom";
import { getAdminLockStatus, getAdminSubmissions } from "../services/adminApi";
import { getAdminCancellations } from "../services/adminCancellationApi";
import {
  ADMIN_LOCKED_EVENT,
  isPastDeadline,
  isPriority,
  isWaiting,
  setCancelLimitText,
  setPriorityLimitText,
  toMs,
  waitingSince,
} from "../utils/priority";

const Ctx = createContext(null);

const TICK_MS = 5000;
const MIN_GAP_MS = 15000;
const EMPTY_LOCK = { submissionLateIds: [], cancellationLateIds: [] };

export function AdminPriorityProvider({ children }) {
  const { pathname } = useLocation();
  const [items, setItems] = useState([]);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState("");
  const [now, setNow] = useState(Date.now());
  const [cancelWaiting, setCancelWaiting] = useState(0);
  const [cancelItems, setCancelItems] = useState([]);
  const [lock, setLock] = useState(EMPTY_LOCK);

  const requestNo = useRef(0);
  const lastLoadAt = useRef(0);

  const refresh = useCallback(async () => {
    const mine = ++requestNo.current;
    try {
      const [list, cancellation, status] = await Promise.all([
        getAdminSubmissions(),
        getAdminCancellations("menunggu").catch(() => null),
        getAdminLockStatus().catch(() => null),
      ]);
      if (mine !== requestNo.current) return;
      setItems(list);
      setCancelWaiting(cancellation?.waiting ?? 0);
      setCancelItems(cancellation?.items ?? []);
      setLock(status ?? EMPTY_LOCK);
      if (status) {
        setPriorityLimitText(status.submissionLimitText);
        setCancelLimitText(status.cancellationLimitText);
      }
      setError("");
    } catch (err) {
      if (mine !== requestNo.current) return;
      setError(
        err.status === 403
          ? err.message || "Kamu tidak punya izin melihat pengajuan."
          : err.message,
      );
    } finally {
      if (mine === requestNo.current) {
        lastLoadAt.current = Date.now();
        setLoading(false);
        setNow(Date.now());
      }
    }
  }, []);

  useEffect(() => {
    refresh();
  }, [pathname, refresh]);

  useEffect(
    () => () => {
      requestNo.current += 1;
    },
    [],
  );

  useEffect(() => {
    const t = setInterval(() => setNow(Date.now()), TICK_MS);
    return () => clearInterval(t);
  }, []);

  useEffect(() => {
    const onVisible = () => {
      if (document.visibilityState !== "visible") return;
      setNow(Date.now());
      if (Date.now() - lastLoadAt.current >= MIN_GAP_MS) refresh();
    };
    document.addEventListener("visibilitychange", onVisible);
    return () => document.removeEventListener("visibilitychange", onVisible);
  }, [refresh]);

  useEffect(() => {
    const onLocked = () => refresh();
    window.addEventListener(ADMIN_LOCKED_EVENT, onLocked);
    return () => window.removeEventListener(ADMIN_LOCKED_EVENT, onLocked);
  }, [refresh]);

  const priority = useMemo(() => {
    const lateIds = new Set(lock.submissionLateIds);
    return items
      .filter(
        (s) => isPriority(s, now) || (isWaiting(s.status) && lateIds.has(s.id)),
      )
      .sort((a, b) => toMs(waitingSince(a)) - toMs(waitingSince(b)));
  }, [items, now, lock]);

  const cancelOverdue = useMemo(() => {
    const lateIds = new Set(lock.cancellationLateIds);
    return cancelItems.filter(
      (r) => r.overdue || isPastDeadline(r, now) || lateIds.has(r.id),
    );
  }, [cancelItems, now, lock]);

  return (
    <Ctx.Provider
      value={{
        items,
        priority,
        loading,
        error,
        now,
        refresh,
        cancelWaiting,
        cancelOverdue,
      }}
    >
      {children}
    </Ctx.Provider>
  );
}

export const useAdminPriority = () => useContext(Ctx);
