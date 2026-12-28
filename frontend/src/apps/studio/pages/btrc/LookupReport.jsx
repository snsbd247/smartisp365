import { useState } from 'react'
import { App, Button, Card, Space } from 'antd'
import { FileExcelOutlined, PrinterOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { apiErrorMessage } from '@/api/client'
import PrintModal from '@/components/PrintModal'
import { download } from '@/utils/download'
import { LookupResult } from './shared'
import { useUnlock } from './useUnlock'
import { term } from '@/utils/bangla'

export function ReportModal({ lookup, onClose }) {
  const { t } = useTranslation()
  return (
    <PrintModal title={t('btrc.report')} width={1000} onClose={onClose}>
      <div style={{ textAlign: 'center', fontWeight: 600, fontSize: 16, marginBottom: 12 }}>
        {t('btrc.report')} #{lookup.id}
      </div>
      <LookupResult lookup={lookup} all />
      <div style={{ display: 'flex', justifyContent: 'space-between', marginTop: 36, breakInside: 'avoid' }}>
        <span>{t('btrc.preparedBy')}: ____________________</span>
        <span>{t('btrc.signature')}: ____________________</span>
      </div>
    </PrintModal>
  )
}

// খোঁজার ফল + প্রিন্ট/PDF ও Excel
export default function LookupReport({ lookup }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { guard, unlockModal } = useUnlock()
  const [printing, setPrinting] = useState(false)
  return (
    <Card
      title={t('btrc.result')}
      extra={
        <Space wrap>
          <Button icon={<PrinterOutlined />} onClick={() => setPrinting(true)}>
            {t('btrc.printPdf')}
          </Button>
          <Button icon={<FileExcelOutlined />} onClick={() => guard(() => download(`/studio/btrc/lookups/${lookup.id}/export`)).catch((e) => message.error(apiErrorMessage(e)))}>
            {term('Excel')}
          </Button>
        </Space>
      }
    >
      <LookupResult lookup={lookup} />
      {printing && <ReportModal lookup={lookup} onClose={() => setPrinting(false)} />}
      {unlockModal}
    </Card>
  )
}
