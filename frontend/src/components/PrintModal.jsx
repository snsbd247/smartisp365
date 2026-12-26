import { useEffect } from 'react'
import { Button, ConfigProvider, Modal, Result, Skeleton } from 'antd'
import { PrinterOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { apiErrorMessage } from '@/api/client'
import { useCompany } from '@/hooks/useCompany'
import { lightTheme } from '@/theme'

// রসিদ, বিল, স্টেটমেন্ট ও ফর্ম দেখা এবং প্রিন্ট; প্রিন্টে শুধু .print-area যায় (index.css এর @media print)।
// autoPrint = খুললেই প্রিন্টের জানালা।
// toolbar = প্রিন্টে যায় না এমন অংশ (তারিখ বাছাই ইত্যাদি); header={false} = নিজের হেডার (কাস্টমার ফর্ম)।
export default function PrintModal({ title, loading, error, onClose, extra, toolbar, width = 620, header = true, autoPrint, children }) {
  const { t } = useTranslation()
  const company = useCompany()
  const ready = !loading && !error
  // তালিকার প্রিন্ট বাটন: কাগজ তৈরি হলেই (লোগো আসার একটু পরে) প্রিন্টের জানালা
  useEffect(() => {
    if (!autoPrint || !ready) return
    const timer = setTimeout(() => window.print(), 500)
    return () => clearTimeout(timer)
  }, [autoPrint, ready])
  // ডার্ক মোডেও কাগজের মতো লাইট দেখায় ও প্রিন্ট হয়
  return (
    <ConfigProvider theme={lightTheme}>
      <Modal
        open
        title={title}
        onCancel={onClose}
        width={width}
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
        {toolbar && <div className="no-print" style={{ marginBottom: 16 }}>{toolbar}</div>}
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} />
        ) : loading ? (
          <Skeleton active />
        ) : (
          <div className="print-area">
            {header && (
              <div style={{ textAlign: 'center', marginBottom: 16 }}>
                {company.logo && <img src={company.logo} alt="" style={{ maxHeight: 48, marginBottom: 4 }} />}
                <div style={{ fontSize: 20, fontWeight: 700 }}>{company.name}</div>
                <div>{company.address}</div>
                <div>{[company.hotline, company.phone].filter(Boolean).join(' · ')}</div>
              </div>
            )}
            {children}
          </div>
        )}
      </Modal>
    </ConfigProvider>
  )
}
