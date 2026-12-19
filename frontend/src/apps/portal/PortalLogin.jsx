import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { PanelProvider } from '@/auth/AuthContext'
import LoginPage from '@/components/LoginPage'

// /login — কাস্টমার লগিন (কাস্টমার আইডি বা মোবাইল + পাসওয়ার্ড)
// OTP লগিন, পাসওয়ার্ড ভুলে গেছি, Quick Pay — ফেজ ৫
export default function PortalLogin() {
  const { t } = useTranslation()
  return (
    <PanelProvider panel="customer">
      <LoginPage
        title="login.customerTitle"
        loginLabel="login.customerIdOrMobile"
        loginPlaceholder="01XXXXXXXXX"
        large
        background="linear-gradient(135deg, #1565C0 0%, #00838F 100%)"
        footer={<Link to="/">{t('login.backToWebsite')}</Link>}
      />
    </PanelProvider>
  )
}
