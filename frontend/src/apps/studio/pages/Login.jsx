import LoginPage from '@/components/LoginPage'

// /studio — এডমিন লগিন (মোবাইল/ইমেইল + পাসওয়ার্ড, 2FA চালু থাকলে কোডের ধাপ)
export default function StudioLogin() {
  return <LoginPage title="login.studioTitle" loginLabel="login.mobileOrEmail" loginPlaceholder="01XXXXXXXXX" />
}
