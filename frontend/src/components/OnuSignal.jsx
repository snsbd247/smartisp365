import { Tag, Tooltip } from 'antd'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import { dbm, LEVEL_COLORS, ONU_COLORS } from '@/utils/onu'

export function OnuStatus({ status }) {
  const { t } = useTranslation()
  return (
    <Tooltip title={t(`olt.statusHelp.${status}`)}>
      <Tag color={ONU_COLORS[status]} style={{ marginInlineEnd: 0 }}>
        {t(`olt.status.${status}`)}
      </Tag>
    </Tooltip>
  )
}

// ONU তে পাওয়া আলো; বন্ধ থাকলে শেষ জানা মান ধূসর
export default function OnuSignal({ onu, strong }) {
  const { t } = useTranslation()
  if (onu.rx_power === null || onu.rx_power === undefined) return '—'
  const online = onu.status === 'online'
  const level = online ? onu.level : null
  const at = onu.signal_at && dayjs(onu.signal_at).format('DD-MM-YYYY hh:mm A')
  return (
    <Tooltip title={online ? t(`olt.level.${onu.level}`) : t('olt.lastSignal', { at })}>
      <span style={{ color: LEVEL_COLORS[level], fontWeight: strong || level === 'bad' ? 700 : undefined, opacity: online ? 1 : 0.6, whiteSpace: 'nowrap' }}>{dbm(onu.rx_power)}</span>
    </Tooltip>
  )
}
