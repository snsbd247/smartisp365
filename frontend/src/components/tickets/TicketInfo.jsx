import { Link } from 'react-router-dom'
import { Descriptions, Rate, Space } from 'antd'
import { useTranslation } from 'react-i18next'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import SlaText from './SlaText'

// টিকেটের তথ্য। customerBase = '/studio/customers' ইত্যাদি (না দিলে কাস্টমারের নামে লিংক হয় না)
export default function TicketInfo({ ticket, customerBase, column = 2 }) {
  const { t } = useTranslation()
  const c = ticket.customer
  const s = ticket.service
  const items = [
    c && {
      key: 'customer',
      label: t('ticket.customer'),
      span: column,
      children: (
        <div>
          {customerBase ? <Link to={`${customerBase}/${c.id}`}>{c.name}</Link> : c.name}
          <span style={{ marginInlineStart: 6 }}>{[c.code, c.mobile, c.alt_mobile].filter(Boolean).join(' · ')}</span>
          {c.address && <div style={{ fontSize: 12 }}>{c.address}</div>}
        </div>
      ),
    },
    s && {
      key: 'service',
      label: t('ticket.service'),
      children: (
        <Space size={4} wrap>
          {[s.package, s.username].filter(Boolean).join(' · ')}
          <StatusTag status={s.status} />
        </Space>
      ),
    },
    { key: 'area', label: t('cust.area'), children: c?.area || ticket.area || c?.zone || ticket.zone || '—' },
    { key: 'category', label: t('ticket.category'), children: ticket.category?.name || '—' },
    { key: 'source', label: t('ticket.source'), children: t(`ticket.sources.${ticket.source}`, ticket.source) },
    {
      key: 'assignee',
      label: t('ticket.assignee'),
      children: ticket.assignee ? (
        <>
          {ticket.assignee.name}
          {ticket.assigned_at && (
            <div style={{ fontSize: 12 }}>
              <DateText value={ticket.assigned_at} />
            </div>
          )}
        </>
      ) : (
        t('ticket.unassigned')
      ),
    },
    { key: 'created', label: t('ticket.openedAt'), children: <DateText value={ticket.created_at} /> },
    ticket.creator && { key: 'creator', label: t('ticket.openedBy'), children: ticket.creator },
    {
      key: 'sla',
      label: t('ticket.dueAt'),
      children: (
        <>
          <DateText value={ticket.sla_due_at} />
          <div>
            <SlaText ticket={ticket} />
          </div>
        </>
      ),
    },
    ticket.resolved_at && { key: 'resolved', label: t('ticket.resolvedAt'), children: <DateText value={ticket.resolved_at} /> },
    ticket.closed_at && { key: 'closed', label: t('ticket.closedAt'), children: <DateText value={ticket.closed_at} /> },
    ticket.rating && {
      key: 'rating',
      label: t('ticket.rating'),
      children: (
        <>
          <Rate disabled value={ticket.rating} style={{ fontSize: 14 }} />
          {ticket.rating_note && <div style={{ fontSize: 12 }}>{ticket.rating_note}</div>}
        </>
      ),
    },
  ].filter(Boolean)

  return <Descriptions size="small" bordered column={{ xs: 1, sm: column }} items={items} />
}
