import { Badge, Space, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import { OrderFlags, ScheduleText, UrgentTag, WorkTypeTag } from '@/components/field/tags'

// কাজের তালিকা (Studio, কাস্টমারের প্রোফাইল)
export default function WorkOrderTable({ filters, toolbar, onOpen, hide = [] }) {
  const { t } = useTranslation()
  return (
    <DataTable
      url="/studio/work-orders"
      queryKey={['studio', 'work-orders']}
      filters={filters}
      toolbar={toolbar}
      columns={[
        {
          title: t('field.order'),
          key: 'o',
          render: (_, r) => (
            <div style={{ minWidth: 190, maxWidth: 320 }}>
              <Space size={4} wrap>
                <Typography.Link strong onClick={() => onOpen(r)}>
                  {r.number}
                </Typography.Link>
                <UrgentTag order={r} />
              </Space>
              <div style={{ whiteSpace: 'normal' }}>{r.title}</div>
            </div>
          ),
        },
        { title: t('common.type'), dataIndex: 'type', render: (v) => <WorkTypeTag type={v} /> },
        !hide.includes('contact') && {
          title: t('field.where'),
          key: 'w',
          render: (_, r) => (
            <div style={{ maxWidth: 260, whiteSpace: 'normal' }}>
              {r.contact_name}
              {r.contact_mobile && (
                <>
                  {' '}
                  <a href={`tel:${r.contact_mobile}`}>{r.contact_mobile}</a>
                </>
              )}
              <div style={{ fontSize: 12, opacity: 0.75 }}>{[r.address, r.area].filter(Boolean).join(', ')}</div>
            </div>
          ),
        },
        { title: t('ticket.assignee'), key: 'a', render: (_, r) => r.assignee?.name ?? <Badge status="warning" text={t('ticket.unassigned')} /> },
        { title: t('field.when'), key: 's', render: (_, r) => (r.completed_at ? <DateText value={r.completed_at} /> : <ScheduleText order={r} />) },
        {
          title: t('common.status'),
          key: 'st',
          render: (_, r) => (
            <Space wrap size={[0, 4]} style={{ maxWidth: 280 }}>
              <StatusTag status={r.status} label={t(`field.st.${r.status}`)} />
              <OrderFlags order={r} />
            </Space>
          ),
        },
      ].filter(Boolean)}
    />
  )
}
