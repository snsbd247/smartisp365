import { Form, Input } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import FormDrawer from '@/components/FormDrawer'

// বিল বা পেমেন্ট বাতিল, ছাড়: কারণ লেখা বাধ্যতামূলক (লেজার ও audit log এ থাকে)
export default function ReasonDrawer({ title, help, request, onClose, children }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={title}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await request(values)
        queryClient.invalidateQueries({ queryKey: ['studio'] })
        return res
      }}
    >
      {help && <p>{help}</p>}
      {children}
      <Form.Item name="reason" label={t('bill.reason')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input.TextArea rows={2} maxLength={200} />
      </Form.Item>
    </FormDrawer>
  )
}
