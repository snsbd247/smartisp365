import { useEffect } from 'react'
import { Form, Select } from 'antd'
import { useTranslation } from 'react-i18next'
import { useMoneyAccounts } from '@/hooks/useMoneyAccounts'
import { money } from '@/utils/money'

// "কোন হিসাবে" — ফাঁকা রাখলে টাকার মাধ্যম দেখে সার্ভার নিজে বসায়।
// required = বাছতেই হবে; তখন `prefer` ধরনের (ক্যাশ/ব্যাংক) প্রথম হিসাবটা বসে থাকে।
// accounts = ব্যালেন্সসহ তালিকা (অ্যাকাউন্টস পেজে), না দিলে সাধারণ তালিকা।
export default function MoneyAccountField({ name = 'money_account_id', label, required, prefer = 'cash', accounts, placeholder, ...item }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const { data } = useMoneyAccounts()
  const list = accounts ?? data
  const first = required && prefer ? (list?.find((a) => a.type === prefer) ?? list?.[0])?.id : undefined
  useEffect(() => {
    if (first && !form.getFieldValue(name)) form.setFieldValue(name, first)
  }, [first, form, name])

  return (
    <Form.Item name={name} label={label || t('acc.whichAccount')} rules={required ? [{ required: true, message: t('acc.pickAccount') }] : []} {...item}>
      <Select
        allowClear={!required}
        placeholder={placeholder ?? t(required ? 'acc.pickAccount' : 'acc.autoAccount')}
        showSearch={{ optionFilterProp: 'label' }}
        options={(list ?? []).map((a) => ({ value: a.id, label: 'balance' in a ? `${a.name} (${money(a.balance)})` : a.name }))}
      />
    </Form.Item>
  )
}
