import { Card, Typography } from 'antd'
import { EnvironmentOutlined, FacebookOutlined, MailOutlined, PhoneOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'

// কোম্পানি সেটিংসে যা দেওয়া আছে শুধু সেগুলো দেখায়
export default function ContactInfo({ company }) {
  const { t } = useTranslation()
  const rows = [
    [<PhoneOutlined key="i" />, 'hotline', company.hotline, `tel:${company.hotline}`],
    [<PhoneOutlined key="i" />, 'phone', company.phone, `tel:${company.phone}`],
    [<MailOutlined key="i" />, 'email', company.email, `mailto:${company.email}`],
    [<FacebookOutlined key="i" />, 'facebook', company.facebook_url, company.facebook_url],
    [<EnvironmentOutlined key="i" />, 'address', company.address],
  ].filter(([, , value]) => value)

  if (!rows.length) return null
  return (
    <Card style={{ maxWidth: 560, margin: '0 auto' }}>
      {rows.map(([icon, key, value, href]) => (
        <div key={key} style={{ display: 'flex', gap: 12, padding: '8px 0', fontSize: 16 }}>
          <span style={{ color: '#1565C0' }}>{icon}</span>
          <Typography.Text type="secondary" style={{ minWidth: 80 }}>
            {t(`website.contact.${key}`)}
          </Typography.Text>
          {href ? (
            <a href={href} style={{ wordBreak: 'break-word' }} {...(key === 'facebook' && { target: '_blank', rel: 'noreferrer' })}>
              {value}
            </a>
          ) : (
            <span style={{ whiteSpace: 'pre-line' }}>{value}</span>
          )}
        </div>
      ))}
    </Card>
  )
}
