import { Divider } from 'antd'
import { useTranslation } from 'react-i18next'
import Balance from '@/components/Balance'
import DateText from '@/components/DateText'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'
import PrintRows from './PrintRows'
import { term } from '@/utils/bangla'

const line = <Divider style={{ margin: '8px 0' }} />

// একটা বিলের কাগজ: একটা একটা দেখা, একসাথে অনেকগুলো প্রিন্ট আর কাস্টমারের লিংক, সবখানে একই
export function InvoiceBody({ inv }) {
  const { t } = useTranslation()
  return (
    <>
      <PrintRows
        rows={[
          [t('bill.invoiceNo'), inv.number, true],
          [t('bill.invoiceDate'), <DateText key="c" value={inv.created_at} withTime={false} />],
          [t('bill.dueDate'), <DateText key="d" value={inv.due_date} withTime={false} />],
          [t('ticket.customer'), `${inv.customer.name} (${inv.customer.code})`],
          [t('login.mobile'), inv.customer.mobile],
          [t('portal.address'), inv.customer.address],
          [t('common.status'), <StatusTag key="s" status={inv.status} />],
          [t('cust.notes'), inv.note],
        ]}
      />
      {line}
      <PrintRows rows={inv.items.map((i) => [i.description, money(i.amount)])} />
      {line}
      <PrintRows
        rows={[
          [t('bill.subtotal'), inv.total !== inv.subtotal && money(inv.subtotal)],
          [t('bill.discount'), inv.discount > 0 && `- ${money(inv.discount)}`],
          [t('bill.waived'), inv.waived > 0 && `- ${money(inv.waived)}`],
          [term('VAT'), inv.vat > 0 && money(inv.vat)],
          [t('bill.total'), money(inv.total), true],
          ...inv.payments.map((p, i) => [
            <span key={p.id + i}>
              {t('bill.paid')} · {p.receipt_no} · <DateText value={p.paid_at} withTime={false} />
            </span>,
            money(p.amount),
          ]),
          [t('bill.due'), money(inv.due), true],
        ]}
      />
    </>
  )
}

// টাকা জমার রসিদের কাগজ
export function ReceiptBody({ p }) {
  const { t } = useTranslation()
  const { balance } = p.customer
  return (
    <>
      <PrintRows
        rows={[
          [t('bill.receiptNo'), p.receipt_no, true],
          [t('bill.paidAt'), <DateText key="d" value={p.paid_at} />],
          [t('ticket.customer'), `${p.customer.name} (${p.customer.code})`],
          [t('login.mobile'), p.customer.mobile],
          [
            t('bill.method'),
            <span key="m">
              {t(`bill.methods.${p.method}`, p.method)}
              {p.reference && <> · <span className="latin">{p.reference}</span></>}
            </span>,
          ],
          [t('bill.collector'), p.collector],
          p.status === 'void' ? [t('common.status'), <StatusTag key="s" status="void" />] : ['', null],
          [t('bill.reason'), p.void_reason],
        ]}
      />
      {line}
      <PrintRows
        rows={[
          ...p.invoices.map((i) => [
            <span key={i.number}>
              {i.number}
              <div style={{ fontSize: 12 }}>{i.description}</div>
            </span>,
            money(i.amount),
          ]),
          p.unallocated > 0 ? [t('bill.keptAsAdvance'), money(p.unallocated)] : ['', null],
        ]}
      />
      {line}
      <PrintRows
        rows={[
          [t('bill.received'), money(p.amount), true],
          balance !== undefined ? [t(balance < 0 ? 'bill.currentAdvance' : 'bill.currentDue'), <Balance key="b" value={balance} />] : ['', null],
        ]}
      />
    </>
  )
}
