import { useState } from 'react'
import { Link } from 'react-router-dom'
import { Badge, Button, Popover } from 'antd'
import { AlertOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useActiveAlerts } from '@/hooks/useAlerts'
import AlertList from './AlertList'

export default function AlertBell() {
  const { t } = useTranslation()
  const [open, setOpen] = useState(false)
  const { data } = useActiveAlerts(true)

  return (
    <Popover
      trigger="click"
      placement="bottomRight"
      open={open}
      onOpenChange={setOpen}
      title={t('dashboard.alerts')}
      content={
        <div style={{ width: 'min(360px, calc(100vw - 110px))' }}>
          <div style={{ maxHeight: 400, overflowY: 'auto' }}>
            <AlertList items={data?.items} />
          </div>
          <Link to="/studio/settings/health" onClick={() => setOpen(false)} style={{ display: 'block', marginTop: 8 }}>
            {t('alerts.viewAll')}
          </Link>
        </div>
      }
    >
      <Badge count={data?.open_count} size="small" offset={[-6, 6]}>
        <Button type="text" icon={<AlertOutlined style={{ fontSize: 18 }} />} aria-label={t('dashboard.alerts')} title={t('dashboard.alerts')} />
      </Badge>
    </Popover>
  )
}
