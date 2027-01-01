// লগিন অবস্থা: { token, customer, loading, login, otpLogin, logout, refresh }
import { createContext, useCallback, useContext, useEffect, useMemo, useState } from 'react';
import * as auth from '../api/auth';
import { onUnauthorized } from '../api/client';
import { getToken } from '../api/token';

const AuthContext = createContext(null);

export function AuthProvider({ children }) {
  const [token, setTokenState] = useState(null);
  const [customer, setCustomer] = useState(null);
  const [loading, setLoading] = useState(true);

  const reset = useCallback(() => {
    setTokenState(null);
    setCustomer(null);
  }, []);

  /** সার্ভার থেকে কাস্টমারের তথ্য আবার আনা */
  const refresh = useCallback(async () => {
    const data = await auth.me();
    setCustomer(data);
    return data;
  }, []);

  useEffect(() => {
    onUnauthorized(reset);
    (async () => {
      try {
        const saved = await getToken();
        if (!saved) return;
        setTokenState(saved);
        // নেট না থাকলেও লগিন থাকে; 401 হলে reset হয়ে যায়
        refresh().catch(() => {});
      } finally {
        setLoading(false);
      }
    })();
    return () => onUnauthorized(null);
  }, [reset, refresh]);

  const finish = useCallback(async (data) => {
    setCustomer(data);
    setTokenState(await getToken());
  }, []);

  const login = useCallback(async (values) => finish(await auth.login(values)), [finish]);
  const otpLogin = useCallback(async (values) => finish(await auth.otpLogin(values)), [finish]);
  const logout = useCallback(async () => {
    await auth.logout();
    reset();
  }, [reset]);

  const value = useMemo(
    () => ({ token, customer, loading, login, otpLogin, logout, refresh }),
    [token, customer, loading, login, otpLogin, logout, refresh],
  );

  return <AuthContext.Provider value={value}>{children}</AuthContext.Provider>;
}

export function useAuth() {
  const context = useContext(AuthContext);
  if (!context) throw new Error('useAuth needs AuthProvider');
  return context;
}
