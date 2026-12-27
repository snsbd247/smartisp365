import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Button, Card, Drawer, Form, Input, Radio, Result, Select, Skeleton, Space, Typography } from 'antd'
import { PlusOutlined, RedoOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import CustomerSearchSelect from '@/components/CustomerSearchSelect'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import CommentBox from '@/components/tickets/CommentBox'
import MoveModal from '@/components/tickets/MoveModal'
import PriorityTag from '@/components/tickets/PriorityTag'
import TicketFiles from '@/components/tickets/TicketFiles'
import TicketInfo from '@/components/tickets/TicketInfo'
import TicketTimeline from '@/components/tickets/TicketTimeline'
import TicketUpload from '@/components/tickets/TicketUpload'
import { TICKET_PRIORITIES, TICKET_STATUSES, isActiveTicket, toFormData } from '@/components/tickets/constants'
import TicketTable from '@/apps/studio/pages/support/TicketTable'
import { useFilters } from '@/hooks/useFilters'

const FILES = '/reseller/ticket-files'

// রিসেলার → টিকেট: নিজের কাস্টমারের সমস্যা জানানো, অগ্রগতি দেখা, মন্তব্য; সমাধান না হলে আবার খোলা
export default function Tickets() {
  const { t } = useTranslation()
  const [filters, setFilters, view] = useFilters('tickets', { status: 'active' })
  const [params, setParams] = useSearchParams()
  const [creating, setCreating] = useState(false)
  // ?id= = খোলা টিকেট (নোটিফিকেশন থেকে সরাসরি)
  const openId = Number(params.get('id')) || null
  const setOpenId = (id) => setParams(id ? { id } : {}, { replace: !id })
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))

  return (
    <>
      <PageHeader
        title={t('menu.tickets')}
        extra={
          <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreating(true)}>
            {t('ticket.new')}
          </Button>
        }
      />
      <Typography.Paragraph type="secondary">{t('ticket.resellerHelp')}</Typography.Paragraph>
      <TicketTable
        url="/reseller/tickets"
        queryKey={['reseller', 'tickets']}
        filters={filters}
        view={view}
        onOpen={(r) => setOpenId(r.id)}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('ticket.searchHint')} style={{ width: 280 }} defaultValue={filters.search} onSearch={(search) => set({ search })} />
            <Select
              aria-label={t('common.status')}
              style={{ width: 170 }}
              value={filters.status}
              onChange={(status) => set({ status })}
              options={[
                { value: 'active', label: t('ticket.views.active') },
                ...TICKET_STATUSES.map((value) => ({ value, label: t(`status.${value}`) })),
                { value: 'all', label: t('ticket.views.all') },
              ]}
            />
          </>
        }
      />
      {openId && <TicketDetail id={openId} onClose={() => setOpenId(null)} />}
      {creating && <NewTicket onClose={() => setCreating(false)} onCreated={(ticket) => setOpenId(ticket.id)} />}
    </>
  )
}

