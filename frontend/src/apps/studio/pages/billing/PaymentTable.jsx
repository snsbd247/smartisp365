import { useState } from 'react'
import { Button, Tag, Typography } from 'antd'
import { MessageOutlined, PrinterOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import BulkPrint from './BulkPrint'
import CustomerCell from './CustomerCell'
import ReasonDrawer from './ReasonDrawer'
import ReceiptModal from './ReceiptModal'
import { useShare } from './useShare'

// পেমেন্টের তালিকা; customerId দিলে শুধু ওই কাস্টমারের
export default function PaymentTable({ customerId, filters, view, toolbar }) {
  const { t } = useTranslation()
  const { can, base } = useAuth()
  const [viewing, setViewing] = useState(null) // { id, autoPrint }
  const [voiding, setVoiding] = useState(null)
  const [printing, setPrinting] = useState(null) // একসাথে প্রিন্টের জন্য বাছা রসিদ
  const share = useShare()
  const columns = [
    {
      title: t('bill.receiptNo'),
      dataIndex: 'receipt_no',
      render: (number, row) => (
        <Button type="link" style={{ padding: 0 }} onClick={() => setViewing({ id: row.id })}>
          {number}
        </Button>
      ),
    },
    { title: t('bill.paidAt'), dataIndex: 'paid_at', render: (v) => <DateText value={v} /> },
    !customerId && { title: t('menu.customers'), dataIndex: 'customer', render: (c) => <CustomerCell customer={c} /> },
    { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v, r) => <Typography.Text delete={r.status === 'void'}>{money(v)}</Typography.Text> },
    {
      title: t('bill.method'),
      key: 'method',
      render: (_, r) => (
        <>
          {[t(`bill.methods.${r.method}`, r.method), r.reference].filter(Boolean).join(' · ')}
          {r.online && (
            <Tag color="blue" style={{ marginLeft: 6 }}>
              {t('bill.online')}
            </Tag>
          )}
        </>
      ),
    },
    { title: t('bill.collector'), dataIndex: 'collector', render: (v, r) => v || (r.online ? t('bill.onlineSelf') : '—') },
    { title: t('common.status'), dataIndex: 'status', render: (s) => <StatusTag status={s} label={t(`bill.paymentStatus.${s}`, s)} /> },
    actionsColumn(t, (r) => (
      <RowActions
        onView={() => setViewing({ id: r.id })}
        onPrint={() => setViewing({ id: r.id, autoPrint: true })}
        more={
          r.status === 'verified' && [
            ...share.itemsFor('payment', r.id),
            can('billing.manage') && { key: 'void', label: t('bill.voidPayment'), danger: true, onClick: () => setVoiding(r) },
          ]
        }
      />
    )),
  ].filter(Boolean)

  return (
    <>
      <DataTable
        url={`${base}/billing/payments`}
        queryKey={[base, 'payments']}
        filters={{ ...filters, customer_id: customerId }}
        view={view}
        title={t('menu.payments')}
        toolbar={toolbar}
        columns={columns}
        bulk={[
          { key: 'print', label: t('common.print'), icon: <PrinterOutlined />, open: (rows) => setPrinting(rows) },
          share.canSms && { key: 'sms', label: t('share.smsReceipt'), icon: <MessageOutlined />, help: t('share.smsHelp'), when: (r) => r.status === 'verified', each: (r) => share.smsEach('payment', r.id) },
        ]}
        summaryFor={(meta) => (
          <>
            {t('bill.totalReceived')}: <strong>{money(meta.amount)}</strong>
          </>
        )}
      />
      {printing && <BulkPrint type="payment" rows={printing} onClose={() => setPrinting(null)} />}
      {viewing && <ReceiptModal {...viewing} onClose={() => setViewing(null)} />}
      {voiding && (
        <ReasonDrawer
          title={`${t('bill.voidPayment')} — ${voiding.receipt_no}`}
          help={t('bill.voidHelp', { amount: money(voiding.amount) })}
          request={(values) => api.post(`/studio/billing/payments/${voiding.id}/void`, values)}
          onClose={() => setVoiding(null)}
        />
      )}
    </>
  )
}
