import { Button, Dropdown } from 'antd'
import { ShareAltOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useShare } from './useShare'

// কাগজের জানালার নিচের বাটন
export default function ShareButton({ type, id }) {
  const { t } = useTranslation()
  const { itemsFor } = useShare()
  const items = itemsFor(type, id)
  if (!items.length) return null
  return (
    <Dropdown trigger={['click']} menu={{ items }}>
      <Button icon={<ShareAltOutlined />}>{t('share.send')}</Button>
    </Dropdown>
  )
}
