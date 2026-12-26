import { Tag } from 'antd'
import { useTranslation } from 'react-i18next'
import { DAY_COLORS } from './constants'

export default function DayTag({ status }) {
  const { t } = useTranslation()
  if (!status || status === 'none') return <span style={{ color: '#90A4AE' }}>{t(status ? 'hr.day.none' : 'hr.notYet')}</span>
  return <Tag color={DAY_COLORS[status]}>{t(`hr.day.${status}`)}</Tag>
}
