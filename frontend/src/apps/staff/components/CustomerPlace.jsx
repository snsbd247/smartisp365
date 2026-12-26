import { useState } from 'react'
import { App, Button, Card, Space, Typography } from 'antd'
import { AimOutlined, NodeIndexOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import { currentPosition, mapsUrl } from '@/components/field/constants'
import TracePath from '@/components/gis/TracePath'
import { useAction } from '@/hooks/useAction'

// স্টাফ → কাস্টমার: বাসার জায়গা (ফোনের GPS) ও ফাইবার লাইনের রাস্তা
export default function CustomerPlace({ customer: c }) {
  const { t } = useTranslation()
  const { user } = useAuth()
  const { message, modal } = App.useApp()
  const { run } = useAction()
  const [busy, setBusy] = useState(false)
  const [trace, setTrace] = useState(null)
  const canWrite = user?.roles?.some((r) => ['technician', 'field_staff'].includes(r))

  async function save() {
    setBusy(true)
    const point = await currentPosition()
    setBusy(false)
    if (!point) return message.warning(t('gis.noGps'))
    const put = () => run(() => api.put(`/staff/customers/${c.id}/location`, { lat: point.lat, lng: point.lng }))
    if (point.accuracy <= 25 && c.lat == null) return put()
    return modal.confirm({ title: t(c.lat == null ? 'gis.saveHome' : 'gis.replaceHome'), content: t('gis.accuracy', { n: point.accuracy }), okText: t('common.yes'), cancelText: t('common.cancel'), onOk: put })
  }

  return (
    <Card title={t('gis.placeAndLine')} style={{ marginTop: 16 }}>
      <Space wrap>
        {c.lat != null ? <Button href={mapsUrl(c)} target="_blank" rel="noreferrer">{t('gis.directions')}</Button> : <Typography.Text type="secondary">{t('gis.noPlace')}</Typography.Text>}
        {canWrite && <Button icon={<AimOutlined />} loading={busy} onClick={save}>{t(c.lat == null ? 'gis.saveHome' : 'gis.updateHome')}</Button>}
        {c.services.map((s) => (
          <Button key={s.id} icon={<NodeIndexOutlined />} type={trace === s.id ? 'primary' : 'default'} onClick={() => setTrace(trace === s.id ? null : s.id)}>
            {t('gis.trace')}{c.services.length > 1 ? ` (${s.username || s.package})` : ''}
          </Button>
        ))}
      </Space>
      {trace && <div style={{ marginTop: 16 }}><TracePath url={`/staff/gis/trace/${trace}`} hint={false} /></div>}
    </Card>
  )
}
