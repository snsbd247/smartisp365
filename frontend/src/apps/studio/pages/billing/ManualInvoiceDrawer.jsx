import { Button, Form, Input, InputNumber, Select, Space } from 'antd'
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DateField from '@/components/DateField'
import FormDrawer from '@/components/FormDrawer'

// মাসিক বিলের বাইরের বিল: সংযোগ ফি, ডিভাইস, আগের বকেয়া
export default function ManualInvoiceDrawer({ customer, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const required = [{ required: true, message: t('login.required') }]
  return (
    <FormDrawer
      title={`${t('bill.manualInvoice')} — ${customer.name}`}
      initialValues={{ items: [{ item_type: 'other' }], due_date: dayjs().add(7, 'day').format('YYYY-MM-DD') }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post(`/studio/customers/${customer.id}/invoices`, values)
        queryClient.invalidateQueries({ queryKey: ['studio'] })
        return res
      }}
    >
      <Form.List name="items">
        {(fields, { add, remove }) => (
          <>
            {fields.map(({ key, name }) => (
              <div key={key} style={{ borderBottom: '1px solid #f0f0f0', marginBottom: 16 }}>
                <Form.Item name={[name, 'description']} label={t('bill.description')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
                  <Input maxLength={200} />
                </Form.Item>
                <Space align="start">
                  <Form.Item name={[name, 'amount']} rules={required}>
                    <InputNumber min={0.01} precision={2} prefix="৳" placeholder={t('bill.amount')} style={{ width: 150 }} />
                  </Form.Item>
                  <Form.Item name={[name, 'item_type']}>
                    <Select style={{ width: 160 }} options={['other', 'otc', 'previous_due'].map((value) => ({ value, label: t(`bill.itemTypes.${value}`) }))} />
                  </Form.Item>
                  {fields.length > 1 && <Button type="text" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => remove(name)} />}
                </Space>
              </div>
            ))}
            <Button icon={<PlusOutlined />} style={{ marginBottom: 16 }} onClick={() => add({ item_type: 'other' })}>
              {t('bill.addItem')}
            </Button>
          </>
        )}
      </Form.List>
      <Form.Item name="discount" label={t('bill.discount')}>
        <InputNumber min={0} precision={2} prefix="৳" style={{ width: '100%' }} />
      </Form.Item>
      <DateField name="due_date" label={t('bill.dueDate')} allowClear={false} rules={required} />
      <Form.Item name="note" label={t('cust.notes')}>
        <Input maxLength={500} />
      </Form.Item>
    </FormDrawer>
  )
}
