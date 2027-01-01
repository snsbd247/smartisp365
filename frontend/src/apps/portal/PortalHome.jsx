import { useNavigate } from 'react-router-dom'
import { Alert, Button, Card, Col, Collapse, Result, Row, Skeleton, Space, Statistic, Typography, theme } from 'antd'
import {
  CloudServerOutlined,
  CustomerServiceOutlined,
  DesktopOutlined,
  FileTextOutlined,
  LinkOutlined,
  PhoneOutlined,
  PlayCircleOutlined,
  RocketOutlined,
  SwapOutlined,
} from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateText from '@/components/DateText'
import NoticeBoard, { Marquee } from '@/components/NoticeBoard'
import LineChart from '@/components/LineChart'
import OnlineTag from '@/components/OnlineTag'
import StatusTag from '@/components/StatusTag'
import { formatBytes } from '@/utils/formatBytes'
import { money, speed } from '@/utils/money'
import { DOWN, UP } from '@/utils/network'
import WifiCodes from './WifiCodes'

const MEDIA_ICONS = { movie: <PlayCircleOutlined />, ftp: <CloudServerOutlined />, live_tv: <DesktopOutlined />, other: <LinkOutlined /> }

// মেয়াদ: কত দিন বাকি / শেষ
function Expiry({ service }) {
  const { t } = useTranslation()
  const { token } = theme.useToken()
  const until = service.temp_extend_until || service.expiry_at
  if (!until) return '—'
  const days = dayjs(until).startOf('day').diff(dayjs().startOf('day'), 'day')
  const color = days < 0 ? token.colorError : days <= 3 ? token.colorWarning : undefined
  return (
    <span>
      <DateText value={until} withTime={false} />{' '}
      <Typography.Text style={{ color, fontSize: 13 }}>
        ({days < 0 ? t('portal.expired') : days === 0 ? t('portal.expiresToday') : t('portal.daysLeft', { n: days })})
      </Typography.Text>
    </span>
  )
}

// গত ৩০ দিনে কত ডাটা চলেছে (রাউটার যুক্ত থাকলে)
function Usage({ days = [] }) {
  const { t } = useTranslation()
  const sum = (key) => days.reduce((total, d) => total + d[key], 0)
  if (!sum('up') && !sum('down')) return null
  return (
    <Collapse
      ghost
      size="small"
      style={{ margin: '4px -12px -8px' }}
      items={[
        {
          key: 'usage',
          label: t('portal.usage30', { total: formatBytes(sum('up') + sum('down')) }),
          children: (
            <LineChart
              points={days.map((d) => ({ label: dayjs(d.date).format('DD-MM'), up: d.up, down: d.down }))}
              format={formatBytes}
              series={[
                { key: 'down', name: t('net.download'), color: DOWN },
                { key: 'up', name: t('net.upload'), color: UP },
              ]}
            />
          ),
        },
      ]}
    />
  )
}

// প্যাকেজ আপগ্রেডের অফার — "আপগ্রেড করুন" চাপলে অনুরোধের ফর্ম প্যাকেজ বসানো অবস্থায় খোলে
function OfferCard({ offer, note }) {
  const { t } = useTranslation()
  const navigate = useNavigate()
  return (
    <Card
      size="small"
      style={{ marginBottom: 12, borderColor: '#1677ff' }}
      title={
        <Space>
          <RocketOutlined style={{ color: '#1677ff' }} />
          {t('offer.title')}
        </Space>
      }
    >
      <Typography.Paragraph type="secondary" style={{ fontSize: 13, marginBottom: 8 }}>
        {note || t('offer.help', { package: offer.package })}
      </Typography.Paragraph>
      {offer.packages.map((p) => (
        <div key={p.id} style={{ display: 'flex', justifyContent: 'space-between', gap: 8, alignItems: 'center', padding: '8px 0', borderTop: '1px solid #f0f0f0' }}>
          <div style={{ minWidth: 0 }}>
            <Typography.Text strong>{p.name}</Typography.Text>
            <div style={{ color: '#607D8B', fontSize: 13 }}>
              {speed(p.download_kbps)}
              {p.faster > 1 && ` · ${t('offer.faster', { times: p.faster })}`}
            </div>
            <div style={{ color: '#607D8B', fontSize: 13 }}>{t('offer.extra', { amount: money(p.extra) })}</div>
          </div>
          <Button type="primary" onClick={() => navigate(`/account/requests?line=${offer.service_id}&package=${p.id}`)}>
            {t('offer.take')}
          </Button>
        </div>
      ))}
    </Card>
  )
}

function ServiceCard({ service }) {
  const { t } = useTranslation()
  const p = service.package
  return (
    <Card size="small" style={{ marginBottom: 12 }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8, alignItems: 'flex-start' }}>
        <div style={{ minWidth: 0 }}>
          <Typography.Text strong style={{ fontSize: 16 }}>
            {p?.name || '—'}
          </Typography.Text>
          {p && (
            <div style={{ color: '#607D8B', fontSize: 13 }}>
              {speed(p.download_kbps)} · {money(service.monthly_fee)}/{t('portal.month')}
            </div>
          )}
        </div>
        <span style={{ textAlign: 'right' }}>
          <StatusTag status={service.status} />
          {service.status === 'active' && <OnlineTag online={service.is_online} />}
        </span>
      </div>
      <div style={{ marginTop: 8 }}>
        {t('portal.expiry')}: <Expiry service={service} />
      </div>
      {service.temp_extend_until && (
        <Typography.Text type="warning" style={{ fontSize: 13 }}>
          {t('portal.tempExtended')}
        </Typography.Text>
      )}
      {service.status === 'suspended' && (
        <Alert
          type="error"
          showIcon
          style={{ marginTop: 8 }}
          title={service.suspend_reason === 'due' ? t('portal.suspendedDue') : t('portal.suspended')}
        />
      )}
      <Usage days={service.usage} />
    </Card>
  )
}

