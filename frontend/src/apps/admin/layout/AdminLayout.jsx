import { useState } from 'react'
import { Outlet, useLocation, useNavigate } from 'react-router-dom'
import { Layout, Menu, Input, Select, Badge, Dropdown, Avatar, Space, Segmented, Typography, theme } from 'antd'
import { BellOutlined, UserOutlined, LogoutOutlined, SearchOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { menuTree, toAntdItems, findParentKey } from '../menu'
import { useAuth } from '@/auth/AuthContext'
import { setLanguage } from '@/i18n'

const { Header, Sider, Content } = Layout

export default function AdminLayout() {
  const { t, i18n } = useTranslation()
  const { user, logout } = useAuth()
  const navigate = useNavigate()
  const location = useLocation()
  const [collapsed, setCollapsed] = useState(false)
  const { token } = theme.useToken()

  const selected = location.pathname
  const parent = findParentKey(selected)

  const userMenu = {
    items: [
      { key: 'profile', icon: <UserOutlined />, label: t('common.profile') },
      { type: 'divider' },
      { key: 'logout', icon: <LogoutOutlined />, label: t('common.logout'), danger: true },
    ],
    onClick: async ({ key }) => {
      if (key === 'logout') {
        await logout()
        navigate('/login')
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
          items={toAntdItems(menuTree, t)}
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
          <Select
            defaultValue="all"
            style={{ width: 160 }}
            options={[{ value: 'all', label: t('common.allBranches') }]}
          />
          <Input
            prefix={<SearchOutlined />}
            placeholder={t('common.search')}
            style={{ maxWidth: 420 }}
            allowClear
          />
          <div style={{ flex: 1 }} />
          <Space size="large">
            <Segmented
              size="small"
              value={i18n.language}
              options={[
                { label: 'বাংলা', value: 'bn' },
                { label: 'EN', value: 'en' },
              ]}
              onChange={setLanguage}
            />
            <Badge count={0} size="small">
              <BellOutlined style={{ fontSize: 18 }} />
            </Badge>
            <Dropdown menu={userMenu} trigger={['click']}>
              <Space style={{ cursor: 'pointer' }}>
                <Avatar size="small" icon={<UserOutlined />} />
                <Typography.Text>{user?.name}</Typography.Text>
              </Space>
            </Dropdown>
          </Space>
        </Header>

        <Content style={{ padding: 20 }}>
          <Outlet />
        </Content>
      </Layout>
    </Layout>
  )
}
