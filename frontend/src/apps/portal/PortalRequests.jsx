import { lazy, Suspense, useState } from 'react'
import { Alert, Button, Card, Col, Empty, Form, Input, Popconfirm, Row, Segmented, Select, Skeleton, Typography } from 'antd'
import { AimOutlined, EnvironmentOutlined, SwapOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import { useSearchParams } from 'react-router-dom'
import api from '@/api/client'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import FormDrawer from '@/components/FormDrawer'
import RequestStages from '@/components/field/RequestStages'
import { currentPosition } from '@/components/field/constants'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { withNulls } from '@/utils/form'
import { money, speed } from '@/utils/money'
import PagedList from './PagedList'

const LeafletMap = lazy(() => import('@/components/gis/LeafletMap'))

// মাসে কত বাড়বে বা কমবে
function Difference({ from, to }) {
  const { t } = useTranslation()
  const n = Math.round((to - from) * 100) / 100
  if (!n) return <Typography.Text type="secondary">{t('sreq.samePrice')}</Typography.Text>
  return <Typography.Text type={n > 0 ? 'warning' : 'success'}>{t(n > 0 ? 'sreq.more' : 'sreq.less', { amount: money(Math.abs(n)) })}</Typography.Text>
}

// পোর্টাল → অনুরোধ: প্যাকেজ বাড়ানো/কমানো, লাইন নতুন ঠিকানায় নেওয়া; প্রতিটা অনুরোধ কোন ধাপে আছে
export default function PortalRequests() {
  const { t } = useTranslation()
  const { run } = useAction()
  // হোমের আপগ্রেড অফার থেকে এলে (?line=..&package=..) প্যাকেজ বদলের ফর্ম আগেই খোলা ও বসানো থাকে
  const [params, setParams] = useSearchParams()
  const [picked] = useState(() => ({ line: Number(params.get('line')) || null, package: Number(params.get('package')) || null }))
  const [form, setForm] = useState(() => (picked.line && picked.package ? 'package' : null))
  const closeForm = () => {
    setForm(null)
    if (params.size) setParams({}, { replace: true })
  }
  const { data: options } = useQuery({ queryKey: ['customer', 'request-options'], queryFn: async () => (await api.get('/customer/requests/options')).data.data })
  const services = options?.services ?? []
  const free = (type) => services.filter((s) => !s.open.includes(type))

  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('sreq.title')}
      </Typography.Title>
      {options && !services.length ? (
        <Alert type="info" showIcon title={t('sreq.noLine')} style={{ marginBottom: 12 }} />
      ) : (
        <Row gutter={12} style={{ marginBottom: 12 }}>
          {[
            ['package', <SwapOutlined key="i" />],
            ['transfer', <EnvironmentOutlined key="i" />],
          ].map(([type, icon]) => (
            <Col span={12} key={type}>
              <Button block size="large" icon={icon} disabled={!options || !free(type).length} onClick={() => setForm(type)} style={{ height: 'auto', minHeight: 52, whiteSpace: 'normal' }}>
                {t(`sreq.type.${type}`)}
              </Button>
              {options && !free(type).length && <div style={{ color: '#607D8B', fontSize: 12, textAlign: 'center' }}>{t('sreq.waiting')}</div>}
            </Col>
          ))}
        </Row>
      )}

      <PagedList
        url="/customer/requests"
        empty={t('sreq.none')}
        renderItem={(r) => (
          <>
            <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
              <Typography.Text strong>{t(`sreq.type.${r.type}`)}</Typography.Text>
              <StatusTag status={r.status} label={t(`sreq.status.${r.status}`)} />
            </div>
            <div style={{ color: '#607D8B', fontSize: 13, marginBottom: 6 }}>
              {[r.number, r.username].filter(Boolean).join(' · ')} · <DateText value={r.created_at} />
            </div>
            {r.type === 'package' ? (
              <div>
                {r.from ?? '—'} → <b>{r.to ?? '—'}</b> · <Difference from={r.old_fee} to={r.new_fee} />
              </div>
            ) : (
              <div>
                <b>{r.new_address}</b>
                {r.place && <span>, {r.place}</span>}
                {r.charge > 0 && (
                  <div>
                    {t('sreq.charge')}: {money(r.charge)}
                  </div>
                )}
                {['open', 'in_progress'].includes(r.visit?.status) && (
                  <div>
                    {r.visit.scheduled_at ? (
                      <>
                        {t('sreq.visitOn')} <DateText value={r.visit.scheduled_at} />
                        {r.visit.staff && ` · ${r.visit.staff}`}
                      </>
                    ) : (
                      t('sreq.visitSoon')
                    )}
                  </div>
                )}
              </div>
            )}
            {r.reply && <Alert type={r.status === 'rejected' ? 'error' : 'info'} title={`${t('sreq.officeSays')}: ${r.reply}`} style={{ margin: '8px 0' }} />}
            {!['rejected', 'cancelled'].includes(r.status) && (
              <div style={{ margin: '10px 0 4px' }}>
                <RequestStages request={r} vertical />
              </div>
            )}
            {r.status === 'pending' && (
              <Popconfirm title={t('sreq.withdrawAsk')} okText={t('common.yes')} cancelText={t('common.cancel')} onConfirm={() => run(() => api.post(`/customer/requests/${r.id}/cancel`))}>
                <Button size="small">{t('sreq.withdraw')}</Button>
              </Popconfirm>
            )}
          </>
        )}
      />
      {form === 'package' && <PackageForm options={options} services={free('package')} picked={picked} onClose={closeForm} />}
      {form === 'transfer' && <TransferForm options={options} services={free('transfer')} onClose={() => setForm(null)} />}
    </>
  )
}

