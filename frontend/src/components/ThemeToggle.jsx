import { Button, Tooltip } from 'antd'
import { MoonOutlined, SunOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useThemeMode } from '@/hooks/useThemeMode'

// হেডারের লাইট/ডার্ক বাটন
export default function ThemeToggle() {
  const { t } = useTranslation()
  const { mode, toggle } = useThemeMode()
  const label = mode === 'dark' ? t('common.lightMode') : t('common.darkMode')
  return (
    <Tooltip title={label}>
      <Button type="text" shape="circle" icon={mode === 'dark' ? <SunOutlined /> : <MoonOutlined />} onClick={toggle} aria-label={label} />
    </Tooltip>
  )
}
