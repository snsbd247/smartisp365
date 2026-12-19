import { createContext, useContext, useEffect, useState } from 'react'
import api, { csrf } from '@/api/client'

const DEMO = import.meta.env.VITE_DEMO_MODE === 'true'
const AuthContext = createContext(null)

export function AuthProvider({ children }) {
  const [user, setUser] = useState(() => {
    if (!DEMO) return null
    const saved = sessionStorage.getItem('demo_user')
    return saved ? JSON.parse(saved) : null
  })
  const [loading, setLoading] = useState(!DEMO)

  useEffect(() => {
    if (DEMO) return
    api
      .get('/auth/me')
      .then((res) => setUser(res.data.data))
      .catch(() => setUser(null))
      .finally(() => setLoading(false))
  }, [])

  async function login(mobile, password) {
    if (DEMO) {
      const demoUser = { name: 'Demo Admin', mobile, roles: ['super_admin'] }
      sessionStorage.setItem('demo_user', JSON.stringify(demoUser))
      setUser(demoUser)
      return
    }
    await csrf()
    const res = await api.post('/auth/login', { mobile, password })
    setUser(res.data.data)
  }

  async function logout() {
    if (!DEMO) await api.post('/auth/logout').catch(() => {})
    sessionStorage.removeItem('demo_user')
    setUser(null)
  }

  return (
    <AuthContext.Provider value={{ user, loading, login, logout, isDemo: DEMO }}>
      {children}
    </AuthContext.Provider>
  )
}

// eslint-disable-next-line react-refresh/only-export-components
export function useAuth() {
  return useContext(AuthContext)
}
