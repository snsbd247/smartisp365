import { BrowserRouter, Navigate, Route, Routes } from 'react-router-dom'
import { App as AntApp, ConfigProvider } from 'antd'
import bnBD from 'antd/locale/bn_BD'
import enUS from 'antd/locale/en_US'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { antdTheme } from './theme'
import { AuthProvider } from './auth/AuthContext'
import RequireAuth from './auth/RequireAuth'
import AdminLayout from './apps/admin/layout/AdminLayout'
import Login from './apps/admin/pages/Login'
import Dashboard from './apps/admin/pages/Dashboard'
import ComingSoon from './apps/admin/pages/ComingSoon'
import { leafPages } from './apps/admin/menu'
import { ROUTER_BASENAME } from './config'

const queryClient = new QueryClient({
  defaultOptions: { queries: { staleTime: 30_000, retry: 1, refetchOnWindowFocus: false } },
})

export default function App() {
  const { i18n } = useTranslation()

  return (
    <ConfigProvider theme={antdTheme} locale={i18n.language === 'bn' ? bnBD : enUS}>
      <AntApp>
        <QueryClientProvider client={queryClient}>
          <AuthProvider>
            <BrowserRouter basename={ROUTER_BASENAME}>
              <Routes>
                <Route path="/login" element={<Login />} />
                <Route
                  element={
                    <RequireAuth>
                      <AdminLayout />
                    </RequireAuth>
                  }
                >
                  <Route index element={<Dashboard />} />
                  {leafPages
                    .filter((p) => p.key !== '/')
                    .map((p) => (
                      <Route
                        key={p.key}
                        path={p.key}
                        element={<ComingSoon title={p.label} phase={p.phase} />}
                      />
                    ))}
                </Route>
                <Route path="*" element={<Navigate to="/" replace />} />
              </Routes>
            </BrowserRouter>
          </AuthProvider>
        </QueryClientProvider>
      </AntApp>
    </ConfigProvider>
  )
}
