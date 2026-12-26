import { Space, Tag } from 'antd'
import { useTranslation } from 'react-i18next'
import { DAY_COLORS, DAY_KEYS } from './constants'

export default function DayCounts({ counts, extra }) {
  const { t } = useTranslation()
  return (
    <Space wrap size={[4, 8]}>
      {DAY_KEYS.filter((k) => counts?.[k]).map((k) => (
        <Tag key={k} color={DAY_COLORS[k]}>
          {t(`hr.day.${k}`)}: {counts[k]}
        </Tag>
      ))}
      {extra}
    </Space>
  )
}
