import { Navigate, useLocation } from 'react-router-dom'
import FullPageSpin from '@/components/FullPageSpin'
import { useAuth } from './AuthContext'

// লগিন না থাকলে নিজের প্যানেলের লগিন পেজে পাঠায়, ফিরে আসার পাথ মনে রাখে
export default function RequireAuth({ children }) {
  const { user, loading, paths } = useAuth()
  const location = useLocation()

  if (loading) return <FullPageSpin />
  if (!user) return <Navigate to={paths.login} state={{ from: location.pathname }} replace />
  return children
}
