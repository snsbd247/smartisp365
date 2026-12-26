import { useState } from 'react'
import { Button, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import CustomerCell from './CustomerCell'
import InvoiceModal from './InvoiceModal'

// বিলের তালিকা; customerId দিলে শুধু ওই কাস্টমারের
export default function InvoiceTable({ customerId, filters, toolbar }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [viewing, setViewing] = useState(null) // { id, start: waive / cancel, autoPrint }
  const columns = [
    {
      title: t('bill.invoiceNo'),
      dataIndex: 'number',
      render: (number, row) => (
        <Button type="link" style={{ padding: 0 }} onClick={() => setViewing({ id: row.id })}>
          {number}
        </Button>
      ),
    },
    !customerId && { title: t('menu.customers'), dataIndex: 'customer', render: (c) => <CustomerCell customer={c} /> },
    {
      title: t('bill.period'),
      key: 'period',
      render: (_, r) =>
        r.period_start ? (
          <>
            <DateText value={r.period_start} withTime={false} /> → <DateText value={r.period_end} withTime={false} />
          </>
        ) : (
          '—'
        ),
    },
    {
      title: t('bill.dueDate'),
      dataIndex: 'due_date',
      render: (v, r) => (
        <Typography.Text type={r.is_overdue ? 'danger' : undefined}>
          <DateText value={v} withTime={false} />
        </Typography.Text>
      ),
    },
    { title: t('bill.total'), dataIndex: 'total', align: 'right', render: money },
    { title: t('bill.paid'), dataIndex: 'paid', align: 'right', render: money },
    { title: t('bill.due'), dataIndex: 'due', align: 'right', render: money },
    { title: t('common.status'), dataIndex: 'status', render: (s) => <StatusTag status={s} /> },
    actionsColumn(t, (r) => {
      const open = can('billing.manage') && ['unpaid', 'partial'].includes(r.status)
      return (
        <RowActions
          onView={() => setViewing({ id: r.id })}
          onPrint={() => setViewing({ id: r.id, autoPrint: true })}
          more={[
            open && { key: 'waive', label: t('bill.waiveInvoice'), onClick: () => setViewing({ id: r.id, start: 'waive' }) },
            open && r.paid === 0 && { key: 'cancel', label: t('bill.cancelInvoice'), danger: true, onClick: () => setViewing({ id: r.id, start: 'cancel' }) },
          ]}
        />
      )
    }),
  ].filter(Boolean)

  return (
    <>
      <DataTable url="/studio/billing/invoices" queryKey={['studio', 'invoices']} filters={{ ...filters, customer_id: customerId }} toolbar={toolbar} columns={columns} />
      {viewing && <InvoiceModal {...viewing} onClose={() => setViewing(null)} />}
    </>
  )
}
