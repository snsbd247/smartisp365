import { Badge, Space, Typography } from 'antd'
import { MessageOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import PriorityTag from '@/components/tickets/PriorityTag'
import SlaText from '@/components/tickets/SlaText'
import CustomerCell from '../billing/CustomerCell'

// টিকেটের তালিকা (Studio, কাস্টমারের প্রোফাইল, রিসেলার একই টেবিল)। hide = ['customer', 'assignee'] ইত্যাদি
export default function TicketTable({ url, queryKey, filters, toolbar, onOpen, hide = [] }) {
  const { t } = useTranslation()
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
  ].filter(Boolean)

  return <DataTable url={url} queryKey={queryKey} filters={filters} toolbar={toolbar} columns={columns} />
}
