import { useState } from 'react'
import { Alert, Button, Form, Input, Radio, Segmented, Select, Space, Switch, Tag, Typography } from 'antd'
import { CheckOutlined, WarningOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import PageHeader from '@/components/PageHeader'
import RowActions from '@/components/RowActions'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { actionsColumn } from '@/utils/actionsColumn'
import { withNulls } from '@/utils/form'
import OutageMap from './OutageMap'
import WhenField from './WhenField'

const SCOPES = ['area', 'zone', 'branch', 'pon', 'device', 'router']

// Studio → সাপোর্ট → লাইনের সমস্যা: কোথায় সমস্যা বাছলে সেখানকার কাস্টমাররা পোর্টালে দেখে, চাইলে SMS ও যায়
export default function Outages() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [state, setState] = useState('open')
  const [creating, setCreating] = useState(false)
  const [resolving, setResolving] = useState(null)
  const [editing, setEditing] = useState(null)
  const manage = can('outages.manage')

  return (
    <>
      <PageHeader
        title={t('menu.outages')}
        extra={
          manage && (
            <Button type="primary" icon={<WarningOutlined />} onClick={() => setCreating(true)}>
              {t('outage.new')}
            </Button>
          )
        }
      />
      <Segmented style={{ marginBottom: 16 }} value={state} onChange={setState} options={['open', 'resolved', 'map'].map((value) => ({ value, label: t(`outage.${value}`) }))} />
      {state === 'map' ? <OutageMap /> : <DataTable
        url="/studio/outages"
        queryKey={['studio', 'outages']}
        filters={{ state }}
        columns={[
          {
            title: t('outage.title'),
            key: 't',
            render: (_, o) => (
              <div style={{ minWidth: 200, maxWidth: 360, whiteSpace: 'normal' }}>
                <Typography.Text strong>{o.title}</Typography.Text> <Tag color={o.kind === 'planned' ? 'blue' : 'red'}>{t(`outage.kinds.${o.kind}`)}</Tag>
                {o.message && <div>{o.message}</div>}
                {o.resolution && <Typography.Text type="secondary">{o.resolution}</Typography.Text>}
              </div>
            ),
          },
          { title: t('outage.where'), key: 'w', render: (_, o) => `${t(`outage.scopes.${o.scope_type}`)}: ${o.scope_label}` },
          { title: t('outage.affected'), dataIndex: 'affected', align: 'right' },
          { title: t('outage.starts'), dataIndex: 'starts_at', render: (v) => <DateText value={v} /> },
          state === 'open'
            ? { title: t('outage.expected'), dataIndex: 'expected_at', render: (v) => <DateText value={v} /> }
            : { title: t('outage.resolvedAt'), dataIndex: 'resolved_at', render: (v, o) => <span><DateText value={v} /> {o.resolved_by}</span> },
          state === 'open' &&
            manage &&
            actionsColumn(t, (o) => (
              <RowActions onEdit={() => setEditing(o)}>
                <Button size="small" type="primary" ghost icon={<CheckOutlined />} onClick={() => setResolving(o)}>
                  {t('outage.resolve')}
                </Button>
              </RowActions>
            )),
        ].filter(Boolean)}
      />}
      {creating && <OutageForm onClose={() => setCreating(false)} />}
      {editing && <EditOutage outage={editing} onClose={() => setEditing(null)} />}
      {resolving && <ResolveForm outage={resolving} onClose={() => setResolving(null)} />}
    </>
  )
}

// SMS এর সুইচ ও লেখা (sms.send অনুমতি থাকলে)
function SmsFields({ defaultText }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const form = Form.useFormInstance()
  const on = Form.useWatch('send_sms', form)
  const { data } = useQuery({ queryKey: ['studio', 'outage-options'], queryFn: async () => (await api.get('/studio/outages/options')).data.data })
  if (!can('sms.send')) return null
  return (
    <>
      <Form.Item name="send_sms" label={t('outage.sendSms')} valuePropName="checked">
        <Switch onChange={(v) => v && !form.getFieldValue('sms') && form.setFieldValue('sms', defaultText())} />
      </Form.Item>
      {on && (
        <>
          {data && !data.sms_live && <Alert type="warning" showIcon style={{ marginBottom: 12 }} title={t('outage.smsTest')} />}
          <Form.Item name="sms" label={t('outage.smsText')} extra={t('outage.smsHelp')} rules={[{ required: true, message: t('login.required') }]}>
            <Input.TextArea rows={3} maxLength={1000} />
          </Form.Item>
        </>
      )}
    </>
  )
}

