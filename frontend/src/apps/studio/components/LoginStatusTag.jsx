import { Tag } from 'antd'
import { useTranslation } from 'react-i18next'

const COLORS = { success: 'success', failed: 'error', denied: 'warning', two_factor_failed: 'error', throttled: 'magenta' }

// লগিন চেষ্টার ফলাফল (login_activities.status)
export default function LoginStatusTag({ status }) {
  const { t } = useTranslation()
  return <Tag color={COLORS[status]}>{t(`security.statuses.${status}`, status)}</Tag>
}
