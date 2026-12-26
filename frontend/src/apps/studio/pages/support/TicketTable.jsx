import { Badge, Space, Typography } from 'antd'
import { MessageOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import LoadThen from '@/components/LoadThen'
import PrintDoc from '@/components/PrintDoc'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { isActiveTicket } from '@/components/tickets/constants'
import PriorityTag from '@/components/tickets/PriorityTag'
import SlaText from '@/components/tickets/SlaText'
import { actionsColumn } from '@/utils/actionsColumn'
import CustomerCell from '../billing/CustomerCell'
import { useState } from 'react'
import TicketFormDrawer from './TicketFormDrawer'

// টিকেটের তালিকা (Studio, কাস্টমারের প্রোফাইল, রিসেলার একই টেবিল)। hide = ['customer', 'assignee'] ইত্যাদি
export default function TicketTable({ url, queryKey, filters, view, toolbar, onOpen, hide = [] }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [open, setOpen] = useState(null) // { type: edit / print, id }
  const columns = [
    {
      title: t('ticket.ticket'),
      key: 'ticket',
      render: (_, r) => (
        <div style={{ minWidth: 200, maxWidth: 340 }}>
          <Typography.Link strong onClick={() => onOpen(r)}>
            {r.number}
          </Typography.Link>
          {r.comments_count > 0 && (
            <Space size={2} style={{ marginInlineStart: 8, fontSize: 12, color: 'inherit' }}>
              <MessageOutlined />
              {r.comments_count}
            </Space>
          )}
          <div style={{ whiteSpace: 'normal' }}>{r.subject}</div>
        </div>
      ),
    },
    !hide.includes('customer') && { title: t('ticket.customer'), key: 'customer', render: (_, r) => <CustomerCell customer={r.customer} /> },
    { title: t('cust.area'), dataIndex: 'area', render: (v) => v || '—' },
    { title: t('ticket.category'), key: 'category', render: (_, r) => r.category?.name || '—' },
    { title: t('ticket.priority'), dataIndex: 'priority', render: (v) => <PriorityTag priority={v} /> },
    { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v} /> },
    !hide.includes('assignee') && {
      title: t('ticket.assignee'),
      key: 'assignee',
      render: (_, r) => r.assignee?.name ?? <Badge status="warning" text={t('ticket.unassigned')} />,
    },
    { title: t('ticket.sla.title'), key: 'sla', render: (_, r) => <SlaText ticket={r} /> },
    { title: t('ticket.openedAt'), dataIndex: 'created_at', render: (v) => <DateText value={v} /> },
    actionsColumn(t, (r) => (
      <RowActions
        onView={() => onOpen(r)}
        onEdit={can('tickets.manage') && isActiveTicket(r) && (() => setOpen({ type: 'edit', id: r.id }))}
        onPrint={() => setOpen({ type: 'print', id: r.id })}
      />
    )),
  ].filter(Boolean)

  return (
    <>
      <DataTable url={url} queryKey={queryKey} filters={filters} view={view} title={t('menu.tickets')} toolbar={toolbar} columns={columns} />
      {open?.type === 'edit' && (
        <LoadThen url={`${url}/${open.id}`} onClose={() => setOpen(null)}>
          {(ticket) => <TicketFormDrawer ticket={ticket} onClose={() => setOpen(null)} />}
        </LoadThen>
      )}
      {open?.type === 'print' && (
        <PrintDoc
          title={t('ticket.ticket')}
          url={`${url}/${open.id}`}
          onClose={() => setOpen(null)}
          build={(r) => ({
            rows: [
              [t('ticket.ticket'), r.number, true],
              [t('ticket.openedAt'), <DateText key="d" value={r.created_at} />],
              [t('ticket.customer'), r.customer && `${r.customer.name} (${r.customer.code})`],
              [t('login.mobile'), r.customer?.mobile],
              [t('cust.area'), r.area],
              [t('ticket.category'), r.category?.name],
              [t('ticket.priority'), t(`ticket.priorities.${r.priority}`)],
              [t('common.status'), t(`status.${r.status}`)],
              [t('ticket.assignee'), r.assignee?.name],
            ],
            note: [r.subject, r.description].filter(Boolean).join('\n\n'),
          })}
        />
      )}
    </>
  )
}
