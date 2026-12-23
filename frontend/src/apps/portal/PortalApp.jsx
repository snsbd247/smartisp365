import { Navigate, Route, Routes } from 'react-router-dom'
import { CreditCardOutlined, CustomerServiceOutlined, HomeOutlined, UserOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { PanelProvider, useAuth } from '@/auth/AuthContext'
import RequireAuth from '@/auth/RequireAuth'
import MobileShell from '@/components/MobileShell'
import PortalBills from './PortalBills'
import PortalHome from './PortalHome'
import PortalProfile from './PortalProfile'
import PortalSupport from './PortalSupport'
import PortalTicket from './PortalTicket'

const tabs = [
  { path: '/account', icon: <HomeOutlined />, label: 'portal.home' },
  { path: '/account/bills', icon: <CreditCardOutlined />, label: 'portal.bills' },
  { path: '/account/support', icon: <CustomerServiceOutlined />, label: 'portal.support' },
  { path: '/account/profile', icon: <UserOutlined />, label: 'common.profile' },
]

function Shell() {
  const { t } = useTranslation()
  const { user } = useAuth()
  return <MobileShell tabs={tabs} subtitle={`${t('portal.customerId')}: ${user?.code}`} />
}

// /account/* — কাস্টমার পোর্টাল (লগিন /login এ, PortalLogin): হোম, বিল ও পেমেন্ট, অভিযোগ, প্রোফাইল
export default function PortalApp() {
  return (
    <PanelProvider panel="customer">
      <Routes>
        <Route
          element={
            <RequireAuth>
              <Shell />
            </RequireAuth>
          }
        >
          <Route index element={<PortalHome />} />
          <Route path="bills" element={<PortalBills />} />
          <Route path="support" element={<PortalSupport />} />
          <Route path="support/:id" element={<PortalTicket />} />
          <Route path="profile" element={<PortalProfile />} />
          <Route path="*" element={<Navigate to="/account" replace />} />
        </Route>
      </Routes>
    </PanelProvider>
  )
}
