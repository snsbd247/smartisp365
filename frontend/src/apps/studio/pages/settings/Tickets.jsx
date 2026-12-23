import { useState } from 'react'
import { Button, Card, Col, Form, Input, InputNumber, Radio, Result, Row, Skeleton, Space, Switch, Table, Typography } from 'antd'
import { DeleteOutlined, EditOutlined, PlusOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import PriorityTag from '@/components/tickets/PriorityTag'
import { TICKET_PRIORITIES } from '@/components/tickets/constants'
import { useAction } from '@/hooks/useAction'

// Studio → সেটিংস → টিকেট: অগ্রাধিকার অনুযায়ী সময়সীমা (SLA), নিজে বন্ধ হওয়া, টিকেটের ধরন
export default function TicketSettings() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const manage = can('settings.manage')
  const [editing, setEditing] = useState(null) // {} = নতুন ধরন
  const { data, error, refetch } = useQuery({
    queryKey: ['studio', 'ticket-settings'],
    queryFn: async () => (await api.get('/studio/ticket-settings')).data.data,
  })

  if (error) return <Result status="warning" title={apiErrorMessage(error)} extra={<Button onClick={() => refetch()}>{t('common.retry')}</Button>} />
  if (!data) return <Skeleton active />

  return (
    <>
      <PageHeader title={t('menu.ticketSettings')} />
      <Row gutter={[16, 16]}>
        <Col xs={24} lg={9}>
          <SlaCard settings={data.settings} manage={manage} />
        </Col>
        <Col xs={24} lg={15}>
          <Card
            title={t('ticketSet.categories')}
            extra={
              manage && (
                <Button type="primary" icon={<PlusOutlined />} onClick={() => setEditing({})}>
                  {t('ticketSet.addCategory')}
                </Button>
              )
            }
          >
            <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
              {t('ticketSet.categoriesHelp')}
            </Typography.Paragraph>
            <Table
              rowKey="id"
              size="small"
              pagination={false}
              scroll={{ x: 'max-content' }}
              dataSource={data.categories}
              columns={[
                { title: t('common.name'), dataIndex: 'name' },
                { title: t('ticket.priority'), dataIndex: 'priority', render: (v) => <PriorityTag priority={v} /> },
                { title: t('ticketSet.slaHours'), dataIndex: 'sla_hours', render: (v) => (v ? t('ticketSet.hoursN', { n: v }) : t('ticketSet.byPriority')) },
                { title: t('common.status'), dataIndex: 'is_active', render: (v) => <StatusTag status={v ? 'active' : 'inactive'} /> },
                { title: t('menu.tickets'), dataIndex: 'tickets_count', align: 'right' },
                manage && {
                  title: '',
                  key: 'actions',
                  align: 'right',
                  render: (_, c) => (
                    <Space size={0}>
                      <Button type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setEditing(c)} />
                      {c.tickets_count === 0 && (
                        <Button
                          type="text"
                          danger
                          icon={<DeleteOutlined />}
                          aria-label={t('common.delete')}
                          onClick={() =>
                            confirm({ title: t('ticketSet.deleteCategory'), content: c.name, okText: t('common.delete'), request: () => api.delete(`/studio/ticket-categories/${c.id}`) })
                          }
                        />
                      )}
                    </Space>
                  ),
                },
              ].filter(Boolean)}
            />
          </Card>
        </Col>
      </Row>
      {editing && <CategoryDrawer category={editing} onClose={() => setEditing(null)} />}
    </>
  )
}

function SlaCard({ settings, manage }) {
  const { t } = useTranslation()
  const { run } = useAction()
  const [saving, setSaving] = useState(false)

  async function save(values) {
    setSaving(true)
    await run(() => api.put('/studio/ticket-settings', values))
    setSaving(false)
  }

  return (
    <Card title={t('ticketSet.sla')}>
      <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
        {t('ticketSet.slaHelp')}
      </Typography.Paragraph>
      <Form layout="vertical" initialValues={settings} onFinish={save} disabled={!manage}>
        {[...TICKET_PRIORITIES].reverse().map((p) => (
          <Form.Item key={p} name={`sla_${p}`} label={t(`ticket.priorities.${p}`)} rules={[{ required: true, message: t('login.required') }]}>
            <InputNumber min={1} max={720} precision={0} suffix={t('ticketSet.hours')} style={{ width: 180 }} />
          </Form.Item>
        ))}
        <Form.Item name="auto_close_days" label={t('ticketSet.autoClose')} extra={t('ticketSet.autoCloseHelp')} rules={[{ required: true, message: t('login.required') }]}>
          <InputNumber min={0} max={30} precision={0} suffix={t('ticketSet.days')} style={{ width: 180 }} />
        </Form.Item>
        {manage && (
          <Button type="primary" htmlType="submit" loading={saving}>
            {t('common.save')}
          </Button>
        )}
      </Form>
    </Card>
  )
}

function CategoryDrawer({ category, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const editing = !!category.id

  return (
    <FormDrawer
      title={editing ? `${t('common.edit')} — ${category.name}` : t('ticketSet.addCategory')}
      initialValues={editing ? category : { priority: 'medium', is_active: true }}
      onClose={onClose}
      onSubmit={async (values) => {
        const body = { ...values, sla_hours: values.sla_hours ?? null }
        const res = editing ? await api.put(`/studio/ticket-categories/${category.id}`, body) : await api.post('/studio/ticket-categories', body)
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={100} />
      </Form.Item>
      <Form.Item name="priority" label={t('ticketSet.defaultPriority')} rules={[{ required: true, message: t('login.required') }]}>
        <Radio.Group optionType="button" options={TICKET_PRIORITIES.map((value) => ({ value, label: t(`ticket.priorities.${value}`) }))} />
      </Form.Item>
      <Form.Item name="sla_hours" label={t('ticketSet.slaHours')} extra={t('ticketSet.slaHoursHelp')}>
        <InputNumber min={1} max={720} precision={0} suffix={t('ticketSet.hours')} style={{ width: 180 }} />
      </Form.Item>
      <Form.Item name="is_active" label={t('common.status')} valuePropName="checked" extra={t('ticketSet.activeHelp')}>
        <Switch checkedChildren={t('status.active')} unCheckedChildren={t('status.inactive')} />
      </Form.Item>
    </FormDrawer>
  )
}
