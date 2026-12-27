import { lazy } from 'react'
import { Navigate, Route, Routes, useLocation } from 'react-router-dom'
import {
  BarChartOutlined,
  CustomerServiceOutlined,
  DashboardOutlined,
  DollarOutlined,
  TeamOutlined,
  UserAddOutlined,
  UserOutlined,
  WalletOutlined,
} from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { PanelProvider, useAuth } from '@/auth/AuthContext'
import RequireAuth from '@/auth/RequireAuth'
import ComingSoon from '@/components/ComingSoon'
import LoginPage from '@/components/LoginPage'
import PanelLayout from '@/components/PanelLayout'
import ThemeModeProvider from '@/components/ThemeModeProvider'
import ProfileCard from '@/components/ProfileCard'
import { money } from '@/utils/money'

const Dashboard = lazy(() => import('./pages/Dashboard'))
const Customers = lazy(() => import('./pages/Customers'))
const CustomerNew = lazy(() => import('./pages/CustomerNew'))
const Customer = lazy(() => import('./pages/Customer'))
const BalancePage = lazy(() => import('./pages/BalancePage'))
const Commission = lazy(() => import('./pages/Commission'))
const Tickets = lazy(() => import('./pages/Tickets'))

const HOME = '/reseller/dashboard'

// UI.md §৬.১ — ছোট মেনু; `phase` থাকলে পেজটি পরে তৈরি হবে (ComingSoon)
const menu = [
  { key: HOME, icon: <DashboardOutlined />, label: 'menu.dashboard' },
  { key: '/reseller/customers', icon: <TeamOutlined />, label: 'reseller.customers' },
  { key: '/reseller/customers/new', icon: <UserAddOutlined />, label: 'menu.customerNew' },
  { key: '/reseller/recharge', icon: <DollarOutlined />, label: 'reseller.recharge' },
  { key: '/reseller/balance', icon: <WalletOutlined />, label: 'reseller.balanceLedger' },
  { key: '/reseller/commission', icon: <BarChartOutlined />, label: 'reseller.commission' },
  { key: '/reseller/tickets', icon: <CustomerServiceOutlined />, label: 'menu.tickets' },
  { key: '/reseller/profile', icon: <UserOutlined />, label: 'common.profile' },
]

function ResellerLayout() {
  const { t } = useTranslation()
  const { user } = useAuth()
  const { pathname } = useLocation()
  const balance = Number(user?.reseller?.balance || 0)

  return (
    <PanelLayout
      items={menu.map((m) => ({ key: m.key, icon: m.icon, label: t(m.label) }))}
      selected={pathname.replace(/^(\/reseller\/customers)\/\d+$/, '$1')}
      profile="/reseller/profile"
      name={user?.reseller?.name || user?.name}
      role={user?.reseller?.name && user.name}
      left={(wide, large) => (
        <>
          {large && <span className="st-panel">{t('common.resellerPanel')}</span>}
          {/* হেডারে সবসময় বর্তমান ব্যালেন্স (কম হলে লাল) — UI.md §৬.১ */}
          <span className="st-pill">
            <WalletOutlined /> {wide && `${t('reseller.balance')}:`} <b className={balance <= 0 ? 'bad' : 'good'}>{money(balance)}</b>
          </span>
        </>
      )}
    />
  )
}

function Profile() {
  const { user } = useAuth()
  return (
    <div style={{ maxWidth: 560 }}>
      <ProfileCard
        items={[
          ['reseller.businessName', user.reseller?.name],
          ['profile.name', user.name],
          ['login.mobile', user.mobile],
          ['profile.email', user.email],
        ]}
      />
    </div>
  )
}

// /reseller — রিসেলার লগিন, /reseller/* — রিসেলার প্যানেল
export default function ResellerApp() {
  return (
    <PanelProvider panel="reseller">
      <ThemeModeProvider>
        <Routes>
          <Route
            index
            element={
              <LoginPage
                title="login.resellerTitle"
                loginLabel="login.mobile"
                loginPlaceholder="01XXXXXXXXX"
                background="linear-gradient(135deg, #17202a 0%, #1f4478 100%)"
              />
            }
          />
          <Route
            element={
              <RequireAuth>
                <ResellerLayout />
              </RequireAuth>
            }
          >
            <Route path="dashboard" element={<Dashboard />} />
            <Route path="customers" element={<Customers />} />
            <Route path="customers/new" element={<CustomerNew />} />
            <Route path="customers/:id" element={<Customer />} />
            <Route path="recharge" element={<Customers key="recharge" recharge />} />
            <Route path="balance" element={<BalancePage />} />
            <Route path="commission" element={<Commission />} />
            <Route path="tickets" element={<Tickets />} />
            <Route path="profile" element={<Profile />} />
            {menu
              .filter((m) => m.phase)
              .map((m) => (
                <Route
                  key={m.key}
                  path={m.key.replace('/reseller/', '')}
                  element={<ComingSoon title={m.label} phase={m.phase} home={HOME} />}
                />
              ))}
            <Route path="*" element={<Navigate to={HOME} replace />} />
          </Route>
        </Routes>
      </ThemeModeProvider>
    </PanelProvider>
  )
}
