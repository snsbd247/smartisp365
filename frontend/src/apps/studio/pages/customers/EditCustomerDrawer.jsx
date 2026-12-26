import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { withNulls } from '@/utils/form'
import CustomerFields from './CustomerFields'

// কাস্টমারের তথ্য এডিট (প্রোফাইল ও তালিকা থেকে); customer = পুরো তথ্য, তালিকার সারি নয়
export default function EditCustomerDrawer({ customer, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: options } = useCustomerOptions()
  if (!options) return null

  async function submit({ nid_number, ...values }) {
    const body = withNulls(values)
    if (nid_number) body.nid_number = nid_number // ফাঁকা = আগেরটাই
    const res = await api.put(`/studio/customers/${customer.id}`, body)
    queryClient.invalidateQueries()
    return { data: { message: res.data.message || t('cust.saved') } }
  }

  return (
    <FormDrawer title={`${t('common.edit')} — ${customer.name}`} initialValues={customer} onSubmit={submit} onClose={onClose}>
      <CustomerFields options={options} customer={customer} />
    </FormDrawer>
  )
}
