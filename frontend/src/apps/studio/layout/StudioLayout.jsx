import { Suspense, useState } from 'react'
import { Outlet, useLocation, useNavigate } from 'react-router-dom'
import { Avatar, Dropdown, Grid, Input, Layout, Menu, Select, Skeleton, Space, Typography, theme } from 'antd'
import { LogoutOutlined, SearchOutlined, UserOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { findParentKey, menuTree, toAntdItems } from '../menu'
import { useAuth } from '@/auth/AuthContext'
import LanguageSwitch from '@/components/LanguageSwitch'
import AlertBell from '../components/AlertBell'

const { Header, Sider, Content } = Layout

export default function StudioLayout() {
  const { t } = useTranslation()
  const { user, logout, paths, can } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [collapsed, setCollapsed] = useState(false)
  const { token } = theme.useToken()
  const wide = Grid.useBreakpoint().md !== false // মোবাইলে হেডারে শুধু দরকারি জিনিস

  const selected = location.pathname
  const parent = findParentKey(selected)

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
          items={toAntdItems(menuTree, t, can)}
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
              <Select value="all" style={{ width: 160 }} options={[{ value: 'all', label: user.branch?.name || t('common.allBranches') }]} />
              <Input prefix={<SearchOutlined />} placeholder={t('common.search')} style={{ maxWidth: 420 }} allowClear />
            </>
          )}
          <div style={{ flex: 1 }} />
          <Space size={wide ? 'large' : 'middle'}>
            <LanguageSwitch />
            {can('health.view') && <AlertBell />}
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
