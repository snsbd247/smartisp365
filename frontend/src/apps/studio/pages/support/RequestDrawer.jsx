import { useState } from 'react'
import { Link, useNavigate } from 'react-router-dom'
import { Alert, Button, Card, Descriptions, Drawer, Form, Input, Radio, Result, Select, Skeleton, Space, Steps, Switch, Typography } from 'antd'
import { CheckOutlined, CloseOutlined, EditOutlined, EnvironmentOutlined, PhoneOutlined, ToolOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import CustomerSearchSelect from '@/components/CustomerSearchSelect'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import ReasonModal from '@/components/ReasonModal'
import StatusTag from '@/components/StatusTag'
import FieldTimeline from '@/components/field/FieldTimeline'
import { REQUEST_ACTIVE, isActiveOrder, mapsUrl, workerOptions } from '@/components/field/constants'
import { RequestStatusTag, ScheduleText, WorkTypeTag } from '@/components/field/tags'
import { useAction } from '@/hooks/useAction'
import { useWorkers } from '@/hooks/useField'
import { withNulls } from '@/utils/form'
import { money } from '@/utils/money'
import PlaceFields from './PlaceFields'
import RequestForm from './RequestForm'
import WhenField from './WhenField'
import WorkOrderDrawer from './WorkOrderDrawer'
import { term } from '@/utils/bangla'

const STEPS = ['new', 'survey', 'approved', 'installing', 'completed']

// আবেদনের বিস্তারিত ও পরের ধাপ: সার্ভে → অনুমোদন → লাইন বসানো → চালু
export default function RequestDrawer({ id, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const { confirm } = useAction()
  const manage = can('field.manage')
  const [dialog, setDialog] = useState(null) // edit / survey / installation / approve / reject
  const [orderId, setOrderId] = useState(null)
  const url = `/studio/connection-requests/${id}`
  const { data: r, error } = useQuery({ queryKey: ['studio', 'connection-request', id], queryFn: async () => (await api.get(url)).data.data })
  const close = () => setDialog(null)

  const active = r && REQUEST_ACTIVE.includes(r.status)
  const surveying = r?.orders.some((o) => o.type === 'survey' && isActiveOrder(o))
  const step = r ? (r.status === 'rejected' ? (r.customer_id ? 2 : r.survey ? 1 : 0) : STEPS.indexOf(r.status)) : 0
  const map = r && mapsUrl(r)

  return (
    <Drawer
      open
      size={Math.min(760, window.innerWidth)}
      onClose={onClose}
      title={r ? `${t('field.request')} ${r.number}` : t('field.request')}
      extra={
        manage &&
        active && (
          <Button icon={<EditOutlined />} onClick={() => setDialog('edit')}>
            {t('common.edit')}
          </Button>
        )
      }
    >
      {error ? (
        <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} />
      ) : !r ? (
        <Skeleton active />
      ) : (
        <Space orientation="vertical" size={16} style={{ width: '100%' }}>
          <Steps
            size="small"
            current={step}
            status={r.status === 'rejected' ? 'error' : r.status === 'completed' ? 'finish' : 'process'}
            items={STEPS.map((s) => ({ title: t(`field.req.${s}`) }))}
          />
          <div>
            <Typography.Title level={5} style={{ margin: 0 }}>
              {r.name}
            </Typography.Title>
            <RequestStatusTag request={r} />
          </div>

          {r.same_mobile.customers.length > 0 && (
            <Alert
              type="warning"
              showIcon
              title={t('field.sameMobile')}
              description={r.same_mobile.customers.map((c) => (
                <div key={c.id}>
                  <Link to={`/studio/customers/${c.id}`}>
                    {c.code} — {c.name}
                  </Link>{' '}
                  <StatusTag status={c.status} />
                </div>
              ))}
            />
          )}
          {r.status === 'rejected' && <Alert type="error" showIcon title={t('field.rejectedBecause', { reason: r.reject_reason })} />}
          {r.survey && (
            <Alert
              type={r.survey.feasible ? 'success' : 'warning'}
              showIcon
              title={`${t('field.surveyResult')}: ${t(r.survey.feasible ? 'field.feasibleYes' : 'field.feasibleNo')}`}
              description={
                <>
                  <div>{[r.survey.cable_m !== undefined && `${t('field.cable')}: ${r.survey.cable_m} ${term('m')}`, r.survey.point && `${t('field.point')}: ${r.survey.point}`].filter(Boolean).join(' · ')}</div>
                  {r.survey.note && <div>{r.survey.note}</div>}
                  <Typography.Text type="secondary" style={{ fontSize: 12 }}>
                    {r.survey.by} · <DateText value={r.survey.at} />
                  </Typography.Text>
                </>
              }
            />
          )}

          {manage && active && (
            <Card size="small" title={t('field.nextStep')}>
              <Space wrap>
                {['new', 'survey'].includes(r.status) && (
                  <>
                    {!surveying && (
                      <Button icon={<EnvironmentOutlined />} onClick={() => setDialog('survey')}>
                        {t(r.survey ? 'field.surveyAgain' : 'field.sendSurvey')}
                      </Button>
                    )}
                    {can('customers.manage') && (
                      <Button type="primary" icon={<CheckOutlined />} onClick={() => setDialog('approve')}>
                        {t('field.approve')}
                      </Button>
                    )}
                  </>
                )}
                {['approved', 'installing'].includes(r.status) && (
                  <>
                    {!r.orders.some((o) => o.type === 'installation' && isActiveOrder(o)) && (
                      <Button type="primary" icon={<ToolOutlined />} onClick={() => setDialog('installation')}>
                        {t('field.sendInstall')}
                      </Button>
                    )}
                    {r.customer?.services.length === 0 && can('customers.manage') && (
                      <Button onClick={() => navigate(`/studio/customers/${r.customer.id}?connect=1`)}>{t('cust.addConnection')}</Button>
                    )}
                    <Button
                      onClick={() => confirm({ title: t('field.finishTitle'), content: t('field.finishHelp'), danger: false, request: () => api.post(`${url}/finish`) })}
                    >
                      {t('field.finish')}
                    </Button>
                  </>
                )}
                <Button danger icon={<CloseOutlined />} onClick={() => setDialog('reject')}>
                  {t('field.reject')}
                </Button>
              </Space>
            </Card>
          )}
          {manage && r.status === 'rejected' && (
            <Button onClick={() => confirm({ title: t('field.reopenRequest'), danger: false, request: () => api.post(`${url}/reopen`) })}>{t('field.reopenRequest')}</Button>
          )}

          <Card size="small">
            <Descriptions
              size="small"
              column={{ xs: 1, sm: 2 }}
              items={[
                ['login.mobile', [r.mobile, r.alt_mobile].filter(Boolean).map((m) => (
                  <a key={m} href={`tel:${m}`} style={{ marginInlineEnd: 12 }}>
                    <PhoneOutlined /> {m}
                  </a>
                ))],
                ['cust.package', r.package && `${r.package.name} · ${money(r.package.price)}`],
                ['portal.address', r.address],
                ['cust.area', [r.area, r.zone, r.branch].filter(Boolean).join(', ')],
                ['ticket.source', t(`field.sources.${r.source}`)],
                ['field.receivedAt', <DateText key="d" value={r.created_at} />],
                map && ['field.map', <a key="m" href={map} target="_blank" rel="noopener noreferrer">{t(r.lat != null ? 'field.navigate' : 'field.findOnMap')}</a>],
                r.note && ['field.note', r.note],
                r.customer && ['ticket.customer', <Link key="c" to={`/studio/customers/${r.customer.id}`}>{r.customer.code} — {r.customer.name}</Link>],
                r.customer && ['cust.connections', r.customer.services.length ? r.customer.services.map((s) => <div key={s.id}>{s.package} <StatusTag status={s.status} /></div>) : t('cust.noConnection')],
              ].filter(Boolean).map(([label, children]) => ({ key: label, label: t(label), children: children || '—' }))}
            />
          </Card>

          {r.orders.length > 0 && (
            <Card size="small" title={t('menu.workOrders')}>
              {r.orders.map((o) => (
                <div key={o.id} style={{ display: 'flex', flexWrap: 'wrap', gap: 8, alignItems: 'center', padding: '6px 0' }}>
                  <Typography.Link strong onClick={() => setOrderId(o.id)}>
                    {o.number}
                  </Typography.Link>
                  <WorkTypeTag type={o.type} />
                  <StatusTag status={o.status} label={t(`field.st.${o.status}`)} />
                  <span>{o.assignee?.name ?? t('ticket.unassigned')}</span>
                  {isActiveOrder(o) && <ScheduleText order={o} />}
                </div>
              ))}
            </Card>
          )}

          <Card size="small" title={t('ticket.history')}>
            <FieldTimeline items={r.timeline} labels="req" />
          </Card>
        </Space>
      )}
      {dialog === 'edit' && <RequestForm request={r} onClose={close} />}
      {(dialog === 'survey' || dialog === 'installation') && <ScheduleDrawer request={r} type={dialog} onClose={close} />}
      {dialog === 'approve' && <ApproveDrawer request={r} onClose={close} />}
      {dialog === 'reject' && (
        <ReasonModal title={`${t('field.reject')} — ${r.number}`} okText={t('field.reject')} danger help={t('field.rejectHelp')} request={(reason) => api.post(`${url}/reject`, { reason })} onClose={close} />
      )}
      {orderId && <WorkOrderDrawer id={orderId} onClose={() => setOrderId(null)} />}
    </Drawer>
  )
}

// সার্ভে বা লাইন বসাতে কাকে, কখন পাঠানো হবে
function ScheduleDrawer({ request, type, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: workers } = useWorkers()
  return (
    <FormDrawer
      title={`${t(type === 'survey' ? 'field.sendSurvey' : 'field.sendInstall')} — ${request.number}`}
      submitText={t('field.openOrder')}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post(`/studio/connection-requests/${request.id}/schedule`, { ...withNulls(values), type, is_urgent: !!values.is_urgent })
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Form.Item name="assigned_to" label={t('ticket.assignTo')}>
        <Select allowClear showSearch={{ optionFilterProp: 'label' }} placeholder={t('ticket.assignLater')} options={workerOptions(workers, t, request.branch_id)} />
      </Form.Item>
      <WhenField name="scheduled_at" label={t('field.when')} />
      <Form.Item name="description" label={t('field.instructions')}>
        <Input.TextArea rows={3} maxLength={2000} />
      </Form.Item>
      <Form.Item name="is_urgent" label={t('field.urgent')} valuePropName="checked">
        <Switch />
      </Form.Item>
    </FormDrawer>
  )
}

// অনুমোদন: নতুন কাস্টমার তৈরি, বা আগের কাস্টমারের আরেকটা কানেকশন
function ApproveDrawer({ request, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const same = request.same_mobile.customers[0]
  const [mode, setMode] = useState(same ? 'existing' : 'new')
  return (
    <FormDrawer
      title={`${t('field.approve')} — ${request.number}`}
      submitText={t('field.approve')}
      initialValues={{ customer_id: same?.id, branch_id: request.branch_id, zone_id: request.zone_id, area_id: request.area_id }}
      onClose={onClose}
      onSubmit={async ({ customer_id, note, ...place }) => {
        const res = await api.post(`/studio/connection-requests/${request.id}/approve`, withNulls(mode === 'existing' ? { customer_id, note } : { ...place, note }))
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Radio.Group
        style={{ marginBottom: 16 }}
        optionType="button"
        value={mode}
        onChange={(e) => setMode(e.target.value)}
        options={['new', 'existing'].map((value) => ({ value, label: t(`field.approveMode.${value}`) }))}
      />
      <Typography.Paragraph type="secondary">{t(`field.approveHelp.${mode}`)}</Typography.Paragraph>
      {mode === 'existing' ? (
        <Form.Item name="customer_id" label={t('ticket.customer')} rules={[{ required: true, message: t('login.required') }]}>
          <CustomerSearchSelect initial={same} />
        </Form.Item>
      ) : (
        <PlaceFields branchRequired />
      )}
      <Form.Item name="note" label={t('field.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </FormDrawer>
  )
}