function TicketDetail({ id, onClose }) {
  const { t } = useTranslation()
  const [reopening, setReopening] = useState(false)
  const { data: ticket, error } = useQuery({
    queryKey: ['reseller', 'ticket', id],
    queryFn: async () => (await api.get(`/reseller/tickets/${id}`)).data.data,
  })

  return (
    <Drawer open size={Math.min(720, window.innerWidth)} onClose={onClose} title={ticket ? `${t('ticket.ticket')} ${ticket.number}` : t('ticket.ticket')}>
      {error ? (
        <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} />
      ) : !ticket ? (
        <Skeleton active />
      ) : (
        <Space orientation="vertical" size={16} style={{ width: '100%' }}>
          <div>
            <Typography.Title level={5} style={{ marginTop: 0, marginBottom: 6 }}>
              {ticket.subject}
            </Typography.Title>
            <Space wrap size={[4, 4]}>
              <StatusTag status={ticket.status} />
              <PriorityTag priority={ticket.priority} />
              {!isActiveTicket(ticket) && (
                <Button size="small" icon={<RedoOutlined />} onClick={() => setReopening(true)}>
                  {t('ticket.moves.reopen')}
                </Button>
              )}
            </Space>
          </div>
          <TicketInfo ticket={ticket} customerBase="/reseller/customers" />
          {(ticket.description || ticket.files.length > 0) && (
            <Card size="small" title={t('ticket.description')}>
              {ticket.description && <div style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{ticket.description}</div>}
              <TicketFiles files={ticket.files} base={FILES} />
            </Card>
          )}
          <Card size="small" title={t('ticket.history')}>
            <TicketTimeline items={ticket.timeline} fileBase={FILES} />
          </Card>
          <Card size="small" title={t('ticket.addComment')}>
            <CommentBox url={`/reseller/tickets/${id}/comments`} placeholder={t('ticket.resellerCommentPlaceholder')} />
          </Card>
        </Space>
      )}
      {reopening && <MoveModal ticket={ticket} to="open" url={`/reseller/tickets/${id}/reopen`} onClose={() => setReopening(false)} />}
    </Drawer>
  )
}

function NewTicket({ onClose, onCreated }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={t('ticket.new')}
      submitText={t('ticket.create')}
      initialValues={{ priority: 'medium' }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post('/reseller/tickets', await toFormData(values))
        queryClient.invalidateQueries()
        onCreated(res.data.data)
        return res
      }}
    >
      <NewTicketFields />
    </FormDrawer>
  )
}

function NewTicketFields() {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const [picked, setPicked] = useState(null)
  const customerId = Form.useWatch('customer_id', form)
  const { data: options } = useQuery({
    queryKey: ['reseller', 'ticket-options'],
    queryFn: async () => (await api.get('/reseller/tickets/options')).data.data,
    staleTime: 60_000,
  })
  const categories = options?.categories ?? []
  const services = customerId ? (picked?.services ?? []) : []

  function pickCategory(id) {
    const category = categories.find((c) => c.id === id)
    if (!category) return
    form.setFieldValue('priority', category.priority)
    if (!form.getFieldValue('subject')?.trim()) form.setFieldValue('subject', category.name)
  }

  return (
    <>
      <Form.Item name="customer_id" label={t('ticket.customer')} rules={[{ required: true, message: t('login.required') }]}>
        <CustomerSearchSelect
          url="/reseller/customers"
          onChange={(id, c) => {
            setPicked(c)
            form.setFieldValue('customer_service_id', c?.services?.length === 1 ? c.services[0].id : undefined)
          }}
        />
      </Form.Item>
      {services.length > 1 && (
        <Form.Item name="customer_service_id" label={t('ticket.service')}>
          <Select allowClear options={services.map((s) => ({ value: s.id, label: [s.package, s.username].filter(Boolean).join(' · ') }))} />
        </Form.Item>
      )}
      <Form.Item name="category_id" label={t('ticket.category')}>
        <Select allowClear options={categories.map((c) => ({ value: c.id, label: c.name }))} onChange={pickCategory} />
      </Form.Item>
      <Form.Item name="priority" label={t('ticket.priority')}>
        <Radio.Group optionType="button" options={TICKET_PRIORITIES.map((value) => ({ value, label: t(`ticket.priorities.${value}`) }))} />
      </Form.Item>
      <Form.Item name="subject" label={t('ticket.subject')} extra={t('ticket.subjectHelp')}>
        <Input maxLength={200} />
      </Form.Item>
      <Form.Item name="description" label={t('ticket.description')}>
        <Input.TextArea rows={4} maxLength={5000} />
      </Form.Item>
      <Form.Item name="files" label={t('ticket.files')} extra={t('ticket.filesHelp')}>
        <TicketUpload />
      </Form.Item>
    </>
  )
}
