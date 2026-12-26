import { Tooltip } from 'antd'
import { useTranslation } from 'react-i18next'
import { coreColor, coreTube } from './constants'

// কোরের রঙের বিন্দু; রঙ না চিনলেও মাউস রাখলে নাম দেখায়
export default function CoreDot({ number, withName, tubes }) {
  const { t } = useTranslation()
  const { name, hex } = coreColor(number)
  const text = `${t(`gis.colors.${name}`)}${tubes ? ` · ${t('gis.tube', { n: coreTube(number) })}` : ''}`
  return (
    <Tooltip title={withName ? null : text}>
      <span style={{ whiteSpace: 'nowrap' }}>
        <span aria-label={text} role="img" style={{ display: 'inline-block', width: 14, height: 14, borderRadius: '50%', background: hex, border: '1px solid rgba(128,128,128,.7)', verticalAlign: -2, marginInlineEnd: 6 }} />
        {withName && text}
      </span>
    </Tooltip>
  )
}
