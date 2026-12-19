import { Card, Descriptions } from 'antd'
import { useTranslation } from 'react-i18next'
import ChangePasswordForm from './ChangePasswordForm'

// পোর্টাল/স্টাফ/রিসেলার প্রোফাইল: তথ্য + পাসওয়ার্ড পরিবর্তন
export default function ProfileCard({ items, strong = true }) {
  const { t } = useTranslation()
  return (
    <>
      <Card title={t('profile.info')} style={{ marginBottom: 16 }}>
        <Descriptions column={1} size="small" items={items.map(([label, children]) => ({ key: label, label: t(label), children: children || '—' }))} />
      </Card>
      <Card title={t('profile.changePassword')}>
        <ChangePasswordForm strong={strong} />
      </Card>
    </>
  )
}
