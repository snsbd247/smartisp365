import { useState } from 'react'
import { Link, useSearchParams } from 'react-router-dom'
import { Alert, Button, Card, Descriptions, Drawer, Form, Input, InputNumber, Result, Segmented, Select, Skeleton, Space, Typography } from 'antd'
import { CheckOutlined, CloseOutlined, PhoneOutlined, ToolOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import FieldTimeline from '@/components/field/FieldTimeline'
import RequestStages from '@/components/field/RequestStages'
import { isActiveOrder, mapsUrl, workerOptions } from '@/components/field/constants'
import { ScheduleText } from '@/components/field/tags'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import ReasonModal from '@/components/ReasonModal'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { useFieldCounts, useWorkers } from '@/hooks/useField'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { withNulls } from '@/utils/form'
import { money } from '@/utils/money'
import WhenField from '../support/WhenField'
import WorkOrderDrawer from '../support/WorkOrderDrawer'

const VIEWS = ['active', 'pending', 'approved', 'completed', 'rejected', 'cancelled', 'all']
const API = '/studio/service-requests'

function What({ r }) {
  const { t } = useTranslation()
  if (r.type === 'transfer') return <span>→ {[r.new_address, r.place].filter(Boolean).join(', ')}</span>
  const n = r.new_fee - r.old_fee
  return (
    <span>
      {r.from ?? '—'} → <b>{r.to ?? '—'}</b>{' '}
      <Typography.Text type={n > 0 ? 'success' : n < 0 ? 'danger' : 'secondary'}>{n ? t(n > 0 ? 'sreq.more' : 'sreq.less', { amount: money(Math.abs(n)) }) : t('sreq.samePrice')}</Typography.Text>
    </span>
  )
}

// Studio → কাস্টমার → কাস্টমারের অনুরোধ (পোর্টাল থেকে): প্যাকেজ বদল ও লাইন সরানো
export default function ServiceRequests() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [params, setParams] = useSearchParams()
  const [filters, setFilters, filterView] = useFilters('service-requests')
  const [approving, setApproving] = useState(null)
  const { data: counts } = useFieldCounts()
  const view = VIEWS.includes(params.get('status')) ? params.get('status') : 'active'
  const openId = Number(params.get('id')) || null
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const open = (id) => setParams({ ...(view !== 'active' && { status: view }), ...(id && { id }) })

  return (
    <>
      <PageHeader title={t('menu.serviceRequests')} />
      <div style={{ overflowX: 'auto', marginBottom: 16 }}>
        <Segmented
          value={view}
          onChange={(status) => setParams(status === 'active' ? {} : { status })}
          options={VIEWS.map((v) => ({ value: v, label: `${t(`sreq.view.${v}`)}${v === 'pending' && counts?.service_requests ? ` (${counts.service_requests})` : ''}` }))}
        />
      </div>
      <DataTable
        url={API}
        queryKey={['studio', 'service-requests']}
        filters={{ ...filters, status: view }}
        view={filterView}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('sreq.searchHint')} style={{ width: 280 }} defaultValue={filters.search} onSearch={(search) => set({ search })} />
            <Select
              allowClear
              style={{ width: 160 }}
              placeholder={t('sreq.typeLabel')}
              value={filters.type}
              onChange={(type) => set({ type })}
              options={['package', 'transfer'].map((value) => ({ value, label: t(`sreq.type.${value}`) }))}
            />
          </>
        }
        columns={[
          {
            title: t('sreq.request'),
            key: 'r',
            render: (_, r) => (
              <div>
                <Typography.Link strong onClick={() => open(r.id)}>
                  {r.number}
                </Typography.Link>
                <div>{t(`sreq.type.${r.type}`)}</div>
              </div>
            ),
          },
          {
            title: t('ticket.customer'),
            key: 'c',
            render: (_, r) => (
              <div>
                <Link to={`/studio/customers/${r.customer.id}`}>{r.customer.name}</Link>
                <div style={{ color: '#607D8B', fontSize: 13 }}>
                  {r.customer.code} · {r.customer.mobile}
                </div>
              </div>
            ),
          },
          { title: t('sreq.what'), key: 'w', render: (_, r) => <div style={{ maxWidth: 320, whiteSpace: 'normal' }}><What r={r} /></div> },
          { title: t('common.status'), key: 's', render: (_, r) => <StatusTag status={r.status} label={t(`sreq.status.${r.status}`)} /> },
          { title: t('field.receivedAt'), dataIndex: 'created_at', render: (v) => <DateText value={v} /> },
          actionsColumn(t, (r) => (
            <RowActions onView={() => open(r.id)}>
              {r.status === 'pending' && can(r.permission) && (
                <Button size="small" type="primary" icon={<CheckOutlined />} onClick={() => setApproving(r)}>
                  {t('field.approve')}
                </Button>
              )}
            </RowActions>
          )),
        ]}
      />
      {openId && <RequestDrawer key={openId} id={openId} onClose={() => open(null)} />}
      {approving && <ApproveDrawer r={approving} onClose={() => setApproving(null)} />}
    </>
  )
}

