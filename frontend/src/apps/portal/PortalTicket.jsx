import { useState } from 'react'
import { useNavigate, useParams } from 'react-router-dom'
import { Alert, Button, Card, Input, Rate, Result, Skeleton, Space, Typography } from 'antd'
import { ArrowLeftOutlined, RedoOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import CommentBox from '@/components/tickets/CommentBox'
import MoveModal from '@/components/tickets/MoveModal'
import TicketFiles from '@/components/tickets/TicketFiles'
import TicketTimeline from '@/components/tickets/TicketTimeline'
import { isActiveTicket } from '@/components/tickets/constants'
import { useAction } from '@/hooks/useAction'

const FILES = '/customer/ticket-files'

// সমাধানের পর কাস্টমারের রেটিং (১–৫ তারা) ও মন্তব্য
function RateBox({ ticket }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const [rating, setRating] = useState(0)
  const [note, setNote] = useState('')
  const [saving, setSaving] = useState(false)

  if (ticket.rating) {
    return (
      <Card size="small" title={t('portal.yourRating')}>
        <Rate disabled value={ticket.rating} />
        {ticket.rating_note && <div style={{ marginTop: 4 }}>{ticket.rating_note}</div>}
      </Card>
    )
  }

  async function save() {
    setSaving(true)
    await run(() => api.post(`/customer/tickets/${ticket.id}/rating`, { rating, note: note.trim() || null }))
    setSaving(false)
  }

  return (
    <Card size="small" title={t('portal.rateTitle')}>
      <Rate value={rating} onChange={setRating} style={{ fontSize: 28 }} />
      <Input.TextArea rows={2} maxLength={500} value={note} onChange={(e) => setNote(e.target.value)} placeholder={t('portal.rateNote')} style={{ marginTop: 8 }} />
      <Button type="primary" disabled={!rating} loading={saving} onClick={save} style={{ marginTop: 8 }}>
        {t('portal.rateSubmit')}
      </Button>
    </Card>
  )
}

// পোর্টাল → অভিযোগের বিস্তারিত: অবস্থা, ইতিহাস, উত্তর, আবার খোলা, রেটিং
export default function PortalTicket() {
  const { id } = useParams()
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [reopening, setReopening] = useState(false)
  const { data: ticket, error } = useQuery({
    queryKey: ['customer', 'ticket', id],
    queryFn: async () => (await api.get(`/customer/tickets/${id}`)).data.data,
  })

  const back = (
    <Button type="text" icon={<ArrowLeftOutlined />} onClick={() => navigate('/account/support')} style={{ marginBottom: 8, paddingInline: 0 }}>
      {t('portal.support')}
    </Button>
  )
  if (error) return <>{back}<Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} /></>
  if (!ticket) return <Skeleton active />

  const active = isActiveTicket(ticket)

  return (
    <>
      {back}
      <Space orientation="vertical" size={12} style={{ width: '100%' }}>
        <Card styles={{ body: { padding: 16 } }}>
          <Space wrap size={4}>
            <Typography.Text strong>{ticket.number}</Typography.Text>
            <StatusTag status={ticket.status} />
            {ticket.category && <Typography.Text type="secondary">· {ticket.category.name}</Typography.Text>}
          </Space>
          <Typography.Title level={5} style={{ margin: '6px 0' }}>
            {ticket.subject}
          </Typography.Title>
          <Typography.Text type="secondary" style={{ fontSize: 13 }}>
            <DateText value={ticket.created_at} />
          </Typography.Text>
          {ticket.description && <div style={{ whiteSpace: 'pre-wrap', marginTop: 8, overflowWrap: 'anywhere' }}>{ticket.description}</div>}
          <TicketFiles files={ticket.files} base={FILES} />
          {active ? (
            <Alert type="info" showIcon style={{ marginTop: 12 }} title={t(ticket.status === 'in_progress' ? 'portal.workingOn' : 'portal.received')} />
          ) : (
            <Button icon={<RedoOutlined />} onClick={() => setReopening(true)} style={{ marginTop: 12 }}>
              {t('portal.stillProblem')}
            </Button>
          )}
        </Card>

        {!active && <RateBox ticket={ticket} />}

        {ticket.status !== 'closed' && (
          <Card size="small" title={t('portal.reply')}>
            <CommentBox url={`/customer/tickets/${id}/comments`} placeholder={t('portal.replyHint')} />
          </Card>
        )}

        <Card size="small" title={t('ticket.history')}>
          <TicketTimeline items={ticket.timeline} fileBase={FILES} />
        </Card>
      </Space>
      {reopening && <MoveModal ticket={ticket} to="open" url={`/customer/tickets/${id}/reopen`} onClose={() => setReopening(false)} />}
    </>
  )
}
