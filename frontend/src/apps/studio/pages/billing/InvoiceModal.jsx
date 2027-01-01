import { useState } from 'react'
import { Button, Form, InputNumber } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PrintModal from '@/components/PrintModal'
import Challan63 from '@/components/mushak/Challan63'
import { money } from '@/utils/money'
import { InvoiceBody } from './documents'
import ReasonDrawer from './ReasonDrawer'
import ShareButton from './ShareButton'

// বিলের বিস্তারিত: প্রিন্ট, মওকুফ (বড় অঙ্কে অনুমোদন), বাতিল। url দিলে সেখান থেকে (কাস্টমার পোর্টাল — শুধু দেখা ও প্রিন্ট)
export default function InvoiceModal({ id, url, start = null, autoPrint, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [action, setAction] = useState(start) // waive / cancel; start = তালিকা থেকে সরাসরি
  const [challan, setChallan] = useState(false) // মূসক-৬.৩ কর চালানপত্র
  const endpoint = url || `/studio/billing/invoices/${id}`
  const { data: inv, error } = useQuery({ queryKey: [endpoint, 'invoice'], queryFn: async () => (await api.get(endpoint)).data.data })
  const { data: settings } = useQuery({
    queryKey: ['studio', 'billing-settings'],
    queryFn: async () => (await api.get('/studio/billing/settings')).data.data,
    enabled: action === 'waive',
  })
  const open = !url && inv && (inv.status === 'unpaid' || inv.status === 'partial') && can('billing.manage')

  if (challan) {
    return <Challan63 url={`/studio/billing/invoices/${id}/challan`} onClose={() => setChallan(false)} />
  }

  if (action && inv) {
    const help =
      action === 'cancel'
        ? t('bill.cancelHelp', { due: money(inv.due) })
        : can('billing.approve')
          ? t('bill.waiveHelpApprover', { due: money(inv.due) })
          : t('bill.waiveHelp', { due: money(inv.due), limit: money(settings?.waiver_approval_above) })
    return (
      <ReasonDrawer
        title={`${t(`bill.${action}Invoice`)} — ${inv.number}`}
        help={help}
        request={(values) => api.post(`/studio/billing/invoices/${id}/${action}`, values)}
        onClose={() => (start ? onClose() : setAction(null))}
      >
        {action === 'waive' && (
          <Form.Item name="amount" label={t('bill.waived')} rules={[{ required: true, message: t('login.required') }]}>
            <InputNumber min={0.01} max={inv.due} precision={2} prefix="৳" style={{ width: '100%' }} />
          </Form.Item>
        )}
      </ReasonDrawer>
    )
  }

  return (
    <PrintModal
      title={t('bill.invoice')}
      autoPrint={autoPrint}
      loading={!inv}
      error={error}
      onClose={onClose}
      extra={
        !url && inv && inv.status !== 'cancelled' && [
          <ShareButton key="share" type="invoice" id={id} />,
          inv.challan_no && (
            <Button key="challan" onClick={() => setChallan(true)}>
              {t('acc.challanTitle')}
            </Button>
          ),
          open && inv.paid === 0 && (
            <Button key="cancel" danger onClick={() => setAction('cancel')}>
              {t('bill.cancelInvoice')}
            </Button>
          ),
          open && (
            <Button key="waive" onClick={() => setAction('waive')}>
              {t('bill.waiveInvoice')}
            </Button>
          ),
        ]
      }
    >
      {inv && <InvoiceBody inv={inv} />}
    </PrintModal>
  )
}
