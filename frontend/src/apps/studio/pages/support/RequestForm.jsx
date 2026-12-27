import { Col, Form, Input, InputNumber, Radio, Row, Select } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { withNulls } from '@/utils/form'
import { money } from '@/utils/money'
import PlaceFields from './PlaceFields'
import { term } from '@/utils/bangla'

// নতুন কানেকশনের আবেদন নেওয়া (ফোনে বা অফিসে) ও বদল
export default function RequestForm({ request, onClose, onSaved }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: options } = useCustomerOptions()
  const required = [{ required: true, whitespace: true, message: t('login.required') }]
  const packages = (options?.packages ?? []).filter((p) => p.status === 'active' || p.id === request?.package?.id)

  return (
    <FormDrawer
      title={request ? `${t('common.edit')} — ${request.number}` : t('field.newRequest')}
      initialValues={request ? { ...request, package_id: request.package?.id } : { source: 'phone' }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = request ? await api.put(`/studio/connection-requests/${request.id}`, withNulls(values)) : await api.post('/studio/connection-requests', withNulls(values))
        queryClient.invalidateQueries()
        onSaved?.(res.data.data)
        return res
      }}
    >
      <Form.Item name="name" label={t('common.name')} rules={required}>
        <Input maxLength={150} autoFocus />
      </Form.Item>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="mobile" label={t('login.mobile')} rules={required}>
            <Input maxLength={20} inputMode="tel" placeholder={term('01XXXXXXXXX')} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="alt_mobile" label={t('cust.altMobile')}>
            <Input maxLength={20} inputMode="tel" />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="address" label={t('portal.address')} rules={required}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
      <PlaceFields />
      <Form.Item name="package_id" label={t('cust.package')}>
        <Select allowClear showSearch={{ optionFilterProp: 'label' }} options={packages.map((p) => ({ value: p.id, label: p.price ? `${p.name} · ${money(p.price)}` : p.name }))} />
      </Form.Item>
      <Row gutter={12}>
        {['lat', 'lng'].map((name) => (
          <Col span={12} key={name}>
            <Form.Item name={name} label={t(`locations.${name}`)}>
              <InputNumber controls={false} style={{ width: '100%' }} />
            </Form.Item>
          </Col>
        ))}
      </Row>
      {!request && (
        <Form.Item name="source" label={t('ticket.source')}>
          <Radio.Group options={['phone', 'office'].map((value) => ({ value, label: t(`field.sources.${value}`) }))} />
        </Form.Item>
      )}
      <Form.Item name="note" label={t('field.note')}>
        <Input.TextArea rows={3} maxLength={1000} />
      </Form.Item>
    </FormDrawer>
  )
}
