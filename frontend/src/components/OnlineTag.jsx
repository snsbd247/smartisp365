import { Badge } from 'antd'
import { useTranslation } from 'react-i18next'

// লাইনে আছে কি না; online = null মানে রাউটার যুক্ত নেই, তাই জানা যায় না (কিছুই দেখায় না)
export default function OnlineTag({ online, dot }) {
  const { t } = useTranslation()
  if (online === null || online === undefined) return null
  const label = t(online ? 'net.online' : 'net.offline')
  return <Badge status={online ? 'success' : 'default'} text={dot ? undefined : label} title={label} />
}
