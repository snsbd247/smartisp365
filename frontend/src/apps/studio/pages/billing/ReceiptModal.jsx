import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PrintModal from '@/components/PrintModal'
import { ReceiptBody } from './documents'
import ShareButton from './ShareButton'

// টাকা জমার রসিদ। url না দিলে এই প্যানেলের /billing/payments/{id} (স্টাফ অ্যাপ নিজের url দেয়)
export default function ReceiptModal({ id, url, autoPrint, onClose }) {
  const { t } = useTranslation()
  const { base } = useAuth()
  const endpoint = url || `${base}/billing/payments/${id}`
  const { data: p, error } = useQuery({ queryKey: [base, 'payment', id], queryFn: async () => (await api.get(endpoint)).data.data })
  return (
    <PrintModal autoPrint={autoPrint} title={t('bill.receipt')} loading={!p} error={error} onClose={onClose} extra={!url && p?.status === 'verified' && <ShareButton key="share" type="payment" id={id} />}>
      {p && <ReceiptBody p={p} />}
    </PrintModal>
  )
}
