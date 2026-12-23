import { useQueryClient } from '@tanstack/react-query'
import { createContext, useCallback, useContext, useEffect, useRef, useState } from 'react'
import api, { AUTH_EXPIRED_EVENT, AUTH_REFRESH_EVENT, csrf } from '@/api/client'
import { ROUTER_BASENAME } from '@/config'
import { PANELS, panelFromPath } from './panels'

// সব প্যানেলের লগিন অবস্থা এক জায়গায়: { studio: {user}, customer: {user}, ... }
// কোনো প্যানেলের অবস্থা না থাকা মানে এখনো `me` চেক হয়নি (loading)।
const AuthStore = createContext(null)
const PanelContext = createContext(null)

export function AuthProvider({ children }) {
  const [sessions, setSessions] = useState({})
  const inflight = useRef({})
  const userIds = useRef({})
  const queryClient = useQueryClient()

  const setUser = useCallback(
    (panel, user) => {
      // ইউজার বদলালে বা লগআউট হলে আগের জনের আনা ডাটা (কাস্টমার, বিল) মেমোরিতে থাকে না
      const id = user?.id ?? null
      if (userIds.current[panel] && userIds.current[panel] !== id) queryClient.clear()
      userIds.current[panel] = id
      setSessions((s) => ({ ...s, [panel]: { user } }))
    },
    [queryClient],
  )

  const check = useCallback(
    (panel) => {
      if (inflight.current[panel]) return inflight.current[panel]
      const p = api
        .get(`${PANELS[panel].api}/me`, { skipAuthEvent: true })
        .then((res) => setUser(panel, res.data.data))
        .catch(() => setUser(panel, null))
        .finally(() => delete inflight.current[panel])
      inflight.current[panel] = p
      return p
    },
    [setUser],
  )

  // কোনো API তে 401 এলে বর্তমান প্যানেল লগআউট ধরা হয় → RequireAuth লগিন পেজে পাঠাবে
  // 403 two_factor_setup_required এলে `me` আবার আনা হয় → Studio 2FA সেটআপ পেজ দেখায়
  useEffect(() => {
    const current = () => {
      const base = ROUTER_BASENAME.replace(/\/$/, '')
      return panelFromPath(window.location.pathname.slice(base.length) || '/')
    }
    function onExpired() {
      const panel = current()
      if (panel) setUser(panel, null)
    }
    function onRefresh() {
      const panel = current()
      if (panel) check(panel)
    }
    window.addEventListener(AUTH_EXPIRED_EVENT, onExpired)
    window.addEventListener(AUTH_REFRESH_EVENT, onRefresh)
    return () => {
      window.removeEventListener(AUTH_EXPIRED_EVENT, onExpired)
      window.removeEventListener(AUTH_REFRESH_EVENT, onRefresh)
    }
  }, [setUser, check])

  return <AuthStore.Provider value={{ sessions, setUser, check }}>{children}</AuthStore.Provider>
}

// প্রতিটি অ্যাপ (studio/staff/reseller/portal) নিজের প্যানেল এখানে বলে দেয়
export function PanelProvider({ panel, children }) {
  return <PanelContext.Provider value={panel}>{children}</PanelContext.Provider>
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth() {
  const panel = useContext(PanelContext)
  const { sessions, setUser, check } = useContext(AuthStore)
  const cfg = PANELS[panel]
  const session = sessions[panel]

  useEffect(() => {
    if (!session) check(panel)
  }, [panel, session, check])

  // লগিন: সফল হলে { user }, studio তে 2FA চালু থাকলে { twoFactorRequired: true }
  async function login(login, password) {
    await csrf()
    const res = await api.post(`${cfg.api}/login`, { login, password })
    if (res.data.data?.two_factor_required) return { twoFactorRequired: true }
    setUser(panel, res.data.data)
    return { user: res.data.data }
  }

  // মোবাইলে কোড দিয়ে লগিন (কাস্টমার পোর্টাল; SMS চালু থাকলে)
  async function sendOtp(login) {
    await csrf()
    const res = await api.post(`${cfg.api}/otp`, { login })
    return res.data
  }

  async function otpLogin(login, code) {
    const res = await api.post(`${cfg.api}/otp/login`, { login, code })
    setUser(panel, res.data.data)
    return { user: res.data.data }
  }

  async function verifyTwoFactor(code) {
    const res = await api.post(`${cfg.api}/two-factor`, { code })
    setUser(panel, res.data.data)
    return { user: res.data.data }
  }

  async function logout() {
    await api.post(`${cfg.api}/logout`, null, { skipAuthEvent: true }).catch(() => {})
    setUser(panel, null)
  }

  async function changePassword(values) {
    const res = await api.put(`${cfg.api}/password`, values)
    return res.data.message
  }

  return {
    panel,
    base: `/${panel}`, // এই প্যানেলের API ও route এর শুরু: /studio, /reseller …
    paths: cfg,
    user: session?.user ?? null,
    loading: !session,
    login,
    sendOtp,
    otpLogin,
    verifyTwoFactor,
    logout,
    changePassword,
    refresh: () => check(panel),
    // অনুমতি আছে কি না (backend Permissions.php); permission না দিলে সবার জন্য খোলা; তালিকা দিলে যেকোনো একটা থাকলেই হবে
    can: (permission) =>
      !permission ||
      (Array.isArray(permission) ? permission : [permission]).some((p) => !!session?.user?.permissions?.includes(p)),
  }
}
