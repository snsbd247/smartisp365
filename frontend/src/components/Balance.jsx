import { Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { money } from '@/utils/money'

// + = বকেয়া (লাল), - = অগ্রিম (সবুজ)
export default function Balance({ value, strong }) {
  const { t } = useTranslation()
  if (!value) return <span>{money(0)}</span>
  return (
    <Typography.Text type={value > 0 ? 'danger' : 'success'} strong={strong} style={{ whiteSpace: 'nowrap', fontSize: 'inherit' }}>
      {money(Math.abs(value))} {value < 0 && `(${t('bill.advance')})`}
    </Typography.Text>
  )
}
