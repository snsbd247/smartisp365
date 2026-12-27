import { useState } from 'react'
import { Button, Input, Select, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import OnuSignal, { OnuStatus } from '@/components/OnuSignal'
import RowActions from '@/components/RowActions'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { meters } from '@/utils/onu'
import CustomerCell from '../../billing/CustomerCell'
import OnuDrawer from './OnuDrawer'
import { term } from '@/utils/bangla'

const STATES = ['online', 'down', 'offline', 'los', 'dying_gasp', 'unknown', 'removed']

// start = পেজের লিংকে দেওয়া ফিল্টার (device, port, state, level)
export default function OnuList({ devices, start, manage }) {
  const { t } = useTranslation()
  const [filters, setFilters, view] = useFilters(Object.values(start).some(Boolean) ? null : 'onus', { device_id: start.device ? Number(start.device) : undefined, port: start.port, state: start.state, level: start.level })
  const [open, setOpen] = useState(null)
  const set = (patch) => setFilters((f) => ({ ...f, ...patch }))
  return (
    <>
      <DataTable
        url="/studio/network/onus"
        queryKey={['studio', 'onus']}
        filters={filters}
        view={view}
        refetchInterval={60_000}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('olt.searchOnu')} defaultValue={filters.search} onSearch={(search) => set({ search })} style={{ width: 280 }} />
            <Select allowClear placeholder={t('olt.allOlt')} value={filters.device_id} onChange={(device_id) => set({ device_id, port: undefined })} options={devices?.map((d) => ({ value: d.id, label: d.name }))} style={{ width: 180 }} />
            <Select allowClear placeholder={t('olt.anyState')} value={filters.state} onChange={(state) => set({ state })} options={STATES.map((value) => ({ value, label: t(`olt.status.${value}`) }))} style={{ width: 190 }} />
            <Select allowClear placeholder={t('olt.anyLevel')} value={filters.level} onChange={(level) => set({ level })} options={['good', 'weak', 'bad'].map((value) => ({ value, label: t(`olt.level.${value}`) }))} style={{ width: 170 }} />
            <Select
              allowClear
              placeholder={t('olt.anyLink')}
              value={filters.linked}
              onChange={(linked) => set({ linked })}
              options={[
                { value: 1, label: t('olt.linked') },
                { value: 0, label: t('olt.unlinked') },
              ]}
              style={{ width: 190 }}
            />
            {filters.port && (
              <Button onClick={() => set({ port: undefined })}>
                {filters.port} ✕
              </Button>
            )}
          </>
        }
        columns={[
          {
            title: term('ONU'),
            render: (_, o) => (
              <>
                <Typography.Link onClick={() => setOpen(o.id)}>{o.serial || o.mac || `${o.port}:${o.onu_no}`}</Typography.Link>
                <div style={{ fontSize: 12, opacity: 0.75 }}>{[o.name, o.model].filter(Boolean).join(' · ')}</div>
              </>
            ),
          },
          {
            title: t('olt.place'),
            render: (_, o) => (
              <>
                {o.device}
                <div style={{ fontSize: 12 }}>
                  {o.port}
                  {o.onu_no !== null && `:${o.onu_no}`}
                </div>
              </>
            ),
          },
          {
            title: t('common.status'),
            render: (_, o) => (
              <>
                <OnuStatus status={o.status} />
                <div style={{ fontSize: 12, opacity: 0.75 }}>
                  <DateText value={o.removed_at ?? o.status_since} />
                </div>
              </>
            ),
          },
          { title: t('olt.rx'), render: (_, o) => <OnuSignal onu={o} /> },
          { title: t('olt.distance'), dataIndex: 'distance_m', render: (v) => meters(v) ?? '—' },
          { title: t('ticket.customer'), render: (_, o) => (o.customer ? <CustomerCell customer={o.customer} /> : <Typography.Text type="secondary">{t('olt.unlinked')}</Typography.Text>) },
          actionsColumn(t, (o) => <RowActions onView={() => setOpen(o.id)} />),
        ]}
      />
      {open && <OnuDrawer id={open} manage={manage} onClose={() => setOpen(null)} />}
    </>
  )
}
