import { useState } from 'react'
import { Col, Form, Input, InputNumber, Row, Select, Switch } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import CustomerSearchSelect from '@/components/CustomerSearchSelect'
import FormDrawer from '@/components/FormDrawer'
import { WORK_TYPES, workerOptions } from '@/components/field/constants'
import { useWorkers } from '@/hooks/useField'
import { withNulls } from '@/utils/form'
import PlaceFields from './PlaceFields'
import WhenField from './WhenField'

// নতুন কাজ (কাস্টমার, টিকেট বা শুধু জায়গা দিয়ে) ও খোলা কাজের বদল। সার্ভের কাজ আবেদন থেকে খোলে।
export default function WorkOrderForm({ order, customer, ticket, onClose, onCreated }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: workers } = useWorkers()
  const [picked, setPicked] = useState(customer ?? ticket?.customer ?? null)
  const editing = !!order
  const needsContact = !picked && !ticket

  async function submit(values) {
    const body = { ...withNulls(values), is_urgent: !!values.is_urgent }
    const res = editing ? await api.put(`/studio/work-orders/${order.id}`, body) : await api.post('/studio/work-orders', { ...body, ticket_id: ticket?.id, customer_id: ticket ? null : picked?.id })
    queryClient.invalidateQueries()
    if (!editing) onCreated?.(res.data.data)
    return res
  }

  return (
    <FormDrawer
      title={editing ? `${t('common.edit')} — ${order.number}` : ticket ? `${t('field.newOrder')} — ${ticket.number}` : t('field.newOrder')}
      submitText={editing ? undefined : t('field.openOrder')}
      initialValues={
        editing
          ? { title: order.title, description: order.description, scheduled_at: order.scheduled_at, is_urgent: order.is_urgent, contact_name: order.contact_name, contact_mobile: order.contact_mobile, address: order.address, lat: order.lat, lng: order.lng }
          : { type: 'repair', title: ticket?.subject, description: ticket?.description, is_urgent: ['high', 'urgent'].includes(ticket?.priority) }
      }
      onClose={onClose}
      onSubmit={submit}
    >
      {!editing && (
        <>
          <Form.Item name="type" label={t('common.type')}>
            <Select options={WORK_TYPES.filter((v) => v !== 'survey').map((value) => ({ value, label: t(`field.types.${value}`) }))} />
          </Form.Item>
          {!ticket && (
            <Form.Item name="customer_id" label={t('ticket.customer')} extra={t('field.customerHelp')} initialValue={customer?.id}>
              <CustomerSearchSelect initial={customer} disabled={!!customer} onChange={(_, c) => setPicked(c)} />
            </Form.Item>
          )}
        </>
      )}
      <Form.Item name="title" label={t('field.title')} extra={editing ? undefined : t('field.titleHelp')} rules={editing ? [{ required: true, message: t('login.required') }] : []}>
        <Input maxLength={200} />
      </Form.Item>
      <Form.Item name="description" label={t('field.instructions')}>
        <Input.TextArea rows={3} maxLength={2000} />
      </Form.Item>
      {(editing || needsContact) && (
        <>
          <Row gutter={12}>
            <Col span={12}>
              <Form.Item name="contact_name" label={t('field.contactName')}>
                <Input maxLength={150} />
              </Form.Item>
            </Col>
            <Col span={12}>
              <Form.Item name="contact_mobile" label={t('login.mobile')}>
                <Input maxLength={20} inputMode="tel" />
              </Form.Item>
            </Col>
          </Row>
          <Form.Item name="address" label={t('portal.address')}>
            <Input.TextArea rows={2} maxLength={500} />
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
        </>
      )}
      {!editing && needsContact && <PlaceFields />}
      {!editing && (
        <Form.Item name="assigned_to" label={t('ticket.assignTo')}>
          <Select allowClear showSearch={{ optionFilterProp: 'label' }} placeholder={t('ticket.assignLater')} options={workerOptions(workers, t, picked?.branch_id ?? ticket?.branch_id)} />
        </Form.Item>
      )}
      <WhenField name="scheduled_at" label={t('field.when')} />
      <Form.Item name="is_urgent" label={t('field.urgent')} valuePropName="checked">
        <Switch />
      </Form.Item>
    </FormDrawer>
  )
}
