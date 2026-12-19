import { Navigate, Route, Routes } from 'react-router-dom'
import { PanelProvider } from '@/auth/AuthContext'
import RequireAuth from '@/auth/RequireAuth'
import ComingSoon from '@/components/ComingSoon'
import StudioLayout from './layout/StudioLayout'
import Login from './pages/Login'
import Dashboard from './pages/Dashboard'
import Profile from './pages/Profile'
import { leafPages } from './menu'

const HOME = '/studio/dashboard'

// /studio/* — এডমিন প্যানেল। /studio = লগিন, বাকি সব লগিনের পরে।
export default function StudioApp() {
  return (
    <PanelProvider panel="studio">
      <Routes>
        <Route index element={<Login />} />
        <Route
          element={
            <RequireAuth>
              <StudioLayout />
            </RequireAuth>
          }
        >
          <Route path="dashboard" element={<Dashboard />} />
          <Route path="profile" element={<Profile />} />
          {leafPages
            .filter((p) => p.key !== HOME)
            .map((p) => (
              <Route
                key={p.key}
                path={p.key.replace('/studio/', '')}
                element={<ComingSoon title={p.label} phase={p.phase} home={HOME} />}
              />
            ))}
          <Route path="*" element={<Navigate to={HOME} replace />} />
        </Route>
      </Routes>
    </PanelProvider>
  )
}
