import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Button, Card, Drawer, Input, Rate, Result, Select, Skeleton, Space, Typography } from 'antd'
import { EditOutlined, ToolOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import StatusTag from '@/components/StatusTag'
import CommentBox from '@/components/tickets/CommentBox'
import MoveModal from '@/components/tickets/MoveModal'
import PriorityTag from '@/components/tickets/PriorityTag'
import TicketFiles from '@/components/tickets/TicketFiles'
import TicketInfo from '@/components/tickets/TicketInfo'
import TicketTimeline from '@/components/tickets/TicketTimeline'
import { assigneeOptions, isActiveTicket, moveLabel } from '@/components/tickets/constants'
import { useAction } from '@/hooks/useAction'
import { useTicketOptions } from '@/hooks/useTickets'
import TicketFormDrawer from './TicketFormDrawer'
import WorkOrderForm from './WorkOrderForm'

const FILES = '/studio/ticket-files'

// টিকেটের বিস্তারিত: দায়িত্ব দেওয়া, অবস্থা বদল, রেটিং, ইতিহাস ও মন্তব্য
export default function TicketDrawer({ id, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { run } = useAction()
  const manage = can('tickets.manage')
  const [moving, setMoving] = useState(null)
  const [editing, setEditing] = useState(false)
  const [sending, setSending] = useState(false)
  const navigate = useNavigate()
  const { data: ticket, error } = useQuery({
    queryKey: ['studio', 'ticket', id],
    queryFn: async () => (await api.get(`/studio/tickets/${id}`)).data.data,
  })
  const { data: options } = useTicketOptions()

  const moves = ticket ? (options?.moves?.[ticket.status] ?? []) : []
  const people = ticket ? assigneeOptions(options?.assignees, t, ticket.branch_id) : []
  // বর্তমান দায়িত্বপ্রাপ্ত তালিকায় না থাকলেও (বন্ধ ইউজার) নাম দেখাবে
  if (ticket?.assignee && !people.some((g) => g.options.some((o) => o.value === ticket.assignee.id))) {
    people.push({ value: ticket.assignee.id, label: ticket.assignee.name })
  }
  const canSend = !!ticket && isActiveTicket(ticket) && can('field.manage')
  const assign = (assigned_to) => run(() => api.post(`/studio/tickets/${id}/assign`, { assigned_to: assigned_to ?? null }))

  return (
    <Drawer
      open
      size={Math.min(760, window.innerWidth)}
      onClose={onClose}
      title={ticket ? `${t('ticket.ticket')} ${ticket.number}` : t('ticket.ticket')}
      extra={
        manage &&
        ticket && (
          <Button icon={<EditOutlined />} onClick={() => setEditing(true)}>
            {t('common.edit')}
          </Button>
        )
      }
    >
      {error ? (
        <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} />
      ) : !ticket ? (
        <Skeleton active />
      ) : (
        <Space orientation="vertical" size={16} style={{ width: '100%' }}>
          <div>
            <Typography.Title level={5} style={{ marginTop: 0, marginBottom: 6 }}>
              {ticket.subject}
            </Typography.Title>
            <Space wrap size={[4, 4]}>
              <StatusTag status={ticket.status} />
              <PriorityTag priority={ticket.priority} />
            </Space>
          </div>

          {manage && (
            <Card size="small">
              <Space wrap>
                <Typography.Text>{t('ticket.assignTo')}:</Typography.Text>
                <Select
                  allowClear
                  showSearch={{ optionFilterProp: 'label' }}
                  style={{ width: 260 }}
                  placeholder={t('ticket.unassigned')}
                  value={ticket.assignee?.id}
                  onChange={assign}
                  options={people}
                />
              </Space>
              {(moves.length > 0 || canSend) && (
                <Space wrap style={{ display: 'flex', marginTop: 10 }}>
                  {moves.map((to) => (
                    <Button key={to} type={to === 'resolved' ? 'primary' : 'default'} onClick={() => setMoving(to)}>
                      {moveLabel(ticket.status, to, t)}
                    </Button>
                  ))}
                  {canSend && (
                    <Button icon={<ToolOutlined />} onClick={() => setSending(true)}>
                      {t('field.sendWorker')}
                    </Button>
                  )}
                </Space>
              )}
            </Card>
          )}

          <TicketInfo ticket={ticket} customerBase="/studio/customers" />

          {(ticket.description || ticket.files.length > 0) && (
            <Card size="small" title={t('ticket.description')}>
              {ticket.description && <div style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{ticket.description}</div>}
              <TicketFiles files={ticket.files} base={FILES} />
            </Card>
          )}

          {manage && !isActiveTicket(ticket) && <RatingCard key={ticket.rated_at ?? 'new'} ticket={ticket} />}

          <Card size="small" title={t('ticket.history')}>
            <TicketTimeline items={ticket.timeline} fileBase={FILES} />
          </Card>

          {manage && (
            <Card size="small" title={t('ticket.addComment')}>
              <CommentBox url={`/studio/tickets/${id}/comments`} canPublic />
            </Card>
          )}
        </Space>
      )}
      {moving && <MoveModal ticket={ticket} to={moving} url={`/studio/tickets/${id}/status`} onClose={() => setMoving(null)} />}
      {sending && <WorkOrderForm ticket={ticket} onClose={() => setSending(false)} onCreated={(o) => navigate(`/studio/support/work-orders?id=${o.id}`)} />}
      {editing && <TicketFormDrawer ticket={ticket} onClose={() => setEditing(false)} />}
    </Drawer>
  )
}

// সমাধানের পরে কাস্টমারের মতামত (ফোনে জেনে অফিস থেকে লেখা; পোর্টাল চালু হলে কাস্টমার নিজে দেবে)
function RatingCard({ ticket }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const [rating, setRating] = useState(ticket.rating ?? 0)
  const [note, setNote] = useState(ticket.rating_note ?? '')
  const [saving, setSaving] = useState(false)

  async function save() {
    setSaving(true)
    await run(() => api.post(`/studio/tickets/${ticket.id}/rating`, { rating, note: note.trim() || null }))
    setSaving(false)
  }

  return (
    <Card size="small" title={t('ticket.rateTitle')}>
      <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
        {t('ticket.rateHelp')}
      </Typography.Paragraph>
      <Space wrap>
        <Rate value={rating} onChange={setRating} />
        <Input style={{ width: 260 }} maxLength={500} placeholder={t('ticket.rateNote')} value={note} onChange={(e) => setNote(e.target.value)} />
        <Button type="primary" disabled={!rating} loading={saving} onClick={save}>
          {t('common.save')}
        </Button>
      </Space>
    </Card>
  )
}
