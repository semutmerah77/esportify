import {
  createContext,
  useCallback,
  useContext,
  useEffect,
  useRef,
  useState,
} from "react";
import { login, logout, getCurrentUser } from "../services/authApi";
import { clearToken } from "../services/tokenStorage";
import { PERMISSION_DENIED_EVENT } from "../utils/permission";

const AuthContext = createContext(null);
const SYNC_GAP_MS = 2000;

const sameUser = (a, b) => JSON.stringify(a) === JSON.stringify(b);

export function AuthProvider({ children }) {
  const [user, setUser] = useState(null);
  const [loading, setLoading] = useState(true);
  const lastSync = useRef(0);

  useEffect(() => {
    getCurrentUser()
      .then(setUser)
      .catch(() => setUser(null))
      .finally(() => setLoading(false));
  }, []);

  const signIn = async (credentials) => {
    await login(credentials);
    try {
      const currentUser = await getCurrentUser();
      setUser(currentUser);
      return currentUser;
    } catch (err) {
      clearToken();
      throw err;
    }
  };

  const signOut = async () => {
    try {
      await logout();
    } finally {
      clearToken();
      setUser(null);
    }
  };

  const refreshUser = async () => {
    const currentUser = await getCurrentUser();
    setUser(currentUser);
    return currentUser;
  };

  const syncUser = useCallback(async () => {
    const now = Date.now();
    if (now - lastSync.current < SYNC_GAP_MS) return;
    lastSync.current = now;
    try {
      const currentUser = await getCurrentUser();
      setUser((prev) => (sameUser(prev, currentUser) ? prev : currentUser));
    } catch {
      lastSync.current = 0;
    }
  }, []);

  useEffect(() => {
    const onDenied = () => syncUser();
    window.addEventListener(PERMISSION_DENIED_EVENT, onDenied);
    return () => window.removeEventListener(PERMISSION_DENIED_EVENT, onDenied);
  }, [syncUser]);

  return (
    <AuthContext.Provider
      value={{ user, loading, signIn, signOut, refreshUser, syncUser }}
    >
      {children}
    </AuthContext.Provider>
  );
}

export function useAuth() {
  return useContext(AuthContext);
}