function RequestDrawer({ id, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [dialog, setDialog] = useState(null) // approve / reschedule / reject / order
  const { data: r, error } = useQuery({ queryKey: ['studio', 'service-request', id], queryFn: async () => (await api.get(`${API}/${id}`)).data.data })
  const close = () => setDialog(null)
  const manage = r && can(r.permission)
  const active = r && ['pending', 'approved'].includes(r.status)
  const map = r?.type === 'transfer' && mapsUrl({ lat: r.lat, lng: r.lng, address: r.new_address })

  return (
    <Drawer open size={Math.min(720, window.innerWidth)} onClose={onClose} title={r ? `${t(`sreq.type.${r.type}`)} — ${r.number}` : t('sreq.request')}>
      {error ? (
        <Result status={error.response?.status === 404 ? '404' : 'warning'} title={apiErrorMessage(error)} />
      ) : !r ? (
        <Skeleton active />
      ) : (
        <Space orientation="vertical" size={16} style={{ width: '100%' }}>
          <RequestStages request={r} />
          <div style={{ fontSize: 16 }}>
            <What r={r} /> <StatusTag status={r.status} label={t(`sreq.status.${r.status}`)} />
          </div>
          {manage && active && (
            <Card size="small" title={t('field.nextStep')}>
              <Space wrap>
                {r.status === 'pending' && (
                  <Button type="primary" icon={<CheckOutlined />} onClick={() => setDialog('approve')}>
                    {t('field.approve')}
                  </Button>
                )}
                {r.status === 'approved' && !isActiveOrder(r.order) && (
                  <Button type="primary" icon={<ToolOutlined />} onClick={() => setDialog('reschedule')}>
                    {t('sreq.newOrder')}
                  </Button>
                )}
                <Button danger icon={<CloseOutlined />} onClick={() => setDialog('reject')}>
                  {t('field.reject')}
                </Button>
              </Space>
            </Card>
          )}
          <Card size="small">
            <Descriptions
              size="small"
              column={{ xs: 1, sm: 2 }}
              items={[
                ['ticket.customer', <Link key="c" to={`/studio/customers/${r.customer.id}`}>{r.customer.code} — {r.customer.name}</Link>],
                ['login.mobile', <a key="m" href={`tel:${r.customer.mobile}`}><PhoneOutlined /> {r.customer.mobile}</a>],
                ['cust.username', r.username],
                ['field.receivedAt', <DateText key="d" value={r.created_at} />],
                r.type === 'package' && ['sreq.oldFee', money(r.old_fee)],
                r.type === 'package' && ['sreq.newFee', money(r.new_fee)],
                r.type === 'transfer' && ['sreq.oldAddress', r.old_address],
                r.type === 'transfer' && ['sreq.newAddress', [r.new_address, r.place].filter(Boolean).join(', ')],
                map && ['field.map', <a key="g" href={map} target="_blank" rel="noopener noreferrer">{t(r.lat != null ? 'field.navigate' : 'field.findOnMap')}</a>],
                r.preferred_date && ['sreq.preferredDate', <DateText key="p" value={r.preferred_date} withTime={false} />],
                r.note && ['sreq.customerSays', r.note],
                r.invoice && ['sreq.charge', <span key="i">{money(r.invoice.total)} · {r.invoice.number} <StatusTag status={r.invoice.status} /></span>],
                r.reply && ['sreq.officeSays', r.reply],
                r.decided_by && ['sreq.decidedBy', <span key="b">{r.decided_by} · <DateText value={r.decided_at} /></span>],
              ].filter(Boolean).map(([label, children]) => ({ key: label, label: t(label), children: children || '—' }))}
            />
          </Card>
          {r.order && (
            <Card size="small" title={t('menu.workOrders')}>
              <Space wrap>
                <Typography.Link strong onClick={() => setDialog('order')}>
                  {r.order.number}
                </Typography.Link>
                <StatusTag status={r.order.status} label={t(`field.st.${r.order.status}`)} />
                <span>{r.order.assignee?.name ?? t('ticket.unassigned')}</span>
                {isActiveOrder(r.order) && <ScheduleText order={r.order} />}
              </Space>
            </Card>
          )}
          <Card size="small" title={t('ticket.history')}>
            <FieldTimeline items={r.timeline} labels="sreq" />
          </Card>
        </Space>
      )}
      {dialog === 'approve' && <ApproveDrawer r={r} onClose={close} />}
      {dialog === 'reschedule' && <ApproveDrawer r={r} again onClose={close} />}
      {dialog === 'reject' && (
        <ReasonModal title={`${t('field.reject')} — ${r.number}`} okText={t('field.reject')} danger help={t('sreq.rejectHelp')} request={(reason) => api.post(`${API}/${id}/reject`, { reason })} onClose={close} />
      )}
      {dialog === 'order' && <WorkOrderDrawer id={r.order.id} onClose={close} />}
    </Drawer>
  )
}

// অনুমোদন: প্যাকেজ হলে এক চাপেই, লাইন সরানো হলে চার্জ ও টেকনিশিয়ান। again = আগের কাজ বাতিল হওয়ার পর নতুন কাজ
function ApproveDrawer({ r, again = false, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const transfer = r.type === 'transfer'
  return (
    <FormDrawer
      title={`${t(again ? 'sreq.newOrder' : 'field.approve')} — ${r.number}`}
      submitText={t(again ? 'field.openOrder' : 'field.approve')}
      initialValues={transfer ? { zone_id: r.new_zone_id ?? undefined, area_id: r.new_area_id ?? undefined, scheduled_at: r.preferred_date ? `${r.preferred_date} 10:00:00` : undefined } : undefined}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.post(`${API}/${r.id}/${again ? 'reschedule' : 'approve'}`, withNulls(values))
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Typography.Paragraph>
        {r.customer.code} — {r.customer.name}
        <br />
        <What r={r} />
      </Typography.Paragraph>
      {r.note && <Alert type="info" title={`${t('sreq.customerSays')}: ${r.note}`} style={{ marginBottom: 16 }} />}
      {transfer ? <TransferFields r={r} again={again} /> : (
        <Form.Item name="monthly_fee" label={t('sreq.specialFee')} extra={t('sreq.specialFeeHelp')}>
          <InputNumber min={0} max={9999999} prefix="৳" style={{ width: '100%' }} />
        </Form.Item>
      )}
      {!again && (
        <Form.Item name="reply" label={t('sreq.replyLabel')}>
          <Input.TextArea rows={2} maxLength={500} />
        </Form.Item>
      )}
      {!transfer && <Alert type="info" showIcon title={t('sreq.packageApproveHelp')} />}
    </FormDrawer>
  )
}

function TransferFields({ r, again }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const { data: places } = useCustomerOptions()
  const { data: workers } = useWorkers()
  const zoneId = Form.useWatch('zone_id', form)
  const named = (list) => list.map((x) => ({ value: x.id, label: x.name }))
  return (
    <>
      {!again && (
        <>
          <Form.Item name="charge" label={t('sreq.charge')} extra={t('sreq.chargeHelp')}>
            <InputNumber min={0} max={999999} prefix="৳" style={{ width: '100%' }} />
          </Form.Item>
          <Form.Item name="zone_id" label={t('sreq.newZone')}>
            <Select allowClear showSearch={{ optionFilterProp: 'label' }} options={named((places?.zones ?? []).filter((z) => z.branch_id === r.customer.branch_id))} onChange={() => form.setFieldValue('area_id', undefined)} />
          </Form.Item>
          <Form.Item name="area_id" label={t('sreq.newArea')}>
            <Select allowClear showSearch={{ optionFilterProp: 'label' }} options={named((places?.areas ?? []).filter((a) => a.zone_id === zoneId))} />
          </Form.Item>
        </>
      )}
      <Form.Item name="assigned_to" label={t('ticket.assignTo')}>
        <Select allowClear showSearch={{ optionFilterProp: 'label' }} placeholder={t('ticket.assignLater')} options={workerOptions(workers, t, r.customer.branch_id)} />
      </Form.Item>
      <WhenField name="scheduled_at" label={t('field.when')} extra={r.preferred_date && `${t('sreq.preferredDate')}: ${dayjs(r.preferred_date).format('DD-MM-YYYY')}`} />
      <Form.Item name="description" label={t('field.instructions')}>
        <Input.TextArea rows={2} maxLength={1000} />
      </Form.Item>
    </>
  )
}
