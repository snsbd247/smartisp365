import { useSyncExternalStore } from 'react'
import { Button } from 'antd'
import { MobileOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'

// ব্রাউজার ইনস্টলের সুযোগ দিলে ইভেন্টটা ধরে রাখে (Android Chrome); main.jsx এ শুরুতেই লোড হয়
let prompt = null
const listeners = new Set()
const set = (next) => {
  prompt = next
  listeners.forEach((f) => f())
}
window.addEventListener('beforeinstallprompt', (e) => {
  e.preventDefault()
  set(e)
})
window.addEventListener('appinstalled', () => set(null))
const subscribe = (f) => {
  listeners.add(f)
  return () => listeners.delete(f)
}

// "ফোনে অ্যাপ হিসেবে বসান"; আগে থেকে বসানো বা সুযোগ না থাকলে কিছু দেখায় না
export default function InstallApp() {
  const { t } = useTranslation()
  const event = useSyncExternalStore(subscribe, () => prompt)
  if (!event) return null
  return (
    <Button
      block
      size="large"
      icon={<MobileOutlined />}
      style={{ marginBottom: 16 }}
      onClick={async () => {
        await event.prompt()
        set(null)
      }}
    >
      {t('common.installApp')}
    </Button>
  )
}
