import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { App, Button, Checkbox, Dropdown, Input, Select } from 'antd'
import { AppstoreAddOutlined, CaretRightOutlined, ClockCircleOutlined, DeleteOutlined, DownloadOutlined, DownOutlined, FileTextOutlined, GiftOutlined, MessageOutlined, PlusOutlined, PoweroffOutlined, TeamOutlined, UploadOutlined, UserDeleteOutlined, WifiOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import Face from '@/components/Face'
import NidScanButton from '@/components/NidScanButton'
import OnlineTag from '@/components/OnlineTag'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import Tiles from '@/components/Tiles'
import TypeTag from '@/components/TypeTag'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { useCustomerSummary } from '@/hooks/useCustomerSummary'
import { useRouters } from '@/hooks/useRouters'
import { actionsColumn } from '@/utils/actionsColumn'
import { download } from '@/utils/download'
import { num } from '@/utils/money'
import BulkSmsDrawer from '../sms/BulkSmsDrawer'
import { BulkExtendDrawer, BulkPackageDrawer } from './BulkDrawers'
import { CONNECTION_TYPES, CUSTOMER_STATUSES } from './constants'
import CustomerActions from './CustomerActions'
import CustomerFormModal from './CustomerFormModal'
import ImportDrawer from './ImportDrawer'

// উপরের কার্ড; চাপলে তালিকায় শুধু সেই স্ট্যাটাসের কাস্টমার
const CARDS = [
  [null, TeamOutlined, 'blue'],
  ['active', WifiOutlined, 'green'],
  ['suspended', PoweroffOutlined, 'red'],
  ['pending', ClockCircleOutlined, 'orange'],
  ['free', GiftOutlined, 'purple'],
  ['left', UserDeleteOutlined, 'grey'],
]

// একসাথে চালু/বন্ধ: কাস্টমারের যে কানেকশনগুলো from অবস্থায় আছে সবগুলো to হয়
const hasLine = (c, status) => c.services.some((s) => s.status === status)
async function setLines(c, from, to) {
  for (const s of c.services.filter((x) => x.status === from)) await api.put(`/studio/services/${s.id}/status`, { status: to })
}

// Studio → সব কাস্টমার। হেডারের সার্চ আর ড্যাশবোর্ডের কার্ড ?q= / ?status= / ?expiring_days= দিয়ে এখানে আসে।
export default function CustomerList() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { can } = useAuth()
  const navigate = useNavigate()
  const [params, setParams] = useSearchParams()
  const { data: options } = useCustomerOptions()
  const { data: routers } = useRouters()
  const { data: summary } = useCustomerSummary(true)
  const [importing, setImporting] = useState(false)
  const [exporting, setExporting] = useState(false)
  const [open, setOpen] = useState(null) // blank-form / extend / package
  const [texting, setTexting] = useState(null) // SMS এর জন্য বাছা কাস্টমার

  const filters = Object.fromEntries(params)
  const { q, ...rest } = filters
  const apiFilters = { search: q, ...rest }

  // ফিল্টার URL এ থাকে, তাই প্রোফাইল থেকে Back করলে তালিকা আগের মতোই পাওয়া যায়
  function set(changes) {
    const next = { ...filters, ...changes }
    setParams(Object.fromEntries(Object.entries(next).filter(([, v]) => v !== undefined && v !== null && v !== '')), { replace: true })
  }

  async function exportExcel() {
    setExporting(true)
    try {
      await download('/studio/customers/export', { filter: apiFilters })
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setExporting(false)
    }
  }

  const select = (name, placeholder, items, onChange) => (
    <Select allowClear showSearch={{ optionFilterProp: 'label' }} placeholder={placeholder} value={filters[name]} onChange={onChange || ((value) => set({ [name]: value }))} options={items} />
  )
  const named = (list = []) => list.map((x) => ({ value: String(x.id), label: x.name }))
  const zones = options?.zones.filter((z) => !filters.branch_id || String(z.branch_id) === filters.branch_id)
  const areas = options?.areas.filter((a) => !filters.zone_id || String(a.zone_id) === filters.zone_id)
  const total = Object.entries(summary?.by_status ?? {}).reduce((sum, [status, n]) => (status === 'hotspot' ? sum : sum + n), 0) // WiFi কোডের কাস্টমার মাসিক তালিকায় নেই

  const lines = (render) => (_, c) => c.services.length ? c.services.map((s) => <div key={s.id}>{render(s)}</div>) : '—'

  const columns = [
    { title: t('cust.code'), dataIndex: 'code', render: (code, c) => <Link to={`/studio/customers/${c.id}`}><strong>{code}</strong></Link> },
    {
      title: t('common.name'),
      dataIndex: 'name',
      render: (name, c) => (
        <Link to={`/studio/customers/${c.id}`} className="person" style={{ color: 'inherit' }}>
          <Face name={name} /> {name}
        </Link>
      ),
    },
    { title: t('login.mobile'), dataIndex: 'mobile' },
    { title: t('cust.area'), dataIndex: 'area', render: (v, c) => <span title={c.location}>{v || '—'}</span> },
    { title: t('cust.package'), key: 'package', render: lines((s) => <span title={s.username}>{s.package}</span>) },
    { title: t('cust.type'), key: 'type', render: lines((s) => <TypeTag type={s.connection_type} />) },
    { title: t('common.status'), dataIndex: 'status', render: (status) => <StatusTag status={status} /> },
    routers?.length > 0 && { title: t('net.online'), key: 'online', render: lines((s) => <OnlineTag online={s.is_online} /> ) },
    { title: t('cust.expiry'), key: 'expiry', render: lines((s) => <DateText value={s.expiry_at} withTime={false} />) },
    { title: t('bill.due'), dataIndex: 'balance', align: 'right', render: (v) => <Balance value={v} strong /> },
    actionsColumn(t, (c) => <CustomerActions customer={c} />),
  ]

  const bulkItems = [
    { key: 'extend', label: t('cust.bulkExtend'), onClick: () => setOpen('extend') },
    can('customers.manage') && { key: 'package', label: t('cust.bulkPackage'), onClick: () => setOpen('package') },
  ].filter(Boolean)

  return (
    <>
      <PageHeader
        title={t('menu.customerList')}
        extra={
          <Tiles
            items={CARDS.map(([status, icon, color]) => ({
              key: status ?? 'all',
              label: status ? t(`status.${status}`) : t('dashboard.totalCustomers'),
              value: summary ? num(status ? (summary.by_status[status] ?? 0) : total) : '…',
              icon,
              color,
              on: status && filters.status === status,
              onClick: () => set({ status }),
            }))}
          />
        }
      />
      <DataTable
        url="/studio/customers"
        queryKey={['studio', 'customers']}
        filters={apiFilters}
        columns={columns}
        view={{ filters, initial: {}, apply: (f) => setParams(f, { replace: true }) }}
        filterHint={t('cust.filterHint')}
        canExport={can('customers.manage')}
        bulk={[
          can('sms.send') && { key: 'sms', label: t('cust.sendSms'), icon: <MessageOutlined />, open: (rows, done) => setTexting({ rows, done }) },
          can('customers.manage') && { key: 'on', label: t('cust.lineOn'), icon: <CaretRightOutlined />, when: (c) => hasLine(c, 'suspended'), each: (c) => setLines(c, 'suspended', 'active') },
          can('customers.manage') && { key: 'off', label: t('cust.lineOff'), icon: <PoweroffOutlined />, danger: true, help: t('cust.suspendHelp'), when: (c) => hasLine(c, 'active'), each: (c) => setLines(c, 'active', 'suspended') },
          can('customers.manage') && { key: 'delete', label: t('common.delete'), icon: <DeleteOutlined />, danger: true, help: t('cust.bulkDeleteHelp'), each: (c) => api.delete(`/studio/customers/${c.id}`) },
        ]}
        toolbar={
          <>
            <Input.Search key={q} defaultValue={q} placeholder={t('cust.searchHint')} onSearch={(value) => set({ q: value.trim() })} />
            <NidScanButton onFound={(nid) => set({ q: nid })} />
            {options?.all_branches && options.branches.length > 1 && select('branch_id', t('locations.branch'), named(options.branches), (v) => set({ branch_id: v, zone_id: null, area_id: null }))}
            {select('zone_id', t('locations.zone'), named(zones), (v) => set({ zone_id: v, area_id: null }))}
            {select('area_id', t('locations.area'), named(areas))}
            {select('package_id', t('cust.package'), named(options?.packages))}
            {select('connection_type', t('cust.type'), CONNECTION_TYPES.map((value) => ({ value, label: t(`pkg.types.${value}`) })))}
            {select('status', t('common.status'), CUSTOMER_STATUSES.map((value) => ({ value, label: t(`status.${value}`) })))}
            {routers?.length > 0 && select('online', t('net.online'), ['1', '0'].map((value) => ({ value, label: t(value === '1' ? 'net.online' : 'net.offline') })))}
            {routers?.length > 1 && select('router_id', t('net.router'), named(routers))}
            {select('expiring_days', t('cust.expiringSoon'), [0, 3, 7].map((n) => ({ value: String(n), label: n ? t('cust.withinDays', { n }) : t('cust.today') })))}
            <Checkbox checked={filters.due === '1'} onChange={(e) => set({ due: e.target.checked ? '1' : null })}>
              {t('cust.hasDue')}
            </Checkbox>
          </>
        }
        actions={
          <>
            {can('customers.manage') && (
              <Button type="primary" icon={<PlusOutlined />} onClick={() => navigate('/studio/customers/new')}>
                {t('menu.customerNew')}
              </Button>
            )}
            {can('customers.manage') && can('billing.manage') && (
              <Button icon={<UploadOutlined />} onClick={() => setImporting(true)}>
                {t('cust.import')}
              </Button>
            )}
            {can('customers.manage') && (
              <Button icon={<DownloadOutlined />} loading={exporting} onClick={exportExcel}>
                {t('cust.export')}
              </Button>
            )}
            {can('billing.manage') && (
              <Dropdown menu={{ items: bulkItems }} trigger={['click']}>
                <Button icon={<AppstoreAddOutlined />}>
                  {t('cust.bulk')} <DownOutlined style={{ fontSize: 10 }} />
                </Button>
              </Dropdown>
            )}
            <Button icon={<FileTextOutlined />} onClick={() => setOpen('blank-form')}>
              {t('cust.blankForm')}
            </Button>
          </>
        }
      />
      {texting && <BulkSmsDrawer customers={texting.rows} onDone={texting.done} onClose={() => setTexting(null)} />}
      {importing && <ImportDrawer onClose={() => setImporting(false)} />}
      {open === 'blank-form' && <CustomerFormModal onClose={() => setOpen(null)} />}
      {open === 'extend' && <BulkExtendDrawer filters={filters} onClose={() => setOpen(null)} />}
      {open === 'package' && <BulkPackageDrawer filters={filters} onClose={() => setOpen(null)} />}
    </>
  )
}
