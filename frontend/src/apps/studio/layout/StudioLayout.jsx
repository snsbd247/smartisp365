import { Suspense, useState } from 'react'
import { Outlet, useLocation, useNavigate } from 'react-router-dom'
import { Avatar, Dropdown, Grid, Input, Layout, Menu, Skeleton, Space, Tag, Typography, theme } from 'antd'
import { BankOutlined, LogoutOutlined, SearchOutlined, UserOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { findParentKey, menuTree, toAntdItems } from '../menu'
import { useAuth } from '@/auth/AuthContext'
import LanguageSwitch from '@/components/LanguageSwitch'
import NotificationBell from '@/components/NotificationBell'
import ThemeToggle from '@/components/ThemeToggle'
import AlertBell from '../components/AlertBell'
import { useFieldCounts } from '@/hooks/useField'
import { useTicketCounts } from '@/hooks/useTickets'

const { Header, Sider, Content } = Layout

export default function StudioLayout() {
  const { t } = useTranslation()
  const { user, logout, paths, can } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [collapsed, setCollapsed] = useState(false)
  const { token } = theme.useToken()
  const wide = Grid.useBreakpoint().md !== false // মোবাইলে হেডারে শুধু দরকারি জিনিস

  // কাস্টমারের প্রোফাইল (/studio/customers/12) মেনুতে "সব কাস্টমার" এর নিচে
  const selected = location.pathname.replace(/^(\/studio\/customers)\/\d+$/, '$1')
  const parent = findParentKey(selected)
  // অনুমোদনের অপেক্ষায় কয়টা — মেনুতে ব্যাজ
  const { data: approvals } = useQuery({
    queryKey: ['studio', 'approvals-count'],
    queryFn: async () => (await api.get('/studio/approvals/count')).data.data,
    enabled: can('billing.approve'),
    refetchInterval: 120_000,
  })
  // পার্সোনাল bKash/Nagad এ আসা, এখনো অনুমোদন/বাতিল হয়নি এমন SMS — মেনুতে ব্যাজ
  const { data: inbox } = useQuery({
    queryKey: ['studio', 'mfs-summary'],
    queryFn: async () => (await api.get('/studio/mfs/summary')).data.data,
    enabled: can('billing.view'),
    refetchInterval: 120_000,
  })
  // কাউকে দেওয়া হয়নি এমন টিকেট — মেনুতে ব্যাজ
  const { data: tickets } = useTicketCounts(can('tickets.view'))
  // নতুন আবেদন ও কাউকে দেওয়া হয়নি এমন কাজ — মেনুতে ব্যাজ
  const { data: field } = useFieldCounts(can('field.view'))

  const userMenu = {
    items: [
      { key: 'profile', icon: <UserOutlined />, label: t('common.profile') },
      { type: 'divider' },
      { key: 'logout', icon: <LogoutOutlined />, label: t('common.logout'), danger: true },
    ],
    onClick: async ({ key }) => {
      if (key === 'profile') navigate('/studio/profile')
      if (key === 'logout') {
        await logout()
        navigate(paths.login, { replace: true })
      }
    },
  }

  return (
    <Layout style={{ minHeight: '100vh' }}>
      <Sider
        collapsible
        collapsed={collapsed}
        onCollapse={setCollapsed}
        width={250}
        breakpoint="lg"
        style={{ overflow: 'auto', height: '100vh', position: 'sticky', top: 0 }}
      >
        <div
          style={{
            height: 56,
            display: 'flex',
            alignItems: 'center',
            justifyContent: 'center',
            color: '#fff',
            fontWeight: 700,
            fontSize: collapsed ? 14 : 18,
            fontFamily: 'Inter, sans-serif',
          }}
        >
          {collapsed ? 'ISP' : t('app.name')}
        </div>
        <Menu
          theme="dark"
          mode="inline"
          selectedKeys={[selected]}
          defaultOpenKeys={parent ? [parent] : []}
          items={toAntdItems(menuTree, t, can, {
            '/studio/billing/approvals': approvals?.pending,
            '/studio/billing/mfs-inbox': inbox && inbox.new + inbox.matched,
            '/studio/support/tickets': tickets?.unassigned,
            '/studio/connection-requests': field?.requests.new,
            '/studio/support/work-orders': field?.orders_unassigned,
          })}
          onClick={({ key }) => navigate(key)}
        />
      </Sider>

      <Layout>
        <Header
          style={{
            background: token.colorBgContainer,
            padding: '0 20px',
            display: 'flex',
            alignItems: 'center',
            gap: 16,
            borderBottom: `1px solid ${token.colorBorderSecondary}`,
            position: 'sticky',
            top: 0,
            zIndex: 10,
          }}
        >
          {wide && (
            <>
              <Tag icon={<BankOutlined />}>{user.branch?.name || t('common.allBranches')}</Tag>
              {can('customers.view') && (
                <Input
                  prefix={<SearchOutlined />}
                  placeholder={t('common.search')}
                  style={{ maxWidth: 420 }}
                  allowClear
                  onPressEnter={(e) => e.target.value.trim() && navigate(`/studio/customers?q=${encodeURIComponent(e.target.value.trim())}`)}
                />
              )}
            </>
          )}
          <div style={{ flex: 1 }} />
          <Space size={wide ? 'large' : 'middle'}>
            <LanguageSwitch />
            <ThemeToggle />
            {can('health.view') && <AlertBell />}
            <NotificationBell />
            <Dropdown menu={userMenu} trigger={['click']}>
              <Space style={{ cursor: 'pointer' }}>
                <Avatar size="small" icon={<UserOutlined />} />
                {wide && <Typography.Text>{user?.name}</Typography.Text>}
              </Space>
            </Dropdown>
          </Space>
        </Header>

        <Content style={{ padding: 20 }}>
          <Suspense fallback={<Skeleton active />}>
            <Outlet />
          </Suspense>
        </Content>
      </Layout>
    </Layout>
  )
}
