import { Badge, Space, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import { isActiveOrder } from '@/components/field/constants'
import StatusTag from '@/components/StatusTag'
import { OrderFlags, ScheduleText, UrgentTag, WorkTypeTag } from '@/components/field/tags'
import LoadThen from '@/components/LoadThen'
import PrintDoc from '@/components/PrintDoc'
import RowActions from '@/components/RowActions'
import { actionsColumn } from '@/utils/actionsColumn'
import { useState } from 'react'
import WorkOrderForm from './WorkOrderForm'

// কাজের তালিকা (Studio, কাস্টমারের প্রোফাইল)
export default function WorkOrderTable({ filters, view, toolbar, onOpen, hide = [] }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [open, setOpen] = useState(null) // { type: edit / print, id }
  return (
    <>
      <DataTable
        url="/studio/work-orders"
        queryKey={['studio', 'work-orders']}
        filters={filters}
        view={view}
        title={t('menu.workOrders')}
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
          actionsColumn(t, (r) => (
            <RowActions
              onView={() => onOpen(r)}
              onEdit={can('field.manage') && isActiveOrder(r) && (() => setOpen({ type: 'edit', id: r.id }))}
              onPrint={() => setOpen({ type: 'print', id: r.id })}
            />
          )),
        ].filter(Boolean)}
      />
      {open?.type === 'edit' && (
        <LoadThen url={`/studio/work-orders/${open.id}`} onClose={() => setOpen(null)}>
          {(order) => <WorkOrderForm order={order} onClose={() => setOpen(null)} />}
        </LoadThen>
      )}
      {open?.type === 'print' && (
        <PrintDoc
          title={t('field.jobSheet')}
          url={`/studio/work-orders/${open.id}`}
          onClose={() => setOpen(null)}
          signs={[t('cust.customerSign'), t('field.workerSign')]}
          build={(o) => ({
            rows: [
              [t('field.order'), o.number, true],
              [t('common.type'), t(`field.types.${o.type}`)],
              [t('common.status'), t(`field.st.${o.status}`)],
              [t('field.when'), o.completed_at ? <DateText key="d" value={o.completed_at} /> : <ScheduleText key="s" order={o} />],
              [t('ticket.assignee'), o.assignee?.name],
              [t('ticket.customer'), o.customer ? `${o.contact_name || o.customer.name} (${o.customer.code})` : o.contact_name],
              [t('login.mobile'), o.contact_mobile],
              [t('portal.address'), [o.address, o.area].filter(Boolean).join(', ')],
            ],
            note: [o.title, o.note ?? o.description].filter(Boolean).join('\n\n'),
          })}
        />
      )}
    </>
  )
}
