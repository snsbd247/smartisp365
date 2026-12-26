import { Alert, Card, Descriptions, Tag, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import ChangePasswordForm from '@/components/ChangePasswordForm'
import InstallApp from '@/components/InstallApp'
import AltMobile from './AltMobile'

// পোর্টাল → প্রোফাইল: তথ্য (শুধু সেকেন্ডারি মোবাইল নিজে বদলানো যায়), পাসওয়ার্ড
export default function PortalProfile() {
  const { t } = useTranslation()
  const { user } = useAuth()
  const rows = [
    ['portal.customerId', user.code],
    ['profile.name', user.name],
    [
      'login.mobile',
      <span key="m">
        {user.mobile}{' '}
        {user.mobile_verified_at ? <Tag color="success">{t('portal.verified')}</Tag> : null}
      </span>,
    ],
    ['cust.altMobile', <AltMobile key="alt" />],
    ['profile.email', user.email],
    ['portal.address', user.address],
  ]

  return (
    <>
      <Card title={t('profile.info')} style={{ marginBottom: 16 }}>
        <Descriptions column={1} size="small" items={rows.map(([label, children]) => ({ key: label, label: t(label), children: children || '—' }))} />
        <Typography.Paragraph type="secondary" style={{ margin: '8px 0 0', fontSize: 13 }}>
          {t('portal.infoHelp')}
        </Typography.Paragraph>
      </Card>
      <InstallApp />
      <Card title={t(user.has_password === false ? 'portal.setPassword' : 'profile.changePassword')}>
        {user.has_password === false && <Alert type="info" showIcon title={t('portal.setPasswordHelp')} style={{ marginBottom: 16 }} />}
        <ChangePasswordForm strong={false} needCurrent={user.has_password !== false} />
      </Card>
    </>
  )
}
