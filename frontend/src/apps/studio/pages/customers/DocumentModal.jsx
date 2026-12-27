import { Modal, Result, Skeleton } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'

// KYC কাগজ খুলে দেখা; প্রতিবার দেখা অডিট লগে যায়
export default function DocumentModal({ doc, onClose }) {
  const { t } = useTranslation()
  // gcTime 0: NID এর ছবি মেমোরিতে জমিয়ে রাখা হয় না
  const { data, error } = useQuery({
    queryKey: ['studio-document', doc.id],
    gcTime: 0,
    queryFn: async () => URL.createObjectURL((await api.get(`/studio/documents/${doc.id}`, { responseType: 'blob' })).data),
  })

  function close() {
    if (data) URL.revokeObjectURL(data)
    onClose()
  }

  return (
    <Modal open title={t(`cust.documentTypes.${doc.type}`)} footer={null} width={820} onCancel={close}>
      {error ? (
        <Result status="warning" title={apiErrorMessage(error)} />
      ) : !data ? (
        <Skeleton active />
      ) : doc.mime === 'application/pdf' ? (
        <iframe title={doc.name} src={data} style={{ width: '100%', height: '70vh', border: 0 }} />
      ) : (
        <img src={data} alt={doc.name} style={{ display: 'block', maxWidth: '100%', maxHeight: '75vh', margin: '0 auto' }} />
      )}
    </Modal>
  )
}
