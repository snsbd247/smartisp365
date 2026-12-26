import { useState } from 'react'
import { Alert, Button, Card, Descriptions, Form, Input, Select, Skeleton, Tag, Typography } from 'antd'
import { SwapOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import ChangePasswordForm from '@/components/ChangePasswordForm'
import FormDrawer from '@/components/FormDrawer'
import InstallApp from '@/components/InstallApp'
import { money, speed } from '@/utils/money'

// প্যাকেজ বদলের অনুরোধ → অফিসে টিকেট যায়, অফিস যোগাযোগ করে বদলে দেয়
function PackageCard() {
  const { t } = useTranslation()
  const [service, setService] = useState(null)
  const { data } = useQuery({
    queryKey: ['customer', 'packages'],
    queryFn: async () => (await api.get('/customer/packages')).data.data,
  })
  if (!data) return <Skeleton active />
  if (!data.services.length) return null

  return (
    <Card title={t('portal.packageChange')} style={{ marginBottom: 16 }}>
      {data.services.map((s) => (
        <div key={s.id} style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, marginBottom: 8 }}>
          <div style={{ minWidth: 0 }}>
            <Typography.Text strong>{s.package?.name || '—'}</Typography.Text>
            <div style={{ color: '#607D8B', fontSize: 13 }}>{s.username}</div>
          </div>
          {s.request_open ? (
            <Tag color="gold">{t('portal.requestPending')}</Tag>
          ) : (
            <Button icon={<SwapOutlined />} onClick={() => setService(s)}>
              {t('portal.change')}
            </Button>
          )}
        </div>
      ))}
      {service && <PackageRequest service={service} packages={data.packages} onClose={() => setService(null)} />}
    </Card>
  )
}

function PackageRequest({ service, packages, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const choices = packages.filter((p) => p.connection_type === service.connection_type && p.id !== service.package?.id)
  return (
    <FormDrawer
      title={t('portal.packageChange')}
      submitText={t('portal.sendRequest')}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post('/customer/package-request', { ...values, customer_service_id: service.id })
        queryClient.invalidateQueries({ queryKey: ['customer'] }) // "অনুরোধ অপেক্ষায়" দেখাবে
        return res
      }}
    >
      <Alert type="info" showIcon title={t('portal.packageChangeHelp')} style={{ marginBottom: 16 }} />
      <Typography.Paragraph>
        {t('portal.currentPackage')}: <strong>{service.package?.name || '—'}</strong>
      </Typography.Paragraph>
      <Form.Item name="package_id" label={t('portal.newPackage')} rules={[{ required: true, message: t('login.required') }]}>
        <Select
          options={choices.map((p) => ({
            value: p.id,
            label: `${p.name} — ${speed(p.download_kbps)} — ${money(p.price)}`,
          }))}
        />
      </Form.Item>
      <Form.Item name="note" label={t('portal.noteOptional')}>
        <Input.TextArea rows={3} maxLength={500} />
      </Form.Item>
    </FormDrawer>
  )
}

// পোর্টাল → প্রোফাইল: তথ্য, প্যাকেজ বদলের অনুরোধ, পাসওয়ার্ড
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
      <PackageCard />
      <Card title={t(user.has_password === false ? 'portal.setPassword' : 'profile.changePassword')}>
        {user.has_password === false && <Alert type="info" showIcon title={t('portal.setPasswordHelp')} style={{ marginBottom: 16 }} />}
        <ChangePasswordForm strong={false} needCurrent={user.has_password !== false} />
      </Card>
    </>
  )
}
