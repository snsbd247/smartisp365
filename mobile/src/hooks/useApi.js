// GET রিকোয়েস্টের হুক: { data, error, loading, refreshing, reload }
import { useCallback, useEffect, useRef, useState } from 'react';
import { get } from '../api/client';
import { useI18n } from '../i18n';

/** path null দিলে কিছু আনে না। loading = প্রথমবার, refreshing = তথ্য রেখে আবার আনা */
export default function useApi(path) {
  const { lang } = useI18n(); // ভাষা বদলালে সার্ভারের লেখাও নতুন করে আসে
  const [state, setState] = useState({ path, data: null, error: null, busy: Boolean(path) });
  const latest = useRef(0);

  const reload = useCallback(async () => {
    const id = ++latest.current; // পুরনো উত্তর বাদ
    if (!path) {
      setState({ path, data: null, error: null, busy: false });
      return;
    }
    setState((old) => ({ path, data: old.path === path ? old.data : null, error: null, busy: true }));
    try {
      const data = await get(path);
      if (id === latest.current) setState({ path, data, error: null, busy: false });
    } catch (error) {
      if (id === latest.current) setState((old) => ({ ...old, error, busy: false }));
    }
  }, [path]);

  useEffect(() => {
    reload();
    return () => {
      latest.current += 1;
    };
  }, [reload, lang]);

  const current = state.path === path;
  const data = current ? state.data : null;
  const busy = current ? state.busy : Boolean(path);

  return {
    data,
    error: current ? state.error : null,
    loading: busy && data === null,
    refreshing: busy && data !== null,
    reload,
  };
}
