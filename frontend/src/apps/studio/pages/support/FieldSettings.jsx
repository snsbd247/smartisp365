import { Form, InputNumber, Skeleton, Switch } from 'antd'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import { term } from '@/utils/bangla'

// আবেদন ও মাঠের কাজের নিয়ম
export default function FieldSettings({ onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data } = useQuery({ queryKey: ['studio', 'field-settings'], queryFn: async () => (await api.get('/studio/field/settings')).data.data })
  if (!data) return <Skeleton active />
  return (
    <FormDrawer
      title={t('field.settings')}
      initialValues={data}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.put('/studio/field/settings', values)
        queryClient.invalidateQueries()
        return res
      }}
    >
      {['website_form', 'otp', 'photo_required', 'resolve_ticket'].map((name) => (
        <Form.Item key={name} name={name} label={t(`field.set.${name}`)} extra={t(`field.set.${name}Help`)} valuePropName="checked">
          <Switch />
        </Form.Item>
      ))}
      <Form.Item name="checkin_radius" label={t('field.set.checkin_radius')} extra={t('field.set.checkin_radiusHelp')} rules={[{ required: true, message: t('login.required') }]}>
        <InputNumber min={20} max={5000} precision={0} suffix={term('m')} style={{ width: 160 }} />
      </Form.Item>
    </FormDrawer>
  )
}
