import { Alert, Button, Card, Descriptions, Space, Table, Typography } from 'antd'
import { EnvironmentOutlined, PhoneOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import TicketFiles from '@/components/tickets/TicketFiles'
import { mapsUrl } from './constants'
import { term } from '@/utils/bangla'

// কোথায়, কার কাছে: ফোন ও ম্যাপের বাটন (Studio ও স্টাফ অ্যাপ)
export function ContactCard({ order }) {
  const { t } = useTranslation()
  const url = mapsUrl(order)
  const phones = [...new Set([order.contact_mobile, order.customer?.alt_mobile].filter(Boolean))]
  return (
    <Card size="small" title={t('field.where')}>
      {order.contact_name && <Typography.Text strong>{order.contact_name}</Typography.Text>}
      <div style={{ color: '#607D8B' }}>{[order.customer?.code, order.area].filter(Boolean).join(' · ')}</div>
      {order.address && <div style={{ margin: '4px 0', overflowWrap: 'anywhere' }}>{order.address}</div>}
      <Space wrap style={{ marginTop: 4 }}>
        {phones.map((m) => (
          <Button key={m} icon={<PhoneOutlined />} href={`tel:${m}`}>
            {m}
          </Button>
        ))}
        {url && (
          <Button icon={<EnvironmentOutlined />} href={url} target="_blank" rel="noopener noreferrer">
            {t(order.lat != null ? 'field.navigate' : 'field.findOnMap')}
          </Button>
        )}
      </Space>
      {order.customer?.services?.length > 0 && (
        <div style={{ marginTop: 8 }}>
          {order.customer.services.map((s) => (
            <div key={s.id}>
              {s.package} {s.username && `· ${s.username}`} <StatusTag status={s.status} />
            </div>
          ))}
        </div>
      )}
      {order.request?.package && (
        <div style={{ marginTop: 8 }}>
          {t('field.wantsPackage')}: {order.request.package}
        </div>
      )}
      {order.request?.note && <Alert style={{ marginTop: 8 }} type="info" title={order.request.note} />}
    </Card>
  )
}

export function MaterialsTable({ materials }) {
  const { t } = useTranslation()
  if (!materials?.length) return <Typography.Text type="secondary">{t('field.noMaterials')}</Typography.Text>
  return (
    <Table
      rowKey="id"
      size="small"
      pagination={false}
      dataSource={materials}
      columns={[
        { title: t('inv.product'), key: 'p', render: (_, m) => [m.product, m.serial].filter(Boolean).join(' · ') },
        { title: t('inv.quantity'), key: 'q', align: 'right', render: (_, m) => `${m.quantity} ${m.unit ?? ''}` },
      ]}
    />
  )
}

// check-in, ফল, OTP, কে শেষ করল
export function OrderResult({ order }) {
  const { t } = useTranslation()
  const r = order.result ?? {}
  const rows = [
    order.checkin_at && ['field.arrivedAt', <DateText key="a" value={order.checkin_at} />],
    order.checkin_lat != null && [
      'field.checkinPlace',
      <Typography.Link key="c" href={`https://www.google.com/maps/search/?api=1&query=${order.checkin_lat},${order.checkin_lng}`} target="_blank" rel="noopener noreferrer">
        {order.checkin_distance != null ? t('field.metersAway', { n: order.checkin_distance }) : t('field.seeOnMap')}
        {order.checkin_accuracy != null && ` (± ${order.checkin_accuracy} m)`}
      </Typography.Link>,
    ],
    r.feasible !== undefined && ['field.feasible', t(r.feasible ? 'field.feasibleYes' : 'field.feasibleNo')],
    r.cable_m !== undefined && ['field.cable', `${r.cable_m} ${term('m')}`],
    r.point && ['field.point', r.point],
    r.signal !== undefined && ['field.signal', `${r.signal} ${term('dBm')}`],
    order.completion_note && ['field.doneNote', order.completion_note],
    order.completed_at && ['field.completedAt', <span key="d"><DateText value={order.completed_at} /> · {order.completed_by}</span>],
    order.otp_skip && ['field.otpNot', order.otp_skip],
  ].filter(Boolean)
  if (!rows.length) return null
  return <Descriptions size="small" column={1} items={rows.map(([label, children]) => ({ key: label, label: t(label), children }))} />
}

export function PhotosCard({ order, base, children }) {
  const { t } = useTranslation()
  return (
    <Card size="small" title={`${t('field.photos')} (${order.photos.length})`}>
      <TicketFiles files={order.photos} base={base} />
      {!order.photos.length && !children && <Typography.Text type="secondary">{t('field.noPhotos')}</Typography.Text>}
      {children}
    </Card>
  )
}