// scope দিলে (ম্যাপ থেকে) জায়গা বাছতে হয় না
export function OutageForm({ onClose, scope, scopeLabel, count }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={t('outage.new')}
      submitText={t('outage.publish')}
      size={520}
      initialValues={{ kind: 'fault', scope_type: 'area' }}
      onClose={onClose}
      onSubmit={async ({ send_sms, sms, place, port, scope_type, ...values }) => {
        const res = await api.post('/studio/outages', { ...values, ...(scope ? { scope_type: 'map', scope } : { scope_type, scope: { id: place, port } }), sms: send_sms ? sms : null })
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Form.Item name="kind" label={t('common.type')}>
        <Radio.Group optionType="button" options={['fault', 'planned'].map((value) => ({ value, label: t(`outage.kinds.${value}`) }))} />
      </Form.Item>
      {scope ? <Alert type="info" showIcon style={{ marginBottom: 16 }} title={scopeLabel} description={t('outage.willReach', { n: count })} /> : <ScopeFields />}
      <Form.Item name="title" label={t('outage.title')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={150} placeholder={t('outage.titleHint')} />
      </Form.Item>
      <Form.Item name="message" label={t('outage.message')} extra={t('outage.messageHelp')}>
        <Input.TextArea rows={3} maxLength={1000} />
      </Form.Item>
      <WhenField name="starts_at" label={t('outage.starts')} extra={t('outage.startsHelp')} />
      <WhenField name="expected_at" label={t('outage.expected')} />
      <SmsFields defaultText={() => t('outage.smsDefault')} />
    </FormDrawer>
  )
}

// খোলা নোটিশের লেখা ও সময় বদলানো; জায়গা বদলায় না
function EditOutage({ outage, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={`${t('common.edit')} — ${outage.title}`}
      size={520}
      initialValues={outage}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.put(`/studio/outages/${outage.id}`, withNulls(values))
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Alert type="info" showIcon style={{ marginBottom: 16 }} title={`${t(`outage.scopes.${outage.scope_type}`)}: ${outage.scope_label}`} description={t('outage.editHelp')} />
      <Form.Item name="kind" label={t('common.type')}>
        <Radio.Group optionType="button" options={['fault', 'planned'].map((value) => ({ value, label: t(`outage.kinds.${value}`) }))} />
      </Form.Item>
      <Form.Item name="title" label={t('outage.title')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input maxLength={150} />
      </Form.Item>
      <Form.Item name="message" label={t('outage.message')} extra={t('outage.messageHelp')}>
        <Input.TextArea rows={3} maxLength={1000} />
      </Form.Item>
      <WhenField name="expected_at" label={t('outage.expected')} />
    </FormDrawer>
  )
}

function ScopeFields() {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const type = Form.useWatch('scope_type', form) ?? 'area'
  const place = Form.useWatch('place', form)
  const port = Form.useWatch('port', form)
  const { data: places } = useCustomerOptions()
  const { data: net } = useQuery({ queryKey: ['studio', 'outage-options'], queryFn: async () => (await api.get('/studio/outages/options')).data.data })
  const zoneName = (id) => places?.zones.find((z) => z.id === id)?.name
  const lists = {
    area: (places?.areas ?? []).map((a) => ({ value: a.id, label: [a.name, zoneName(a.zone_id)].filter(Boolean).join(' · ') })),
    zone: (places?.zones ?? []).map((z) => ({ value: z.id, label: z.name })),
    branch: (places?.branches ?? []).map((b) => ({ value: b.id, label: b.name })),
    router: (net?.routers ?? []).map((r) => ({ value: r.id, label: r.name })),
    device: (net?.olts ?? []).map((d) => ({ value: d.id, label: d.name })),
  }
  lists.pon = lists.device
  const ports = net?.olts.find((d) => d.id === place)?.ports ?? []
  const ready = place && (type !== 'pon' || port)
  const { data: preview, error } = useQuery({
    queryKey: ['studio', 'outage-preview', type, place, port],
    queryFn: async () => (await api.post('/studio/outages/preview', { scope_type: type, scope: { id: place, port } })).data.data,
    enabled: !!ready,
  })

  return (
    <>
      <Form.Item name="scope_type" label={t('outage.where')}>
        <Select
          options={SCOPES.filter((s) => lists[s].length || s === 'area').map((value) => ({ value, label: t(`outage.scopes.${value}`) }))}
          onChange={() => form.setFieldsValue({ place: undefined, port: undefined })}
        />
      </Form.Item>
      <Form.Item name="place" label={t(`outage.scopes.${type === 'pon' ? 'device' : type}`)} rules={[{ required: true, message: t('login.required') }]}>
        <Select showSearch={{ optionFilterProp: 'label' }} options={lists[type]} onChange={() => form.setFieldValue('port', undefined)} />
      </Form.Item>
      {type === 'pon' && (
        <Form.Item name="port" label={t('outage.scopes.pon')} rules={[{ required: true, message: t('login.required') }]}>
          <Select options={ports.map((p) => ({ value: p.port, label: t('outage.portN', { port: p.port, n: p.customers }) }))} />
        </Form.Item>
      )}
      {error && <Alert type="error" showIcon style={{ marginBottom: 16 }} title={apiErrorMessage(error)} />}
      {ready && preview && (
        <Alert
          type={preview.count ? 'info' : 'warning'}
          showIcon
          style={{ marginBottom: 16 }}
          title={preview.count ? t('outage.willReach', { n: preview.count }) : t('outage.nobody')}
          description={preview.sample.map((c) => `${c.code} ${c.name}`).join(', ')}
        />
      )}
    </>
  )
}

function ResolveForm({ outage, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={`${t('outage.resolve')} — ${outage.title}`}
      submitText={t('outage.resolve')}
      onClose={onClose}
      onSubmit={async ({ send_sms, sms, resolution }) => {
        const res = await api.post(`/studio/outages/${outage.id}/resolve`, { resolution: resolution ?? null, sms: send_sms ? sms : null })
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Space orientation="vertical" style={{ width: '100%', marginBottom: 12 }}>
        <Typography.Text type="secondary">{t('outage.resolveHelp', { n: outage.affected })}</Typography.Text>
      </Space>
      <Form.Item name="resolution" label={t('outage.resolution')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
      <SmsFields defaultText={() => t('outage.smsResolved')} />
    </FormDrawer>
  )
}
