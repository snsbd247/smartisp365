import { useState } from 'react'
import { App, Button, Input } from 'antd'
import { EyeOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import { ReportModal } from './LookupReport'
import { useUnlock } from './useUnlock'

// Studio → BTRC লগ → সার্চ অডিট: কে, কখন, কোন চিঠির জন্য কী খুঁজেছে। মোছা বা বদলানো যায় না।
export default function SearchAudit() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { guard, unlockModal } = useUnlock()
  const [q, setQ] = useState('')
  const [viewing, setViewing] = useState(null)

  async function view(id) {
    try {
      const res = await guard(() => api.get(`/studio/btrc/lookups/${id}`))
      if (res) setViewing(res.data.data)
    } catch (e) {
      message.error(apiErrorMessage(e))
    }
  }

  return (
    <>
      <PageHeader title={t('menu.logAudit')} />
      <DataTable
        url="/studio/btrc/lookups"
        queryKey={['studio', 'btrc-lookups']}
        filters={{ q }}
        toolbar={<Input.Search allowClear placeholder={t('btrc.auditSearch')} onSearch={(v) => setQ(v.trim())} style={{ maxWidth: 320 }} />}
        columns={[
          { title: t('btrc.when'), dataIndex: 'created_at', render: (v) => <DateText value={v} seconds /> },
          { title: t('btrc.searchedBy'), dataIndex: 'user', render: (v) => v || '—' },
          { title: t('btrc.searched'), key: 'p', render: (_, r) => (r.kind === 'ip' ? <>{r.params.ip}{r.params.port ? ` : ${r.params.port}` : ''}<div style={{ fontSize: 12 }}><DateText value={r.params.time.replace(' ', 'T')} seconds /></div></> : <>{t('menu.customerLog')}<div style={{ fontSize: 12 }}><DateText value={r.params.from.replace(' ', 'T')} /> — <DateText value={r.params.to.replace(' ', 'T')} /></div></>) },
          { title: t('btrc.reference'), dataIndex: 'reference_no' },
          { title: t('btrc.reason'), dataIndex: 'reason', render: (v) => <div style={{ maxWidth: 280, whiteSpace: 'normal' }}>{v}</div> },
          { title: t('btrc.found'), key: 'm', render: (_, r) => (r.customer ? `${r.customer.code} — ${r.customer.name}` : r.matches || '—') },
          { title: '', key: 'a', render: (_, r) => <Button size="small" icon={<EyeOutlined />} onClick={() => view(r.id)}>{t('btrc.view')}</Button> },
        ]}
      />
      {viewing && <ReportModal lookup={viewing} onClose={() => setViewing(null)} />}
      {unlockModal}
    </>
  )
}
