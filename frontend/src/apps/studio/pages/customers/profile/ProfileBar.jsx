import { Tag, Typography } from 'antd'
import { CalendarOutlined, DashboardOutlined, PhoneOutlined, UserOutlined, WalletOutlined, WhatsAppOutlined, WifiOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import dayjs from 'dayjs'
import Balance from '@/components/Balance'
import DateText from '@/components/DateText'
import Face from '@/components/Face'
import StatusTag from '@/components/StatusTag'
import { useServiceNetwork } from '@/hooks/useServiceNetwork'
import { duration } from '@/utils/network'
import { MobileVerify } from '../CustomerSms'
import { daysLeft, whatsapp } from './helpers'
import { term } from '@/utils/bangla'

export const Copy = ({ text }) => <Typography.Text copyable={{ text }} />

function Metric({ icon: Icon, color, label, value, hint, tone }) {
  return (
    <div className="cd-metric">
      <i className={`ring c-${color}`}>
        <Icon />
      </i>
      <span>{label}</span>
      <b>{value}</b>
      <small className={tone}>{hint || '\u00a0'}</small>
    </div>
  )
}

export function DaysLeft({ value }) {
  const { t } = useTranslation()
  if (!value) return null
  const n = daysLeft(value)
  return <span className={n < 0 ? 'bad' : n <= 3 ? 'warn' : 'good'}>({n < 0 ? t('cust.daysOver', { n: -n }) : n === 0 ? t('cust.expiresToday') : t('cust.daysLeft', { n })})</span>
}

// ডিটেইলস পেজের উপরের কার্ড: কে, মোবাইল, ইউজারনেম; ডানে প্যাকেজ, মেয়াদ, বকেয়া ও অনলাইন
export default function ProfileBar({ customer, service }) {
  const { t } = useTranslation()
  const { data: network } = useServiceNetwork(service)
  const online = network?.is_online ?? service?.is_online
  const session = network?.session
  return (
    <section className="panel-card cd-bar">
      <div className="cd-face">
        <Face name={customer.name} size={92} />
        {online !== null && online !== undefined && <i className={online ? 'on' : ''} title={t(online ? 'net.online' : 'net.offline')} />}
      </div>
      <div className="cd-who">
        <div className="cd-name">
          <h2>{customer.name}</h2>
          <StatusTag status={customer.status} />
          {customer.reseller && <Tag variant="filled">{customer.reseller}</Tag>}
        </div>
        <div>
          {t('cust.code')}: <strong>{customer.code}</strong> <Copy text={customer.code} />
        </div>
        <div className="cd-contact">
          <span>
            <PhoneOutlined className="blue" /> <a href={`tel:${customer.mobile}`}>{customer.mobile}</a>{' '}
            <a href={whatsapp(customer.mobile)} target="_blank" rel="noreferrer" title={term('WhatsApp')} aria-label="WhatsApp" className="wa">
              <WhatsAppOutlined />
            </a>{' '}
            <MobileVerify customer={customer} />
          </span>
          {service?.username && (
            <span>
              <UserOutlined className="blue" /> {t(`pkg.types.${service.connection_type}`)}: <strong className="latin">{service.username}</strong> <Copy text={service.username} />
            </span>
          )}
        </div>
      </div>
      <div className="cd-metrics">
        <Metric icon={DashboardOutlined} color="blue" label={t('cust.package')} value={service?.package ?? '—'} hint={customer.services.length > 1 && t('cust.moreLines', { n: customer.services.length - 1 })} />
        <Metric icon={CalendarOutlined} color="purple" label={t('cust.expiry')} value={<DateText value={service?.expiry_at} withTime={false} />} hint={service?.expiry_at && <DaysLeft value={service.expiry_at} />} />
        <Metric icon={WalletOutlined} color="orange" label={t(customer.balance < 0 ? 'bill.advance' : 'cust.dueNow')} value={<Balance value={customer.balance} strong plain />} />
        <Metric
          icon={WifiOutlined}
          color={online ? 'green' : 'grey'}
          label={t(online ? 'net.online' : online === false ? 'net.offline' : 'net.line')}
          value={online ? (session?.ip ?? network?.last_ip ?? service.ip_address ?? '—') : network?.last_online_at ? dayjs(network.last_online_at).format('DD-MM-YYYY') : '—'}
          hint={online ? session && `(${duration(session.seconds, t)})` : online === false ? t('net.lastOnline') : service && t('cust.noRouter')}
          tone={online ? 'good' : ''}
        />
      </div>
    </section>
  )
}