const lineName = (s) => [s.package, s.username].filter(Boolean).join(' — ')

function useSend() {
  const queryClient = useQueryClient()
  return async (url, values) => {
    const res = await api.post(url, withNulls(values))
    queryClient.invalidateQueries({ queryKey: ['customer'] })
    return res
  }
}

function PackageForm({ options, services, picked, onClose }) {
  const { t } = useTranslation()
  const send = useSend()
  const line = picked?.line && services.some((s) => s.id === picked.line) ? picked.line : services[0].id
  return (
    <FormDrawer
      title={t('sreq.type.package')}
      submitText={t('portal.sendRequest')}
      initialValues={{ customer_service_id: line, package_id: line === picked?.line ? picked.package : undefined }}
      onClose={onClose}
      onSubmit={(values) => send('/customer/requests/package', values)}
    >
      <LineSelect services={services} />
      <Form.Item noStyle shouldUpdate={(a, b) => a.customer_service_id !== b.customer_service_id}>
        {({ getFieldValue }) => {
          const line = services.find((s) => s.id === getFieldValue('customer_service_id'))
          return (
            <>
              <Typography.Paragraph>
                {t('portal.currentPackage')}: <b>{line.package ?? '—'}</b> · {money(line.monthly)}/{t('portal.month')}
              </Typography.Paragraph>
              <Form.Item key={line.id} name="package_id" rules={[{ required: true, message: t('sreq.pickPackage') }]}>
                <PackagePicker line={line} packages={options.packages.filter((p) => p.connection_type === line.connection_type && p.id !== line.package_id)} />
              </Form.Item>
            </>
          )
        }}
      </Form.Item>
      <Form.Item name="note" label={t('portal.noteOptional')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
      <Alert type="info" showIcon title={t('sreq.packageHelp')} />
    </FormDrawer>
  )
}

function PackagePicker({ line, packages, value, onChange }) {
  const { t } = useTranslation()
  const price = (p) => Math.max(0, p.price - line.discount)
  const groups = { up: packages.filter((p) => price(p) >= line.monthly), down: packages.filter((p) => price(p) < line.monthly) }
  const [side, setSide] = useState(groups.up.length ? 'up' : 'down')
  return (
    <>
      <Segmented
        block
        value={side}
        onChange={(v) => {
          setSide(v)
          onChange(undefined)
        }}
        options={['up', 'down'].map((v) => ({ value: v, label: `${t(`sreq.${v}`)} (${groups[v].length})` }))}
        style={{ marginBottom: 12 }}
      />
      {!groups[side].length && <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t(`sreq.no.${side}`)} />}
      <div role="radiogroup" style={{ display: 'grid', gap: 8 }}>
        {groups[side].map((p) => (
          <button
            key={p.id}
            type="button"
            role="radio"
            aria-checked={value === p.id}
            onClick={() => onChange(p.id)}
            style={{
              display: 'flex',
              justifyContent: 'space-between',
              gap: 12,
              padding: '10px 12px',
              borderRadius: 10,
              border: `2px solid ${value === p.id ? '#1565C0' : 'rgba(128,128,128,.3)'}`,
              background: value === p.id ? 'rgba(21,101,192,.08)' : 'transparent',
              color: 'inherit',
              cursor: 'pointer',
              textAlign: 'left',
              font: 'inherit',
            }}
          >
            <span>
              <b>{p.name}</b>
              <span style={{ display: 'block', fontSize: 13, color: '#607D8B' }}>{speed(p.download_kbps)}</span>
            </span>
            <span style={{ textAlign: 'right' }}>
              <b>{money(price(p))}</b>
              <span style={{ display: 'block', fontSize: 13 }}>
                {p.validity === 1 && p.validity_unit === 'month' ? <Difference from={line.monthly} to={price(p)} /> : `${p.validity} ${t(`pkg.units.${p.validity_unit}`)}`}
              </span>
            </span>
          </button>
        ))}
      </div>
    </>
  )
}

