import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Button, Card, DatePicker, Input, Segmented, Select, Skeleton, Space, Typography } from 'antd'
import { PlusOutlined, SettingOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PageHeader from '@/components/PageHeader'
import { WORK_TYPES, workerOptions } from '@/components/field/constants'
import ListTable from '@/components/table/ListTable'
import { useFieldCounts, useWorkers } from '@/hooks/useField'
import { useFilters } from '@/hooks/useFilters'
import FieldSettings from './FieldSettings'
import WorkOrderDrawer from './WorkOrderDrawer'
import WorkOrderForm from './WorkOrderForm'
import WorkOrderTable from './WorkOrderTable'

const VIEWS = {
  active: { status: 'active' },
  today: { today: 1 },
  overdue: { overdue: 1 },
  unassigned: { status: 'active', assigned: 'none' },
  completed: { status: 'completed' },
  all: { status: 'all' },
}

// Studio → সাপোর্ট → ওয়ার্ক অর্ডার (মাঠের কাজ) ও কর্মীভিত্তিক হিসাব
export default function WorkOrders() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [params, setParams] = useSearchParams()
  const [filters, setFilters, filterView] = useFilters('work-orders')
  const [dialog, setDialog] = useState(null)
  const { data: counts } = useFieldCounts()
  const { data: workers } = useWorkers()
  const view = params.get('view') === 'report' || VIEWS[params.get('view')] ? params.get('view') : 'active'
  const openId = Number(params.get('id')) || null
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const open = (id) => setParams({ ...(view !== 'active' && { view }), ...(id && { id }) })
  const count = { active: counts?.orders, today: counts?.orders_today, overdue: counts?.orders_overdue, unassigned: counts?.orders_unassigned }

  return (
    <>
      <PageHeader
        title={t('menu.workOrders')}
        extra={
          <Space wrap>
            {can('settings.manage') && (
              <Button icon={<SettingOutlined />} onClick={() => setDialog('settings')}>
                {t('field.settings')}
              </Button>
            )}
            {can('field.manage') && (
              <Button type="primary" icon={<PlusOutlined />} onClick={() => setDialog('new')}>
                {t('field.newOrder')}
              </Button>
            )}
          </Space>
        }
      />
      <div style={{ overflowX: 'auto', marginBottom: 16 }}>
        <Segmented
          value={view}
          onChange={(v) => setParams(v === 'active' ? {} : { view: v })}
          options={[...Object.keys(VIEWS), 'report'].map((v) => ({ value: v, label: `${t(`field.oviews.${v}`)}${count[v] ? ` (${count[v]})` : ''}` }))}
        />
      </div>
      {view === 'report' ? (
        <Report />
      ) : (
        <WorkOrderTable
          filters={{ ...filters, ...VIEWS[view] }}
          view={filterView}
          onOpen={(r) => open(r.id)}
          toolbar={
            <>
              <Input.Search allowClear placeholder={t('field.orderSearch')} style={{ width: 280 }} defaultValue={filters.search} onSearch={(search) => set({ search })} />
              <Select allowClear style={{ width: 170 }} placeholder={t('common.type')} value={filters.type} onChange={(type) => set({ type })} options={WORK_TYPES.map((value) => ({ value, label: t(`field.types.${value}`) }))} />
              {view !== 'unassigned' && (
                <Select allowClear showSearch={{ optionFilterProp: 'label' }} style={{ width: 230 }} placeholder={t('ticket.assignee')} value={filters.assigned} onChange={(assigned) => set({ assigned })} options={workerOptions(workers, t)} />
              )}
            </>
          }
        />
      )}
      {openId && <WorkOrderDrawer key={openId} id={openId} onClose={() => open(null)} />}
      {dialog === 'new' && <WorkOrderForm onClose={() => setDialog(null)} onCreated={(o) => open(o.id)} />}
      {dialog === 'settings' && <FieldSettings onClose={() => setDialog(null)} />}
    </>
  )
}

// কে কত কাজ করল
function Report() {
  const { t } = useTranslation()
  const [range, setRange] = useState([dayjs().startOf('month'), dayjs()])
  const params = { from: range[0].format('YYYY-MM-DD'), to: range[1].format('YYYY-MM-DD') }
  const { data } = useQuery({ queryKey: ['studio', 'work-report', params], queryFn: async () => (await api.get('/studio/work-orders/report', { params })).data.data })
  const num = (key) => ({ title: t(`field.rep.${key}`), dataIndex: key, align: 'right', render: (v) => v || '—' })
  return (
    <Card>
      <DatePicker.RangePicker value={range} format="DD-MM-YYYY" allowClear={false} onChange={setRange} style={{ marginBottom: 12 }} />
      {!data ? (
        <Skeleton active />
      ) : (
        <ListTable
          title={`${t('menu.workOrders')} (${range.map((d) => d.format('DD-MM-YYYY')).join(' – ')})`}
          name="work-report"
          rowKey="id"
          size="middle"
          pagination={false}
          scroll={{ x: 'max-content' }}
          dataSource={data}
          columns={[
            { title: t('common.name'), dataIndex: 'name' },
            num('done'),
            {
              title: t('common.type'),
              dataIndex: 'by_type',
              render: (types) =>
                Object.entries(types)
                  .map(([k, n]) => `${t(`field.types.${k}`)} ${n}`)
                  .join(', ') || '—',
            },
            num('open'),
            { ...num('avg_minutes'), render: (v) => (v === null ? '—' : t('ticket.time.m', { m: v })) },
            num('late'),
            num('failed_visits'),
            num('no_gps'),
            num('far'),
            num('no_otp'),
          ]}
        />
      )}
      <Typography.Paragraph type="secondary" style={{ marginTop: 12, marginBottom: 0 }}>
        {t('field.repHelp')}
      </Typography.Paragraph>
    </Card>
  )
}
