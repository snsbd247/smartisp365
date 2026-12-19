import { Tag } from 'antd'
import { useTranslation } from 'react-i18next'

// UI.md §২ "স্ট্যাটাস ট্যাগ" — সব জায়গায় একই রঙ
const COLORS = {
  active: 'success',
  inactive: 'default',
  suspended: 'error',
  pending: 'warning',
  left: 'default',
  free: 'processing',
}

export default function StatusTag({ status }) {
  const { t } = useTranslation()
  return <Tag color={COLORS[status]}>{t(`status.${status}`, status)}</Tag>
}
