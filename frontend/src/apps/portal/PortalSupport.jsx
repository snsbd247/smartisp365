import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Button, Form, Input, Segmented, Select, Typography } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import StatusTag from '@/components/StatusTag'
import TicketUpload from '@/components/tickets/TicketUpload'
import { toFormData } from '@/components/tickets/constants'
import PagedList from './PagedList'

// পোর্টাল → অভিযোগ: নিজের টিকেট (চলমান / সব), নতুন অভিযোগ (ধরন, বিবরণ, ছবি)
export default function PortalSupport() {
  const { t } = useTranslation()
  const navigate = useNavigate()
  const [view, setView] = useState('active')
  const [creating, setCreating] = useState(false)

  return (
    <>
      <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'center', gap: 8, marginBottom: 12 }}>
        <Typography.Title level={4} style={{ margin: 0 }}>
          {t('portal.support')}
        </Typography.Title>
        <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreating(true)}>
          {t('portal.newComplaint')}
        </Button>
      </div>
      <Segmented
        block
        value={view}
        onChange={setView}
        options={[
          { value: 'active', label: t('portal.activeComplaints') },
          { value: 'all', label: t('portal.allComplaints') },
        ]}
        style={{ marginBottom: 12 }}
      />
      <PagedList
        url="/customer/tickets"
        params={view === 'active' ? { active: 1 } : undefined}
        empty={t('portal.noComplaints')}
        onItemClick={(ticket) => navigate(`/account/support/${ticket.id}`)}
        renderItem={(ticket) => (
          <>
            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
              <Typography.Text strong ellipsis>
                {ticket.subject}
              </Typography.Text>
              <StatusTag status={ticket.status} />
            </div>
            <div style={{ color: '#607D8B', fontSize: 13 }}>
              {ticket.number} · <DateText value={ticket.created_at} />
              {ticket.comments_count > 0 && ` · ${t('portal.replies', { n: ticket.comments_count })}`}
            </div>
          </>
        )}
      />
      {creating && <NewComplaint onClose={() => setCreating(false)} onCreated={(ticket) => navigate(`/account/support/${ticket.id}`)} />}
    </>
  )
}

function NewComplaint({ onClose, onCreated }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: options } = useQuery({
    queryKey: ['customer', 'ticket-options'],
    queryFn: async () => (await api.get('/customer/tickets/options')).data.data,
  })
  const services = options?.services ?? []

  return (
    <FormDrawer
      title={t('portal.newComplaint')}
      submitText={t('portal.submitComplaint')}
      initialValues={{ customer_service_id: services.length === 1 ? services[0].id : undefined }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post('/customer/tickets', await toFormData(values))
        queryClient.invalidateQueries({ queryKey: ['customer'] })
        onCreated(res.data.data)
        return res
      }}
    >
      <Form.Item name="category_id" label={t('portal.problemType')} rules={[{ required: true, message: t('portal.pickProblem') }]}>
        <Select
          loading={!options}
          placeholder={t('portal.pickProblem')}
          options={options?.categories.map((c) => ({ value: c.id, label: c.name }))}
        />
      </Form.Item>
      {services.length > 1 && (
        <Form.Item name="customer_service_id" label={t('portal.connection')}>
          <Select allowClear options={services.map((s) => ({ value: s.id, label: [s.package, s.username].filter(Boolean).join(' — ') }))} />
        </Form.Item>
      )}
      <Form.Item name="description" label={t('portal.describe')} rules={[{ required: true, whitespace: true, message: t('portal.describeRequired') }]}>
        <Input.TextArea rows={5} maxLength={3000} showCount placeholder={t('portal.describeHint')} />
      </Form.Item>
      <Form.Item name="files" label={t('portal.photos')} extra={t('portal.photosHelp')}>
        <TicketUpload />
      </Form.Item>
    </FormDrawer>
  )
}
