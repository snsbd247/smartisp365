import { Form, Input, InputNumber, Tag, Typography } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import FormDrawer from '@/components/FormDrawer'
import { money } from '@/utils/money'
import { TYPE_COLORS } from './utils'

// FormDrawer, সফল হলে খোলা পেজের সব ডাটা নতুন করে আনে
export function AccDrawer({ onSubmit, ...props }) {
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      {...props}
      onSubmit={async (values) => {
        const res = await onSubmit(values)
        queryClient.invalidateQueries()
        return res
      }}
    />
  )
}

export function AmountField({ name = 'amount', label, required = true, min = 0.01, large, ...item }) {
  const { t } = useTranslation()
  return (
    <Form.Item name={name} label={label || t('bill.amount')} rules={required ? [{ required: true, message: t('login.required') }] : []} {...item}>
      <InputNumber min={min} precision={2} prefix="৳" size={large ? 'large' : undefined} autoFocus={large} style={{ width: '100%' }} />
    </Form.Item>
  )
}

export function NoteField({ name = 'note', label, required, max = 500 }) {
  const { t } = useTranslation()
  return (
    <Form.Item name={name} label={label || t('inv.note')} rules={required ? [{ required: true, whitespace: true, message: t('login.required') }] : []}>
      <Input.TextArea rows={2} maxLength={max} />
    </Form.Item>
  )
}

export function TypeTag({ type }) {
  const { t } = useTranslation()
  return <Tag color={TYPE_COLORS[type]}>{t(`acc.types.${type}`)}</Tag>
}

// ছোট ধূসর লেখা (টেবিলের ঘরের দ্বিতীয় লাইন)
export function Sub({ children }) {
  if (!children) return null
  return <div style={{ fontSize: 12, color: '#607D8B' }}>{children}</div>
}

// লাভ সবুজ, ক্ষতি/কমতি লাল
export function Signed({ value, strong }) {
  return (
    <Typography.Text strong={strong} type={value < 0 ? 'danger' : value > 0 ? 'success' : undefined} style={{ whiteSpace: 'nowrap', fontSize: 'inherit' }}>
      {money(value)}
    </Typography.Text>
  )
}
