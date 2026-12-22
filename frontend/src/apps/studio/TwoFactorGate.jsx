import { useNavigate } from 'react-router-dom'
import { Button, Card, Layout, Space, Typography } from 'antd'
import { LogoutOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import LanguageSwitch from '@/components/LanguageSwitch'
import TwoFactorCard from './components/TwoFactorCard'

// architecture.md §১১: সুপার এডমিন, এডমিন, অ্যাকাউন্ট্যান্ট ও লগ অফিসারের 2FA বাধ্যতামূলক।
// চালু না করা পর্যন্ত Studio এর বাকি অংশ খোলে না (backend ও তখন 403 দেয়)।
export default function TwoFactorGate({ children }) {
  const { t } = useTranslation()
  const { user, logout, paths } = useAuth()
  const navigate = useNavigate()

  if (!user.two_factor_mandatory || user.two_factor_enabled) return children

  return (
    <Layout style={{ minHeight: '100vh', alignItems: 'center', justifyContent: 'center', padding: 16 }}>
      <div style={{ width: '100%', maxWidth: 520 }}>
        <div style={{ display: 'flex', alignItems: 'center', gap: 12, marginBottom: 12 }}>
          <Typography.Text strong style={{ flex: 1 }}>
            {user.name}
          </Typography.Text>
          <LanguageSwitch />
          <Button
            icon={<LogoutOutlined />}
            onClick={async () => {
              await logout()
              navigate(paths.login, { replace: true })
            }}
          >
            {t('common.logout')}
          </Button>
        </div>
        <Space orientation="vertical" size={16} style={{ width: '100%' }}>
          <Card>
            <Typography.Title level={4} style={{ marginTop: 0 }}>
              {t('profile.twoFactorRequiredTitle')}
            </Typography.Title>
            <Typography.Paragraph style={{ marginBottom: 0 }}>{t('profile.twoFactorRequiredText', { role: user.role_labels?.join(', ') })}</Typography.Paragraph>
          </Card>
          <TwoFactorCard />
        </Space>
      </div>
    </Layout>
  )
}
