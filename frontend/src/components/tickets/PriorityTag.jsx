import { Tag } from 'antd'
import { useTranslation } from 'react-i18next'
import { PRIORITY_COLORS } from './constants'

export default function PriorityTag({ priority }) {
  const { t } = useTranslation()
  return <Tag color={PRIORITY_COLORS[priority]}>{t(`ticket.priorities.${priority}`, priority)}</Tag>
}
