import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Segmented, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import Balance from '@/components/Balance'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'
import InvoiceModal from '../studio/pages/billing/InvoiceModal'
import ReceiptModal from '../studio/pages/billing/ReceiptModal'
import PagedList from './PagedList'

const TABS = ['invoices', 'payments', 'ledger']

function Line({ left, right, sub }) {
  return (
    <>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8, alignItems: 'center' }}>
        <div style={{ minWidth: 0 }}>{left}</div>
        <div style={{ textAlign: 'right', whiteSpace: 'nowrap' }}>{right}</div>
      </div>
      {sub && <div style={{ color: '#607D8B', fontSize: 13, marginTop: 2 }}>{sub}</div>}
    </>
  )
}

// পোর্টাল → বিল ও পেমেন্ট: বিল (প্রিন্ট), রসিদ (প্রিন্ট), লেজার
export default function PortalBills() {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const [invoice, setInvoice] = useState(null)
  const [payment, setPayment] = useState(null)
  const tab = TABS.includes(params.get('tab')) ? params.get('tab') : 'invoices'

  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('portal.bills')}
      </Typography.Title>
      <Segmented
        block
        value={tab}
        onChange={(v) => setParams(v === 'invoices' ? {} : { tab: v }, { replace: true })}
        options={[
          { value: 'invoices', label: t('menu.invoices') },
          { value: 'payments', label: t('bill.payments') },
          { value: 'ledger', label: t('bill.ledger') },
        ]}
        style={{ marginBottom: 12 }}
      />

      {tab === 'invoices' && (
        <PagedList
          url="/customer/invoices"
          empty={t('portal.noBills')}
          onItemClick={(i) => setInvoice(i.id)}
          renderItem={(i) => (
            <Line
              left={
                <>
                  <Typography.Text strong>{i.number}</Typography.Text> <StatusTag status={i.status} />
                </>
              }
              right={<Typography.Text strong>{money(i.total)}</Typography.Text>}
              sub={
                <>
                  <DateText value={i.created_at} withTime={false} />
                  {i.due > 0 && (
                    <Typography.Text type="danger" style={{ fontSize: 13 }}>
                      {' · '}
                      {t('bill.due')} {money(i.due)}
                    </Typography.Text>
                  )}
                </>
              }
            />
          )}
        />
      )}

      {tab === 'payments' && (
        <PagedList
          url="/customer/payments"
          empty={t('portal.noPayments')}
          onItemClick={(p) => setPayment(p.id)}
          renderItem={(p) => (
            <Line
              left={<Typography.Text strong>{p.receipt_no}</Typography.Text>}
              right={<Typography.Text strong type="success">{money(p.amount)}</Typography.Text>}
              sub={
                <>
                  <DateText value={p.paid_at} /> · {t(`bill.methods.${p.method}`, p.method)}
                </>
              }
            />
          )}
        />
      )}

      {tab === 'ledger' && (
        <PagedList
          url="/customer/ledger"
          empty={t('bill.noEntries')}
          renderItem={(e) => (
            <Line
              left={<span>{e.note || t(`bill.txTypes.${e.type}`, e.type)}</span>}
              right={
                e.debit > 0 ? (
                  <Typography.Text type="danger">+ {money(e.debit)}</Typography.Text>
                ) : (
                  <Typography.Text type="success">- {money(e.credit)}</Typography.Text>
                )
              }
              sub={
                <>
                  <DateText value={e.created_at} /> · {t('bill.balance')}: <Balance value={e.balance_after} />
                </>
              }
            />
          )}
        />
      )}

      {invoice && <InvoiceModal id={invoice} url={`/customer/invoices/${invoice}`} onClose={() => setInvoice(null)} />}
      {payment && <ReceiptModal id={payment} url={`/customer/payments/${payment}`} onClose={() => setPayment(null)} />}
    </>
  )
}
