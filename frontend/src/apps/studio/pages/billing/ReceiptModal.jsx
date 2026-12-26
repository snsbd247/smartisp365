import { Divider } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DateText from '@/components/DateText'
import PrintModal from '@/components/PrintModal'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'
import PrintRows from './PrintRows'

// টাকা জমার রসিদ। url না দিলে এই প্যানেলের /billing/payments/{id} (স্টাফ অ্যাপ নিজের url দেয়)
export default function ReceiptModal({ id, url, autoPrint, onClose }) {
  const { t } = useTranslation()
  const { base } = useAuth()
  const endpoint = url || `${base}/billing/payments/${id}`
  const { data: p, error } = useQuery({ queryKey: [base, 'payment', id], queryFn: async () => (await api.get(endpoint)).data.data })
  return (
    <PrintModal autoPrint={autoPrint} title={t('bill.receipt')} loading={!p} error={error} onClose={onClose}>
      {p && (
        <>
          <PrintRows
            rows={[
              [t('bill.receiptNo'), p.receipt_no, true],
              [t('bill.paidAt'), <DateText key="d" value={p.paid_at} />],
              [t('menu.customers'), `${p.customer.name} (${p.customer.code})`],
              [t('login.mobile'), p.customer.mobile],
              [t('bill.method'), [t(`bill.methods.${p.method}`, p.method), p.reference].filter(Boolean).join(' · ')],
              [t('bill.collector'), p.collector],
              p.status === 'void' ? [t('common.status'), <StatusTag key="s" status="void" />] : ['', null],
              [t('bill.reason'), p.void_reason],
            ]}
          />
          <Divider style={{ margin: '8px 0' }} />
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
          <Divider style={{ margin: '8px 0' }} />
          <PrintRows
            rows={[
              [t('bill.received'), money(p.amount), true],
              [t(p.customer.balance < 0 ? 'bill.currentAdvance' : 'bill.currentDue'), <Balance key="b" value={p.customer.balance} />],
            ]}
          />
        </>
      )}
    </PrintModal>
  )
}
