import { Outlet, useLocation, useNavigate } from 'react-router-dom'
import { Button, Layout, Typography } from 'antd'
import { LogoutOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import LanguageSwitch from './LanguageSwitch'

// মোবাইল-প্রথম শেল (Customer Portal, Staff App): উপরে হেডার, নিচে ট্যাব বার (UI.md §৫, §৬)
// tabs = [{ path, icon, label, also }] — also = আরও যেসব পাথে এই ট্যাব সক্রিয় দেখাবে; extra = হেডারের বাড়তি বাটন (নোটিফিকেশন)
export default function MobileShell({ tabs, color = '#1565C0', subtitle, extra }) {
  const { t } = useTranslation()
  const { user, logout, paths } = useAuth()
  const navigate = useNavigate()
  const { pathname } = useLocation()

  // সবচেয়ে লম্বা মিলে যাওয়া ট্যাবটি সক্রিয়
  const active =
    [...tabs].sort((a, b) => b.path.length - a.path.length).find((tab) => pathname.startsWith(tab.path)) ??
    tabs.find((tab) => tab.also?.some((path) => pathname.startsWith(path)))

  async function onLogout() {
    await logout()
    navigate(paths.login, { replace: true })
  }

  return (
    <Layout style={{ minHeight: '100vh' }}>
      <header
        style={{
          background: color,
          color: '#fff',
          padding: '10px 16px',
          display: 'flex',
          alignItems: 'center',
          gap: 12,
          position: 'sticky',
          top: 0,
          zIndex: 10,
        }}
      >
        <div style={{ flex: 1, minWidth: 0 }}>
          <Typography.Text strong style={{ color: '#fff', display: 'block' }} ellipsis>
            {user?.name}
          </Typography.Text>
          <Typography.Text style={{ color: 'rgba(255,255,255,.8)', fontSize: 12 }}>{subtitle}</Typography.Text>
        </div>
        {extra}
        <LanguageSwitch />
        <Button
          type="text"
          icon={<LogoutOutlined />}
          onClick={onLogout}
          style={{ color: '#fff' }}
          aria-label={t('common.logout')}
        />
      </header>

      <main style={{ flex: 1, padding: 16, paddingBottom: 88, width: '100%', maxWidth: 640, margin: '0 auto' }}>
        <Outlet />
      </main>

      <nav
        style={{
          position: 'fixed',
          bottom: 0,
          left: 0,
          right: 0,
          background: '#fff',
          borderTop: '1px solid #e5e7eb',
          display: 'flex',
          zIndex: 10,
        }}
      >
        {tabs.map((tab) => {
          const on = active?.path === tab.path
          return (
            <button
              key={tab.path}
              type="button"
              onClick={() => navigate(tab.path)}
              style={{
                flex: 1,
                border: 0,
                background: 'none',
                padding: '8px 4px 10px',
                minHeight: 56,
                color: on ? color : '#607D8B',
                fontWeight: on ? 600 : 400,
                fontFamily: 'inherit',
                cursor: 'pointer',
                display: 'flex',
                flexDirection: 'column',
                alignItems: 'center',
                gap: 2,
              }}
            >
              <span style={{ fontSize: 20 }}>{tab.icon}</span>
              <span style={{ fontSize: 12 }}>{t(tab.label)}</span>
            </button>
          )
        })}
      </nav>
    </Layout>
  )
}
