import { useState } from 'react'
import { Form, Input, Radio, Select } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import CustomerSearchSelect from '@/components/CustomerSearchSelect'
import FormDrawer from '@/components/FormDrawer'
import TicketUpload from '@/components/tickets/TicketUpload'
import { OFFICE_SOURCES, TICKET_PRIORITIES, assigneeOptions, toFormData } from '@/components/tickets/constants'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { useTicketOptions } from '@/hooks/useTickets'

// নতুন টিকেট (ছবিসহ) বা খোলা টিকেটের ধরন/অগ্রাধিকার/বিষয়/বিবরণ বদল।
// customer = প্রোফাইল থেকে খুললে আগে থেকে বাছা কাস্টমার (services সহ)
export default function TicketFormDrawer({ ticket, customer, onClose, onCreated }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const editing = !!ticket

  async function submit(values) {
    if (editing) {
      const { category_id = null, priority, subject = null, description = null } = values
      const res = await api.put(`/studio/tickets/${ticket.id}`, { category_id, priority, subject, description })
      queryClient.invalidateQueries()
      return res
    }
    const res = await api.post('/studio/tickets', await toFormData(values))
    queryClient.invalidateQueries()
    onCreated?.(res.data.data)
    return res
  }

  const initialValues = editing
    ? { category_id: ticket.category?.id, priority: ticket.priority, subject: ticket.subject, description: ticket.description }
    : {
        customer_id: customer?.id,
        customer_service_id: customer?.services?.length === 1 ? customer.services[0].id : undefined,
        priority: 'medium',
        source: 'phone',
      }

  return (
    <FormDrawer
      title={editing ? `${t('common.edit')} — ${ticket.number}` : t('ticket.new')}
      submitText={editing ? undefined : t('ticket.create')}
      initialValues={initialValues}
      onClose={onClose}
      onSubmit={submit}
    >
      <TicketFields editing={editing} customer={customer} />
    </FormDrawer>
  )
}

function TicketFields({ editing, customer }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const { data: options } = useTicketOptions()
  const { data: places } = useCustomerOptions()
  const [picked, setPicked] = useState(customer ?? null)
  const customerId = Form.useWatch('customer_id', form)
  const categoryId = Form.useWatch('category_id', form)
  const zoneId = Form.useWatch('zone_id', form)

  // বন্ধ ধরন নতুন টিকেটে দেখায় না, তবে আগের টিকেটে যেটা আছে সেটা থাকে
  const categories = (options?.categories ?? []).filter((c) => c.is_active || c.id === categoryId)
  const services = customerId ? (picked?.services ?? []) : []
  const zones = places?.zones ?? []
  const areas = (places?.areas ?? []).filter((a) => !zoneId || a.zone_id === zoneId)

  function pickCategory(id) {
    const category = categories.find((c) => c.id === id)
    if (!category) return
    form.setFieldValue('priority', category.priority)
    if (!form.getFieldValue('subject')?.trim()) form.setFieldValue('subject', category.name)
  }

  function pickCustomer(id, c) {
    setPicked(c)
    form.setFieldValue('customer_service_id', c?.services?.length === 1 ? c.services[0].id : undefined)
  }

  return (
    <>
      {!editing && (
        <>
          <Form.Item name="customer_id" label={t('ticket.customer')} extra={t('ticket.customerHelp')}>
            <CustomerSearchSelect initial={customer} onChange={pickCustomer} />
          </Form.Item>
          {services.length > 1 && (
            <Form.Item name="customer_service_id" label={t('ticket.service')}>
              <Select allowClear options={services.map((s) => ({ value: s.id, label: [s.package, s.username].filter(Boolean).join(' · ') }))} />
            </Form.Item>
          )}
          {!customerId && (
            <>
              {places?.all_branches && places.branches.length > 1 && (
                <Form.Item name="branch_id" label={t('profile.branch')}>
                  <Select allowClear options={places.branches.map((b) => ({ value: b.id, label: b.name }))} />
                </Form.Item>
              )}
              <Form.Item name="zone_id" label={t('report.zone')}>
                <Select
                  allowClear
                  showSearch={{ optionFilterProp: 'label' }}
                  options={zones.map((z) => ({ value: z.id, label: z.name }))}
                  onChange={() => form.setFieldValue('area_id', undefined)}
                />
              </Form.Item>
              <Form.Item name="area_id" label={t('cust.area')}>
                <Select allowClear showSearch={{ optionFilterProp: 'label' }} options={areas.map((a) => ({ value: a.id, label: a.name }))} />
              </Form.Item>
            </>
          )}
        </>
      )}
      <Form.Item name="category_id" label={t('ticket.category')}>
        <Select allowClear options={categories.map((c) => ({ value: c.id, label: c.name }))} onChange={pickCategory} />
      </Form.Item>
      <Form.Item name="priority" label={t('ticket.priority')} rules={[{ required: true, message: t('login.required') }]}>
        <Radio.Group optionType="button" options={TICKET_PRIORITIES.map((value) => ({ value, label: t(`ticket.priorities.${value}`) }))} />
      </Form.Item>
      <Form.Item name="subject" label={t('ticket.subject')} extra={editing ? undefined : t('ticket.subjectHelp')}>
        <Input maxLength={200} />
      </Form.Item>
      <Form.Item name="description" label={t('ticket.description')}>
        <Input.TextArea rows={4} maxLength={5000} />
      </Form.Item>
      {!editing && (
        <>
          <Form.Item name="assigned_to" label={t('ticket.assignTo')}>
            <Select allowClear showSearch={{ optionFilterProp: 'label' }} placeholder={t('ticket.assignLater')} options={assigneeOptions(options?.assignees, t)} />
          </Form.Item>
          <Form.Item name="source" label={t('ticket.source')}>
            <Radio.Group options={OFFICE_SOURCES.map((value) => ({ value, label: t(`ticket.sources.${value}`) }))} />
          </Form.Item>
          <Form.Item name="files" label={t('ticket.files')} extra={t('ticket.filesHelp')}>
            <TicketUpload />
          </Form.Item>
        </>
      )}
    </>
  )
}
