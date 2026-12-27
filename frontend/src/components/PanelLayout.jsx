import { Suspense, useState } from 'react'
import { Outlet, useNavigate } from 'react-router-dom'
import { Button, ConfigProvider, Drawer, Dropdown, Grid, Layout, Menu, Skeleton } from 'antd'
import { DownOutlined, GlobalOutlined, LogoutOutlined, MenuOutlined, MoonOutlined, SunOutlined, UserOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import { useThemeMode } from '@/hooks/useThemeMode'
import { setLanguage } from '@/i18n'
import { initials } from '@/utils/initials'
import NotificationBell from './NotificationBell'
import PanelBrand from './PanelBrand'
import ThemeToggle from './ThemeToggle'
import './panel-layout.css'

const MENU_THEME = {
  components: {
    Menu: { darkItemBg: 'transparent', darkSubMenuItemBg: 'transparent', darkItemColor: '#e1e7ef', darkItemSelectedBg: '#0871ed', darkItemHoverBg: '#2b3643', itemHeight: 40, itemBorderRadius: 8, itemMarginInline: 4, fontSize: 14, iconSize: 17, iconMarginInlineEnd: 11 },
  },
}

/**
 * Studio ও রিসেলার প্যানেলের খোলস: গাঢ় সাইডবার (মোবাইলে ড্রয়ার), উপরের বার, পেজ।
 * items = Ant Design মেনু · selected / parent = খোলা পেজ ও তার গ্রুপ · profile = প্রোফাইল পেজের ঠিকানা
 * left(wide, large) = বারের বাঁ পাশ · tools = ঘণ্টার আগে যা থাকবে · name / role = ডান কোণার ইউজার
 */
export default function PanelLayout({ items, selected, parent, profile, left, tools, name, role }) {
  const { t, i18n } = useTranslation()
  const languages = ['bn', 'en'].map((key) => ({ key, label: t(`common.languages.${key}`) }))
  const { logout, paths } = useAuth()
  const navigate = useNavigate()
  const [collapsed, setCollapsed] = useState(false)
  const [drawer, setDrawer] = useState(false)
  const { mode, toggle } = useThemeMode()
  const screens = Grid.useBreakpoint()
  const wide = screens.md !== false // মোবাইলে মেনু ড্রয়ারে, ভাষা ও থিম ইউজার মেনুতে
  const large = screens.xl !== false

  const userMenu = {
    items: [
      { key: 'profile', icon: <UserOutlined />, label: t('common.profile') },
      ...(wide
        ? []
        : [
            { key: 'language', icon: <GlobalOutlined />, label: languages.find((l) => l.key !== i18n.language)?.label },
            { key: 'theme', icon: mode === 'dark' ? <SunOutlined /> : <MoonOutlined />, label: t(mode === 'dark' ? 'common.lightMode' : 'common.darkMode') },
          ]),
      { type: 'divider' },
      { key: 'logout', icon: <LogoutOutlined />, label: t('common.logout'), danger: true },
    ],
    onClick: async ({ key }) => {
      if (key === 'profile') navigate(profile)
      if (key === 'language') setLanguage(i18n.language === 'bn' ? 'en' : 'bn')
      if (key === 'theme') toggle()
      if (key === 'logout') {
        await logout()
        navigate(paths.login, { replace: true })
      }
    },
  }

  const menu = (
    <ConfigProvider theme={MENU_THEME}>
      <Menu
        theme="dark"
        mode="inline"
        selectedKeys={[selected]}
        defaultOpenKeys={parent ? [parent] : []}
        items={items}
        onClick={({ key }) => {
          setDrawer(false)
          navigate(key)
        }}
      />
    </ConfigProvider>
  )

  return (
    <Layout className="studio-root" style={{ minHeight: '100vh' }}>
      {wide ? (
        <Layout.Sider className="st-side" collapsible collapsed={collapsed} onCollapse={setCollapsed} width={222} breakpoint="lg">
          <PanelBrand collapsed={collapsed} />
          {menu}
        </Layout.Sider>
      ) : (
        <Drawer rootClassName="st-drawer" placement="left" size={260} open={drawer} onClose={() => setDrawer(false)} closable={false} styles={{ body: { padding: 0 } }}>
          <PanelBrand />
          {menu}
        </Drawer>
      )}

      <Layout>
        <Layout.Header className="st-head">
          {!wide && <Button type="text" icon={<MenuOutlined />} aria-label={t('common.menu')} onClick={() => setDrawer(true)} />}
          {left(wide, large)}
          <div className="st-tools">
            {tools}
            <NotificationBell />
            {wide && (
              <>
                <Dropdown menu={{ items: languages, selectedKeys: [i18n.language], onClick: ({ key }) => setLanguage(key) }} trigger={['click']}>
                  <button type="button" className="st-pill">
                    {languages.find((l) => l.key === i18n.language)?.label} <DownOutlined />
                  </button>
                </Dropdown>
                <ThemeToggle />
              </>
            )}
            <Dropdown menu={userMenu} trigger={['click']}>
              <button type="button" className="st-user" aria-label={name}>
                <span className="st-avatar">{initials(name)}</span>
                {large && (
                  <span>
                    <b>{name}</b>
                    {role}
                  </span>
                )}
                {wide && <DownOutlined />}
              </button>
            </Dropdown>
          </div>
        </Layout.Header>

        <Layout.Content className="st-content">
          <Suspense fallback={<Skeleton active />}>
            <Outlet />
          </Suspense>
        </Layout.Content>
      </Layout>
    </Layout>
  )
}