function TransferForm({ options, services, onClose }) {
  const { t } = useTranslation()
  const send = useSend()
  return (
    <FormDrawer
      title={t('sreq.type.transfer')}
      submitText={t('portal.sendRequest')}
      initialValues={{ customer_service_id: services[0].id }}
      onClose={onClose}
      onSubmit={({ place, ...values }) => send('/customer/requests/transfer', { ...values, lat: place?.lat, lng: place?.lng })}
    >
      <LineSelect services={services} />
      {options.address && (
        <Typography.Paragraph>
          {t('sreq.oldAddress')}: <b>{options.address}</b>
        </Typography.Paragraph>
      )}
      <Form.Item name="address" label={t('sreq.newAddress')} rules={[{ required: true, whitespace: true, message: t('sreq.addressRequired') }]}>
        <Input.TextArea rows={2} maxLength={500} placeholder={t('sreq.addressHint')} />
      </Form.Item>
      {options.zones.length > 0 && <ZoneArea options={options} />}
      <Form.Item name="place" label={t('sreq.onMap')} extra={t('sreq.onMapHelp')}>
        <PlacePicker settings={options.map} />
      </Form.Item>
      <DateField name="preferred_date" label={t('sreq.preferredDate')} disabledDate={(d) => d.isBefore(dayjs().startOf('day')) || d.isAfter(dayjs().add(11, 'month'))} />
      <Form.Item name="note" label={t('portal.noteOptional')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
      <Alert type="info" showIcon title={t('sreq.transferHelp')} />
    </FormDrawer>
  )
}

function LineSelect({ services }) {
  const { t } = useTranslation()
  return (
    <Form.Item name="customer_service_id" label={t('portal.connection')} hidden={services.length < 2}>
      <Select options={services.map((s) => ({ value: s.id, label: lineName(s) }))} />
    </Form.Item>
  )
}

function ZoneArea({ options }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const zoneId = Form.useWatch('zone_id', form)
  const areas = options.areas.filter((a) => a.zone_id === zoneId)
  const named = (list) => list.map((x) => ({ value: x.id, label: x.name }))
  return (
    <Row gutter={12}>
      <Col span={12}>
        <Form.Item name="zone_id" label={t('report.zone')}>
          <Select allowClear showSearch={{ optionFilterProp: 'label' }} options={named(options.zones)} onChange={() => form.setFieldValue('area_id', undefined)} />
        </Form.Item>
      </Col>
      <Col span={12}>
        <Form.Item name="area_id" label={t('cust.area')}>
          <Select allowClear disabled={!areas.length} showSearch={{ optionFilterProp: 'label' }} options={named(areas)} />
        </Form.Item>
      </Col>
    </Row>
  )
}

// ম্যাপে চাপ দিয়ে, বা নতুন বাসায় থাকলে ফোনের GPS দিয়ে (HTTPS এ)
function PlacePicker({ settings, value, onChange }) {
  const { t } = useTranslation()
  const [busy, setBusy] = useState(false)
  const [focus, setFocus] = useState(null)
  async function locate() {
    setBusy(true)
    const spot = await currentPosition()
    setBusy(false)
    if (!spot) return
    onChange({ lat: spot.lat, lng: spot.lng })
    setFocus({ ...spot, key: Date.now() })
  }
  return (
    <Card size="small" styles={{ body: { padding: 0 } }}>
      <Suspense fallback={<Skeleton.Node active style={{ width: '100%', height: 240 }} />}>
        <LeafletMap settings={settings} marker={value} focus={focus} drawing onMap={onChange} height={240} />
      </Suspense>
      <div style={{ display: 'flex', gap: 8, padding: 8 }}>
        {window.isSecureContext && (
          <Button size="small" icon={<AimOutlined />} loading={busy} onClick={locate}>
            {t('sreq.iAmHere')}
          </Button>
        )}
        {value && (
          <Button size="small" onClick={() => onChange(undefined)}>
            {t('sreq.clearPlace')}
          </Button>
        )}
      </div>
    </Card>
  )
}
