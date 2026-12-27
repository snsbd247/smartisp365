import { useTranslation } from 'react-i18next'

const COLORS = { pppoe: 'blue', hotspot: 'purple', static: 'green', dedicated: 'orange' }

// কানেকশনের ধরন (PPPoE, Hotspot, Static …)
export default function TypeTag({ type }) {
  const { t } = useTranslation()
  return type ? <span className={`soft c-${COLORS[type] ?? 'grey'}`}>{t(`pkg.types.${type}`, type)}</span> : '—'
}
