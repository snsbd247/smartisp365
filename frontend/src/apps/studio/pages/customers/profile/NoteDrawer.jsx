import { Form, Input } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import FormDrawer from '@/components/FormDrawer'

// নোট যোগ: লেখার নিচে সময় ও নাম নিজে বসে, পুরোনো নোট থাকে
export default function NoteDrawer({ customerId, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={t('cust.addNote')}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post(`/studio/customers/${customerId}/notes`, values)
        queryClient.invalidateQueries({ queryKey: ['studio', 'customer'] })
        return res
      }}
    >
      <Form.Item name="note" label={t('cust.notes')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input.TextArea rows={4} maxLength={500} showCount autoFocus />
      </Form.Item>
    </FormDrawer>
  )
}