// পোর্টাল হোম (UI.md §৫): স্ক্রল নোটিশ, কানেকশন ও মেয়াদ, বকেয়া, [এখনই পরিশোধ করুন], নোটিশ, মিডিয়া সার্ভার, হটলাইন
export default function PortalHome() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const { data, error } = useQuery({
    queryKey: ['customer', 'home'],
    queryFn: async () => (await api.get('/customer/home')).data.data,
    refetchInterval: 300_000,
  })

  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />

  const { customer, balance, services, company } = data
  const hotspot = customer.status === 'hotspot' // মাসিক লাইন নেই, শুধু WiFi কোড কেনে
  const hotline = company.hotline || company.phone

  return (
    <>
      <Marquee items={data.marquee} />
      {data.outages?.map((o) => (
        <Alert
          key={o.id}
          type={o.kind === 'planned' ? 'info' : 'warning'}
          showIcon
          style={{ marginBottom: 12 }}
          title={o.title}
          description={
            <>
              {o.message && <div style={{ whiteSpace: 'pre-line' }}>{o.message}</div>}
              {o.expected_at && (
                <div>
                  {t('outage.expected')}: <DateText value={o.expected_at} />
                </div>
              )}
            </>
          }
        />
      ))}
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('portal.greeting', { name: customer.name })}
      </Typography.Title>

      {(hotspot || data.wifi_codes > 0) && <WifiCodes customer={customer} />}

      {!hotspot && (<Card style={{ marginBottom: 12 }}>
        <Row gutter={[16, 16]} align="middle">
          <Col span={14}>
            <Statistic
              title={t(balance < 0 ? 'bill.advance' : 'portal.due')}
              value={money(Math.abs(balance))}
              styles={{ content: { color: balance > 0 ? '#C62828' : balance < 0 ? '#2E7D32' : undefined } }}
            />
          </Col>
          <Col span={10} style={{ textAlign: 'right' }}>
            <StatusTag status={customer.status} />
          </Col>
        </Row>
        <Button
          type="primary"
          size="large"
          block
          disabled={!data.online_payment}
          onClick={() => navigate('/account/pay')}
          style={{ marginTop: 12, height: 52 }}
        >
          {t(balance > 0 ? 'portal.payNow' : 'portal.payAdvance')}
        </Button>
        {!data.online_payment && (
          <Typography.Paragraph type="secondary" style={{ margin: '8px 0 0', fontSize: 13 }}>
            {t('portal.payOffline')}
          </Typography.Paragraph>
        )}
      </Card>)}

      {services.map((s) => (
        <ServiceCard key={s.id} service={s} />
      ))}

      {data.offers?.map((o) => (
        <OfferCard key={o.service_id} offer={o} note={data.offer_note} />
      ))}

      <Row gutter={12} style={{ marginBottom: 12 }}>
        {!hotspot && <Col span={12}>
          <Button block size="large" icon={<FileTextOutlined />} onClick={() => navigate('/account/bills')}>
            {t('portal.bills')}
            {data.open_invoices > 0 && ` (${data.open_invoices})`}
          </Button>
        </Col>}
        <Col span={hotspot ? 24 : 12}>
          <Button block size="large" icon={<CustomerServiceOutlined />} onClick={() => navigate('/account/support')}>
            {t('portal.support')}
            {data.open_tickets > 0 && ` (${data.open_tickets})`}
          </Button>
        </Col>
        {!hotspot && <Col span={24} style={{ marginTop: 12 }}>
          <Button block size="large" icon={<SwapOutlined />} onClick={() => navigate('/account/requests')}>
            {t('sreq.homeButton')}
            {data.open_requests > 0 && ` (${data.open_requests})`}
          </Button>
        </Col>}
      </Row>

      <NoticeBoard notices={data.notices} style={{ marginBottom: 12 }} />

      {data.media.length > 0 && (
        <Card title={t('portal.media')} style={{ marginBottom: 12 }} styles={{ body: { padding: 12 } }}>
          <Space wrap>
            {data.media.map((m) => (
              <Button key={m.id} icon={MEDIA_ICONS[m.type] || MEDIA_ICONS.other} href={m.url} target="_blank" rel="noopener noreferrer" title={m.note || undefined}>
                {m.name}
              </Button>
            ))}
          </Space>
          <Typography.Paragraph type="secondary" style={{ margin: '8px 0 0', fontSize: 12 }}>
            {t('portal.mediaHelp')}
          </Typography.Paragraph>
        </Card>
      )}

      {hotline && (
        <Button block size="large" icon={<PhoneOutlined />} href={`tel:${hotline}`}>
          {t('portal.hotline')}: {hotline}
        </Button>
      )}
    </>
  )
}
