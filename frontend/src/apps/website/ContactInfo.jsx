import { ClockCircleOutlined, EnvironmentOutlined, FacebookOutlined, MailOutlined, PhoneOutlined, WhatsAppOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useCompany } from '@/hooks/useCompany'
import { tel, whatsappLink } from './links'
import { SiteLink } from './parts'

// কোম্পানি সেটিংসে যা দেওয়া আছে শুধু সেগুলো দেখায়
export default function ContactInfo({ hours }) {
  const { t } = useTranslation()
  const c = useCompany()
  return [
    [<PhoneOutlined key="i" />, 'hotline', c.hotline, c.hotline && tel(c.hotline)],
    [<PhoneOutlined key="i" />, 'phone', c.phone, c.phone && tel(c.phone)],
    [<WhatsAppOutlined key="i" />, 'whatsapp', c.whatsapp, c.whatsapp && whatsappLink(c.whatsapp)],
    [<MailOutlined key="i" />, 'email', c.email, `mailto:${c.email}`],
    [<EnvironmentOutlined key="i" />, 'address', c.address],
    [<FacebookOutlined key="i" />, 'facebook', c.facebook_url, c.facebook_url],
    [<ClockCircleOutlined key="i" />, 'hours', hours],
  ]
    .filter(([, , value]) => value)
    .map(([icon, key, value, href]) => (
      <div key={key} className="w-info-row">
        <span>{icon}</span>
        <div>
          <small>{t(`website.contact.${key}`)}</small>
          <strong>
            <SiteLink to={href}>{value}</SiteLink>
          </strong>
        </div>
      </div>
    ))
}
