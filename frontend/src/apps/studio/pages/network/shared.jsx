import { Select, Tag, Tooltip } from 'antd'
import { useTranslation } from 'react-i18next'
import { useRouters } from '@/hooks/useRouters'

const SYNC_COLORS = { synced: 'success', pending: 'processing', failed: 'error', skipped: 'default' }

// রাউটারে লেখা হয়েছে কি না
export function SyncTag({ status, error }) {
  const { t } = useTranslation()
  if (!status) return null
  return (
    <Tooltip title={error || t(`net.syncHelp.${status}`)}>
      <Tag color={SYNC_COLORS[status]}>{t(`net.sync.${status}`)}</Tag>
    </Tooltip>
  )
}

export function RouterSelect({ all = true, ...props }) {
  const { t } = useTranslation()
  const { data } = useRouters()
  return (
    <Select
      allowClear={all}
      showSearch={{ optionFilterProp: 'label' }}
      placeholder={t(all ? 'net.allRouters' : 'net.pickRouter')}
      style={{ width: 200 }}
      options={(data ?? []).map((r) => ({ value: r.id, label: r.name }))}
      {...props}
    />
  )
}
