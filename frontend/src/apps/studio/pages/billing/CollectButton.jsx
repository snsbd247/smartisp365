import { useState } from 'react'
import { Button, Form, Input, InputNumber, Radio } from 'antd'
import { DollarOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DateField from '@/components/DateField'
import FormDrawer from '@/components/FormDrawer'
import MoneyAccountField from '@/components/MoneyAccountField'
import { PAYMENT_METHODS } from '../customers/constants'
import ReceiptModal from './ReceiptModal'

// "টাকা জমা নিন" বাটন + ফর্ম; শেষে রসিদ দেখায়। customer = { id, code, name, balance }
export default function CollectButton({ customer, ...button }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const queryClient = useQueryClient()
  const [open, setOpen] = useState(false)
  const [receipt, setReceipt] = useState(null)
  if (!can('billing.collect')) return null

  async function submit(values) {
    const res = await api.post(`/studio/customers/${customer.id}/payments`, values)
    queryClient.invalidateQueries()
    setReceipt(res.data.data.id)
    return res
  }

  return (
    <>
      <Button icon={<DollarOutlined />} onClick={() => setOpen(true)} {...button}>
        {t('bill.collect')}
      </Button>
      {open && (
        <FormDrawer
          title={t('bill.collect')}
          submitText={t('bill.collectSubmit')}
          initialValues={{ amount: customer.balance > 0 ? customer.balance : undefined, method: 'cash', paid_at: dayjs().format('YYYY-MM-DD') }}
          onSubmit={submit}
          onClose={() => setOpen(false)}
        >
          <Form.Item label={t('menu.customers')}>
            <strong>{customer.name}</strong> ({customer.code})
          </Form.Item>
          <Form.Item label={t(customer.balance < 0 ? 'bill.advance' : 'bill.due')}>
            <Balance value={customer.balance} strong />
          </Form.Item>
          <Form.Item name="amount" label={t('bill.amount')} extra={t('bill.amountHelp')} rules={[{ required: true, message: t('login.required') }]}>
            <InputNumber min={1} precision={2} prefix="৳" size="large" autoFocus style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="method" label={t('bill.method')}>
            <Radio.Group optionType="button" options={PAYMENT_METHODS.map((value) => ({ value, label: t(`bill.methods.${value}`) }))} />
          </Form.Item>
          <Form.Item noStyle dependencies={['method']}>
            {({ getFieldValue }) =>
              getFieldValue('method') !== 'cash' && (
                <Form.Item
                  name="reference"
                  label={t(getFieldValue('method') === 'bank' ? 'bill.bankReference' : 'bill.trxId')}
                  rules={[{ required: getFieldValue('method') !== 'bank', whitespace: true, message: t('login.required') }]}
                >
                  <Input maxLength={100} />
                </Form.Item>
              )
            }
          </Form.Item>
          <MoneyAccountField label={t('acc.toAccount')} />
          <DateField name="paid_at" label={t('bill.paidAt')} allowClear={false} disabledDate={(d) => d.isAfter(dayjs())} />
          <Form.Item name="note" label={t('cust.notes')}>
            <Input maxLength={500} />
          </Form.Item>
        </FormDrawer>
      )}
      {receipt && <ReceiptModal id={receipt} onClose={() => setReceipt(null)} />}
    </>
  )
}
