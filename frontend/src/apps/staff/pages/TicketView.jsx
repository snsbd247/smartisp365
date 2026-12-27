import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Button, Card, Descriptions, Result, Skeleton, Space, Typography } from 'antd'
import { ArrowLeftOutlined, CheckOutlined, PhoneOutlined, PlayCircleOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import CommentBox from '@/components/tickets/CommentBox'
import MoveModal from '@/components/tickets/MoveModal'
import PriorityTag from '@/components/tickets/PriorityTag'
import SlaText from '@/components/tickets/SlaText'
import TicketFiles from '@/components/tickets/TicketFiles'
import TicketTimeline from '@/components/tickets/TicketTimeline'

const FILES = '/staff/ticket-files'

// স্টাফ → টিকেট: কাস্টমারকে ফোন, ঠিকানা, কাজ শুরু ও শেষ (কী করা হলো লিখে), ছবি ও মন্তব্য
export default function TicketView() {
  const { id } = useParams()
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [moving, setMoving] = useState(null)
  const { data: ticket, error } = useQuery({
    queryKey: ['staff', 'ticket', id],
    queryFn: async () => (await api.get(`/staff/tickets/${id}`)).data.data,
  })

  if (error) return <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} />
  if (!ticket) return <Skeleton active />

  const c = ticket.customer
  const s = ticket.service
  const active = ['open', 'in_progress'].includes(ticket.status)

  return (
    <>
      <Button type="text" icon={<ArrowLeftOutlined />} onClick={() => navigate('/staff/home')} style={{ marginBottom: 8, paddingInline: 0 }}>
        {t('staff.tasks')}
      </Button>
      <Card styles={{ body: { padding: 16 } }}>
        <Space wrap size={4}>
          <Typography.Text strong>{ticket.number}</Typography.Text>
          <StatusTag status={ticket.status} />
          <PriorityTag priority={ticket.priority} />
        </Space>
        <Typography.Title level={5} style={{ margin: '6px 0' }}>
          {ticket.subject}
        </Typography.Title>
        <SlaText ticket={ticket} />
        {ticket.description && <div style={{ whiteSpace: 'pre-wrap', marginTop: 8, overflowWrap: 'anywhere' }}>{ticket.description}</div>}
        <TicketFiles files={ticket.files} base={FILES} />
        {active && (
          <Space orientation="vertical" style={{ width: '100%', marginTop: 16 }}>
            {ticket.status === 'open' && (
              <Button size="large" block icon={<PlayCircleOutlined />} onClick={() => setMoving('in_progress')}>
                {t('ticket.moves.in_progress')}
              </Button>
            )}
            <Button type="primary" size="large" block icon={<CheckOutlined />} onClick={() => setMoving('resolved')}>
              {t('staff.workDone')}
            </Button>
          </Space>
        )}
      </Card>

      {c && (
        <Card title={t('ticket.customer')} style={{ marginTop: 16 }} styles={{ body: { padding: 16 } }}>
          <Typography.Text strong style={{ fontSize: 16 }}>
            {c.name}
          </Typography.Text>
          <div style={{ color: '#607D8B' }}>{[c.code, c.area, c.zone].filter(Boolean).join(' · ')}</div>
          {c.address && <div style={{ margin: '6px 0' }}>{c.address}</div>}
          <Space wrap style={{ marginTop: 4 }}>
            {[c.mobile, c.alt_mobile].filter(Boolean).map((m) => (
              <Button key={m} icon={<PhoneOutlined />} href={`tel:${m}`}>
                {m}
              </Button>
            ))}
          </Space>
          {s && (
            <Descriptions
              size="small"
              column={1}
              style={{ marginTop: 12 }}
              items={[
                { key: 'p', label: t('cust.package'), children: s.package || '—' },
                { key: 'u', label: t('cust.username'), children: s.username ? <span className="latin">{s.username}</span> : '—' },
                { key: 's', label: t('common.status'), children: <StatusTag status={s.status} /> },
                { key: 'e', label: t('cust.expiry'), children: <DateText value={s.expiry_at} /> },
              ]}
            />
          )}
        </Card>
      )}
      {!c && ticket.area && (
        <Card style={{ marginTop: 16 }} styles={{ body: { padding: 16 } }}>
          {t('cust.area')}: {ticket.area}
        </Card>
      )}

      <Card title={t('ticket.addComment')} style={{ marginTop: 16 }} styles={{ body: { padding: 16 } }}>
        <CommentBox url={`/staff/tickets/${id}/comments`} placeholder={t('staff.commentPlaceholder')} />
      </Card>
      <Card title={t('ticket.history')} style={{ marginTop: 16 }} styles={{ body: { padding: 16 } }}>
        <TicketTimeline items={ticket.timeline} fileBase={FILES} />
      </Card>
      {moving && <MoveModal ticket={ticket} to={moving} url={`/staff/tickets/${id}/status`} onClose={() => setMoving(null)} />}
    </>
  )
}
