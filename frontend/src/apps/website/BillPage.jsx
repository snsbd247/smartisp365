import { useState } from 'react'
import { Link, useParams } from 'react-router-dom'
import { Button, Card, Result, Skeleton, Space } from 'antd'
import { PrinterOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { InvoiceBody, ReceiptBody } from '@/apps/studio/pages/billing/documents'
import PrintHeader from '@/components/PrintHeader'
import PrintModal from '@/components/PrintModal'
import { usePageTitle } from '@/hooks/usePageTitle'
import { money } from '@/utils/money'

// /b/{token}: WhatsApp বা SMS এ পাওয়া লিংক; লগিন ছাড়া একটা বিল বা রসিদ
export default function BillPage() {
  const { t } = useTranslation()
  const { token } = useParams()
  const [printing, setPrinting] = useState(false)
  const { data, error } = useQuery({
    queryKey: ['public-bill', token],
    queryFn: async () => (await api.get(`/public/bills/${encodeURIComponent(token)}`, { skipAuthEvent: true })).data.data,
    retry: false,
  })
  const bill = data?.type === 'invoice'
  const title = t(!data || bill ? 'bill.invoice' : 'bill.receipt')
  usePageTitle(title)
  const body = data && (bill ? <InvoiceBody inv={data.doc} /> : <ReceiptBody p={data.doc} />)

  return (
    <div style={{ maxWidth: 560, margin: '32px auto', padding: '0 16px' }}>
      <Card>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} subTitle={t('share.badLink')} />
        ) : !data ? (
          <Skeleton active />
        ) : (
          <>
            <PrintHeader />
            <div className="bulk-title">{title}</div>
            {body}
            <Space wrap style={{ width: '100%', justifyContent: 'center', marginTop: 16 }}>
              <Button size="large" icon={<PrinterOutlined />} onClick={() => setPrinting(true)}>
                {t('common.print')}
              </Button>
              {bill && data.doc.due > 0 && data.doc.status !== 'cancelled' && (
                <Link to={`/pay?code=${encodeURIComponent(data.doc.customer.code)}`}>
                  <Button size="large" type="primary">{t('share.pay', { amount: money(data.doc.due) })}</Button>
                </Link>
              )}
            </Space>
          </>
        )}
      </Card>
      {printing && (
        <PrintModal autoPrint title={title} onClose={() => setPrinting(false)}>
          {body}
        </PrintModal>
      )}
    </div>
  )
}
