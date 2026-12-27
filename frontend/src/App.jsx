import { lazy, Suspense, useEffect } from 'react'
import { BrowserRouter, Route, Routes } from 'react-router-dom'
import { App as AntApp, ConfigProvider } from 'antd'
import bnBD from 'antd/locale/bn_BD'
import enUS from 'antd/locale/en_US'
import { QueryClient, QueryClientProvider } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import { antdTheme } from './theme'
import { AuthProvider } from './auth/AuthContext'
import FullPageSpin from './components/FullPageSpin'
import { ROUTER_BASENAME } from './config'

// প্রতিটি অ্যাপ আলাদা chunk এ — ওয়েবসাইট/লগিন পেজ হালকা থাকে
const WebsiteApp = lazy(() => import('./apps/website/WebsiteApp'))
const PortalLogin = lazy(() => import('./apps/portal/PortalLogin'))
const PortalApp = lazy(() => import('./apps/portal/PortalApp'))
const StudioApp = lazy(() => import('./apps/studio/StudioApp'))
const StaffApp = lazy(() => import('./apps/staff/StaffApp'))
const ResellerApp = lazy(() => import('./apps/reseller/ResellerApp'))

const queryClient = new QueryClient({
  defaultOptions: { queries: { staleTime: 30_000, retry: 1, refetchOnWindowFocus: false } },
})

// URL ম্যাপ (plan.md সিদ্ধান্ত ৬):
//   /           ওয়েবসাইট           /login, /account/*  কাস্টমার
//   /studio/*   এডমিন               /staff/*            স্টাফ
//   /reseller/* রিসেলার
export default function App() {
  const { i18n } = useTranslation()

  // ভাষা বদলালে সার্ভারের তথ্যও সেই ভাষায় আবার আসে (key তে পুরো অ্যাপ নতুন করে বসে)
  useEffect(() => {
    const clear = () => queryClient.clear()
    i18n.on('languageChanged', clear)
    return () => i18n.off('languageChanged', clear)
  }, [i18n])

  return (
    <ConfigProvider theme={antdTheme} locale={i18n.language === 'bn' ? bnBD : enUS}>
      <AntApp>
        <QueryClientProvider client={queryClient}>
          <AuthProvider key={i18n.language}>
            <BrowserRouter basename={ROUTER_BASENAME}>
              <Suspense fallback={<FullPageSpin />}>
                <Routes>
                  <Route path="/login" element={<PortalLogin />} />
                  <Route path="/account/*" element={<PortalApp />} />
                  <Route path="/studio/*" element={<StudioApp />} />
                  <Route path="/staff/*" element={<StaffApp />} />
                  <Route path="/reseller/*" element={<ResellerApp />} />
                  <Route path="/*" element={<WebsiteApp />} />
                </Routes>
              </Suspense>
            </BrowserRouter>
          </AuthProvider>
        </QueryClientProvider>
      </AntApp>
    </ConfigProvider>
  )
}
