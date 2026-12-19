import { useState } from 'react'
import { Navigate, Outlet, Route, Routes, useLocation, useNavigate } from 'react-router-dom'
import { Alert, Card, Col, Dropdown, Layout, Menu, Row, Space, Statistic, Tag, Typography, theme } from 'antd'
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
import ProfileCard from '@/components/ProfileCard'

const HOME = '/reseller/dashboard'

// UI.md §৬.১ — ছোট মেনু। পূর্ণ প্যানেল ফেজ ২ এ।
const menu = [
  { key: HOME, icon: <DashboardOutlined />, label: 'menu.dashboard' },
  { key: '/reseller/customers', icon: <TeamOutlined />, label: 'reseller.customers', phase: 2 },
  { key: '/reseller/customers/new', icon: <UserAddOutlined />, label: 'menu.customerNew', phase: 2 },
  { key: '/reseller/recharge', icon: <DollarOutlined />, label: 'reseller.recharge', phase: 2 },
  { key: '/reseller/balance', icon: <WalletOutlined />, label: 'reseller.balanceLedger', phase: 2 },
  { key: '/reseller/commission', icon: <BarChartOutlined />, label: 'reseller.commission', phase: 2 },
  { key: '/reseller/tickets', icon: <CustomerServiceOutlined />, label: 'menu.tickets', phase: 8 },
  { key: '/reseller/profile', icon: <UserOutlined />, label: 'common.profile' },
]

const taka = (n) => `৳ ${Number(n || 0).toLocaleString('bn-BD', { minimumFractionDigits: 2 })}`

function ResellerLayout() {
  const { t } = useTranslation()
  const { user, logout, paths } = useAuth()
  const navigate = useNavigate()
  const { pathname } = useLocation()
  const { token } = theme.useToken()
  const [collapsed, setCollapsed] = useState(false)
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
        <div style={{ height: 56, display: 'grid', placeItems: 'center', color: '#fff', fontWeight: 700 }}>
          {t('reseller.panelName')}
        </div>
        <Menu
          theme="dark"
          mode="inline"
          style={{ background: '#263238' }}
          selectedKeys={[pathname]}
          items={menu.map((m) => ({ key: m.key, icon: m.icon, label: t(m.label) }))}
          onClick={({ key }) => navigate(key)}
        />
      </Layout.Sider>
      <Layout>
        <Layout.Header
          style={{
            background: token.colorBgContainer,
            padding: '0 20px',
            display: 'flex',
            alignItems: 'center',
            gap: 16,
            borderBottom: `1px solid ${token.colorBorderSecondary}`,
          }}
        >
          {/* হেডারে সবসময় বর্তমান ব্যালেন্স (কম হলে লাল) — UI.md §৬.১ */}
          <Space>
            <WalletOutlined />
            <Typography.Text type="secondary">{t('reseller.balance')}:</Typography.Text>
            <Typography.Text strong style={{ color: balance <= 0 ? token.colorError : token.colorSuccess }}>
              {taka(balance)}
            </Typography.Text>
          </Space>
          <div style={{ flex: 1 }} />
          <LanguageSwitch />
          <Dropdown menu={userMenu} trigger={['click']}>
            <Space style={{ cursor: 'pointer' }}>
              <UserOutlined />
              <Typography.Text>{user?.reseller?.name || user?.name}</Typography.Text>
            </Space>
          </Dropdown>
        </Layout.Header>
        <Layout.Content style={{ padding: 20 }}>
          <Outlet />
        </Layout.Content>
      </Layout>
    </Layout>
  )
}

function Dashboard() {
  const { t } = useTranslation()
  const { user } = useAuth()
  const r = user.reseller || {}
  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('menu.dashboard')}
      </Typography.Title>
      <Row gutter={[16, 16]}>
        <Col xs={24} sm={12} lg={6}>
          <Card>
            <Statistic title={t('reseller.balance')} value={taka(r.balance)} />
          </Card>
        </Col>
        <Col xs={24} sm={12} lg={6}>
          <Card>
            <Statistic title={t('reseller.creditLimit')} value={taka(r.credit_limit)} />
          </Card>
        </Col>
        <Col xs={24} sm={12} lg={6}>
          <Card>
            <Statistic title={t('reseller.customers')} value="—" prefix={<TeamOutlined />} />
          </Card>
        </Col>
        <Col xs={24} sm={12} lg={6}>
          <Card>
            <Statistic
              title={t('profile.status')}
              valueRender={() => (
                <Tag color={r.status === 'active' ? 'success' : 'warning'}>{t(`reseller.status.${r.status}`, r.status)}</Tag>
              )}
            />
          </Card>
        </Col>
      </Row>
      <Alert type="info" showIcon title={t('reseller.phaseNote')} style={{ marginTop: 16 }} />
    </>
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
    </PanelProvider>
  )
}
