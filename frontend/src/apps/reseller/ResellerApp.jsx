import { lazy, Suspense, useState } from 'react'
import { Navigate, Outlet, Route, Routes, useLocation, useNavigate } from 'react-router-dom'
import { Dropdown, Grid, Layout, Menu, Skeleton, Space, Typography, theme } from 'antd'
import {
  BarChartOutlined,
  CustomerServiceOutlined,
  DashboardOutlined,
  DollarOutlined,
  LogoutOutlined,
  TeamOutlined,
  UserAddOutlined,
  UserOutlined,
  WalletOutlined,
} from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { PanelProvider, useAuth } from '@/auth/AuthContext'
import RequireAuth from '@/auth/RequireAuth'
import ComingSoon from '@/components/ComingSoon'
import LanguageSwitch from '@/components/LanguageSwitch'
import LoginPage from '@/components/LoginPage'
import NotificationBell from '@/components/NotificationBell'
import ThemeModeProvider from '@/components/ThemeModeProvider'
import ThemeToggle from '@/components/ThemeToggle'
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
  const { user, logout, paths } = useAuth()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const { token } = theme.useToken()
  const [collapsed, setCollapsed] = useState(false)
  const wide = Grid.useBreakpoint().md !== false // মোবাইলে হেডারে শুধু দরকারি জিনিস
  const balance = Number(user?.reseller?.balance || 0)

  const userMenu = {
    items: [{ key: 'logout', icon: <LogoutOutlined />, label: t('common.logout'), danger: true }],
    onClick: async () => {
      await logout()
      navigate(paths.login, { replace: true })
    },
  }

  return (
    <Layout style={{ minHeight: '100vh' }}>
      <Layout.Sider
        collapsible
        collapsed={collapsed}
        onCollapse={setCollapsed}
        breakpoint="lg"
        width={230}
        style={{ background: '#263238' }}
      >
        <div style={{ height: 56, display: 'grid', placeItems: 'center', color: '#fff', fontWeight: 700, whiteSpace: 'nowrap' }}>
          {collapsed ? <TeamOutlined style={{ fontSize: 20 }} /> : t('reseller.panelName')}
        </div>
        <Menu
          theme="dark"
          mode="inline"
          style={{ background: '#263238' }}
          selectedKeys={[pathname.replace(/^(\/reseller\/customers)\/\d+$/, '$1')]}
          items={menu.map((m) => ({ key: m.key, icon: m.icon, label: t(m.label) }))}
          onClick={({ key }) => navigate(key)}
        />
      </Layout.Sider>
      <Layout>
        <Layout.Header
          style={{
            background: token.colorBgContainer,
            padding: wide ? '0 20px' : '0 12px',
            display: 'flex',
            alignItems: 'center',
            gap: 16,
            borderBottom: `1px solid ${token.colorBorderSecondary}`,
          }}
        >
          {/* হেডারে সবসময় বর্তমান ব্যালেন্স (কম হলে লাল) — UI.md §৬.১ */}
          <Space>
            <WalletOutlined />
            {wide && <Typography.Text type="secondary">{t('reseller.balance')}:</Typography.Text>}
            <Typography.Text strong style={{ whiteSpace: 'nowrap', color: balance <= 0 ? token.colorError : token.colorSuccess }}>
              {money(balance)}
            </Typography.Text>
          </Space>
          <div style={{ flex: 1 }} />
          <LanguageSwitch />
          <ThemeToggle />
          <NotificationBell />
          <Dropdown menu={userMenu} trigger={['click']}>
            <Space style={{ cursor: 'pointer' }}>
              <UserOutlined />
              {wide && <Typography.Text>{user?.reseller?.name || user?.name}</Typography.Text>}
            </Space>
          </Dropdown>
        </Layout.Header>
        <Layout.Content style={{ padding: wide ? 20 : 12 }}>
          <Suspense fallback={<Skeleton active />}>
            <Outlet />
          </Suspense>
        </Layout.Content>
      </Layout>
    </Layout>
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
                background="linear-gradient(135deg, #263238 0%, #455A64 100%)"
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
