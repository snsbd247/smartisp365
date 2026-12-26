import { useState } from 'react'
import { Alert, Progress, Segmented, Space } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PrintHeader from '@/components/PrintHeader'
import PrintModal from '@/components/PrintModal'
import { useStored } from '@/hooks/useStored'
import { InvoiceBody, ReceiptBody } from './documents'

const chunk = (list, n) => Array.from({ length: Math.ceil(list.length / n) }, (_, i) => list.slice(i * n, i * n + n))

// বাছা বিল বা রসিদ একসাথে প্রিন্ট; এক পাতায় ১, ২ বা ৪টা। type = invoice / payment
export default function BulkPrint({ type, rows, onClose }) {
  const { t } = useTranslation()
  const { base } = useAuth()
  const [perPage, setPerPage] = useStored('print:per-page', 2)
  const [done, setDone] = useState(0)
  const url = `${base}/billing/${type === 'invoice' ? 'invoices' : 'payments'}`
  const { data, error } = useQuery({
    queryKey: ['bulk-print', type, rows.map((r) => r.id)],
    staleTime: 0,
    gcTime: 0,
    retry: false,
    refetchOnWindowFocus: false,
    queryFn: async () => {
      const docs = []
      let next = 0
      const worker = async () => {
        while (next < rows.length) {
          const i = next++
          docs[i] = (await api.get(`${url}/${rows[i].id}`)).data.data
          setDone((n) => n + 1)
        }
      }
      await Promise.all([worker(), worker(), worker(), worker()])
      return docs
    },
  })
  const title = t(type === 'invoice' ? 'bill.invoice' : 'bill.receipt')

  return (
    <PrintModal
      title={`${title} (${rows.length})`}
      width={820}
      header={false}
      loading={!data}
      error={error}
      onClose={onClose}
      toolbar={
        <Space orientation="vertical" style={{ width: '100%' }}>
          <Space wrap>
            {t('list.perPage')}
            <Segmented value={perPage} onChange={setPerPage} options={[1, 2, 4]} />
          </Space>
          {!data && !error && <Progress percent={Math.round((Math.min(done, rows.length) / rows.length) * 100)} />}
          {data && perPage > 1 && <Alert type="info" showIcon title={t('list.perPageHelp')} />}
        </Space>
      }
    >
      {data &&
        chunk(data, perPage).map((page, i) => (
          <div key={i} className={`bulk-page bulk-page-${perPage}`}>
            {page.map((doc) => (
              <section key={doc.id} className="bulk-doc">
                <PrintHeader />
                <div className="bulk-title">{title}</div>
                {type === 'invoice' ? <InvoiceBody inv={doc} /> : <ReceiptBody p={doc} />}
              </section>
            ))}
          </div>
        ))}
    </PrintModal>
  )
}
