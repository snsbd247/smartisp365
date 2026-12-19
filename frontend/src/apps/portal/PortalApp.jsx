import { Navigate, Route, Routes } from 'react-router-dom'
import { CreditCardOutlined, CustomerServiceOutlined, HomeOutlined, UserOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { PanelProvider, useAuth } from '@/auth/AuthContext'
import RequireAuth from '@/auth/RequireAuth'
import ComingSoon from '@/components/ComingSoon'
import MobileShell from '@/components/MobileShell'
import ProfileCard from '@/components/ProfileCard'
import PortalHome from './PortalHome'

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

function Profile() {
  const { user } = useAuth()
  return (
    <ProfileCard
      strong={false}
      items={[
        ['portal.customerId', user.code],
        ['profile.name', user.name],
        ['login.mobile', user.mobile],
        ['profile.email', user.email],
        ['portal.address', user.address],
      ]}
    />
  )
}

// /account/* — কাস্টমার পোর্টাল (লগিন /login এ, PortalLogin)। পূর্ণ পোর্টাল ফেজ ৫ এ।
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
          <Route path="bills" element={<ComingSoon title="portal.bills" phase={5} home="/account" />} />
          <Route path="support" element={<ComingSoon title="portal.support" phase={8} home="/account" />} />
          <Route path="profile" element={<Profile />} />
          <Route path="*" element={<Navigate to="/account" replace />} />
        </Route>
      </Routes>
    </PanelProvider>
  )
}
