import { Button, Modal, Result, Skeleton } from 'antd'
import { PrinterOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { apiErrorMessage } from '@/api/client'
import { useCompany } from '@/hooks/useCompany'

// রসিদ ও বিল দেখা এবং প্রিন্ট; প্রিন্টে শুধু ভেতরের অংশ যায় (index.css এর @media print)
export default function PrintModal({ title, loading, error, onClose, extra, children }) {
  const { t } = useTranslation()
  const { data: company } = useCompany()
  return (
    <Modal
      open
      title={title}
      onCancel={onClose}
      width={620}
      className="print-modal"
      footer={[
        extra,
        <Button key="close" onClick={onClose}>
          {t('common.close')}
        </Button>,
        <Button key="print" type="primary" icon={<PrinterOutlined />} disabled={loading || !!error} onClick={() => window.print()}>
          {t('common.print')}
        </Button>,
      ]}
    >
      {error ? (
        <Result status="warning" title={apiErrorMessage(error)} />
      ) : loading ? (
        <Skeleton active />
      ) : (
        <div className="print-area">
          <div style={{ textAlign: 'center', marginBottom: 16 }}>
            <div style={{ fontSize: 20, fontWeight: 700 }}>{company?.name || t('app.name')}</div>
            <div>{company?.address}</div>
            <div>{[company?.hotline, company?.phone].filter(Boolean).join(' · ')}</div>
          </div>
          {children}
        </div>
      )}
    </Modal>
  )
}
