import { useState } from 'react'
import { useNavigate, useSearchParams } from 'react-router-dom'
import { Button, DatePicker, Input, Segmented, Select, Space } from 'antd'
import { PlusOutlined, SettingOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import PageHeader from '@/components/PageHeader'
import { TICKET_PRIORITIES, TICKET_SOURCES, TICKET_STATUSES, assigneeOptions } from '@/components/tickets/constants'
import { useFilters } from '@/hooks/useFilters'
import { useTicketCounts, useTicketOptions } from '@/hooks/useTickets'
import { rangeOf } from '@/utils/range'
import TicketDrawer from './TicketDrawer'
import TicketFormDrawer from './TicketFormDrawer'
import TicketTable from './TicketTable'

// কোন ট্যাবে কোন ফিল্টার (backend TicketController::query)
const VIEWS = {
  active: { status: 'active' },
  mine: { status: 'active', assigned: 'me' },
  unassigned: { status: 'active', assigned: 'none' },
  overdue: { overdue: 1 },
  all: { status: 'all' },
}

// Studio → সাপোর্ট → টিকেট। URL: ?view=…, ?id=… (খোলা টিকেট); ড্যাশবোর্ড থেকে ?overdue=1 / ?assigned=none
export default function Tickets() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const [filters, setFilters, filterView] = useFilters('tickets')
  const [creating, setCreating] = useState(false)
  const { data: counts } = useTicketCounts()
  const { data: options } = useTicketOptions()

  const view = VIEWS[params.get('view')] ? params.get('view') : params.get('overdue') ? 'overdue' : params.get('assigned') === 'none' ? 'unassigned' : 'active'
  const openId = Number(params.get('id')) || null
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const withParam = (change) =>
    setParams((current) => {
      const next = new URLSearchParams(current)
      change(next)
      return next
    })
  const open = (id) => withParam((p) => p.set('id', id))
  const close = () => withParam((p) => p.delete('id'))

  const { status, assigned, ...rest } = filters
  const merged = view === 'all' ? { ...rest, status: status ?? 'all', assigned } : { ...rest, ...VIEWS[view], assigned: VIEWS[view].assigned ?? assigned }
  const count = (key) => (counts?.[key] === undefined ? t(`ticket.views.${key}`) : `${t(`ticket.views.${key}`)} (${counts[key]})`)

  return (
    <>
      <PageHeader
        title={t('menu.tickets')}
        extra={
          <Space wrap>
            {can('settings.manage') && (
              <Button icon={<SettingOutlined />} onClick={() => navigate('/studio/settings/tickets')}>
                {t('menu.ticketSettings')}
              </Button>
            )}
            {can('tickets.manage') && (
              <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreating(true)}>
                {t('ticket.new')}
              </Button>
            )}
          </Space>
        }
      />
      <div style={{ overflowX: 'auto', marginBottom: 16 }}>
        <Segmented
          value={view}
          onChange={(v) => setParams({ view: v })}
          options={['active', 'mine', 'unassigned', 'overdue', 'all'].map((key) => ({ value: key, label: key === 'all' ? t('ticket.views.all') : count(key) }))}
        />
      </div>
      <TicketTable
        url="/studio/tickets"
        queryKey={['studio', 'tickets']}
        filters={merged}
        view={filterView}
        onOpen={(r) => open(r.id)}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('ticket.searchHint')} style={{ width: 280 }} defaultValue={filters.search} onSearch={(search) => set({ search })} />
            {view === 'all' && (
              <Select
                allowClear
                style={{ width: 150 }}
                placeholder={t('common.status')}
                value={status}
                onChange={(v) => set({ status: v })}
                options={TICKET_STATUSES.map((value) => ({ value, label: t(`status.${value}`) }))}
              />
            )}
            <Select
              allowClear
              style={{ width: 140 }}
              placeholder={t('ticket.priority')}
              value={filters.priority}
              onChange={(priority) => set({ priority })}
              options={TICKET_PRIORITIES.map((value) => ({ value, label: t(`ticket.priorities.${value}`) }))}
            />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              style={{ width: 190 }}
              placeholder={t('ticket.category')}
              value={filters.category_id}
              onChange={(category_id) => set({ category_id })}
              options={(options?.categories ?? []).map((c) => ({ value: c.id, label: c.name }))}
            />
            {!VIEWS[view].assigned && (
              <Select
                allowClear
                showSearch={{ optionFilterProp: 'label' }}
                style={{ width: 200 }}
                placeholder={t('ticket.assignee')}
                value={assigned}
                onChange={(v) => set({ assigned: v })}
                options={[{ value: 'none', label: t('ticket.unassigned') }, ...assigneeOptions(options?.assignees, t)]}
              />
            )}
            <Select
              allowClear
              style={{ width: 140 }}
              placeholder={t('ticket.source')}
              value={filters.source}
              onChange={(source) => set({ source })}
              options={TICKET_SOURCES.map((value) => ({ value, label: t(`ticket.sources.${value}`) }))}
            />
            {view === 'all' && (
              <DatePicker.RangePicker
                format="DD-MM-YYYY"
                value={rangeOf(filters)}
                onChange={(range) => set({ from: range?.[0]?.format('YYYY-MM-DD'), to: range?.[1]?.format('YYYY-MM-DD') })}
              />
            )}
          </>
        }
      />
      {openId && <TicketDrawer id={openId} onClose={close} />}
      {creating && <TicketFormDrawer onClose={() => setCreating(false)} onCreated={(ticket) => open(ticket.id)} />}
    </>
  )
}
