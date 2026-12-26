import { Link } from 'react-router-dom'
import { useTranslation } from 'react-i18next'
import { PanelProvider } from '@/auth/AuthContext'
import LoginPage from '@/components/LoginPage'
import PortalManifest from './PortalManifest'

// /login — কাস্টমার লগিন (কাস্টমার আইডি + পাসওয়ার্ড; নিজে না বদলালে পাসওয়ার্ড মোবাইল নম্বর। SMS চালু থাকলে মোবাইলে কোড দিয়েও)
// পাসওয়ার্ড ভুলে গেলে কোড দিয়ে ঢুকে প্রোফাইল থেকে নতুন পাসওয়ার্ড; লগিন ছাড়া বিল দিতে Quick Pay (/pay)
export default function PortalLogin() {
  const { t } = useTranslation()
  return (
    <PanelProvider panel="customer">
      <PortalManifest />
      <LoginPage
        title="login.customerTitle"
        loginLabel="portal.customerId"
        loginPlaceholder="000123"
        passwordHelp="login.passwordIsMobile"
        large
        otp
        background="linear-gradient(135deg, #1565C0 0%, #00838F 100%)"
        footer={
          <>
            <Link to="/pay">{t('login.quickPay')}</Link>
            {' · '}
            <Link to="/">{t('login.backToWebsite')}</Link>
          </>
        }
      />
    </PanelProvider>
  )
}
