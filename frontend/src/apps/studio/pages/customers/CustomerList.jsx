import { useState } from 'react'
import { Link, useNavigate, useSearchParams } from 'react-router-dom'
import { App, Button, Dropdown, Input, Select, Space } from 'antd'
import { CheckCircleOutlined, DownloadOutlined, DownOutlined, MessageOutlined, PlusOutlined, PrinterOutlined, StopOutlined, UploadOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import Balance from '@/components/Balance'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import OnlineTag from '@/components/OnlineTag'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { useRouters } from '@/hooks/useRouters'
import { actionsColumn } from '@/utils/actionsColumn'
import { download } from '@/utils/download'
import BulkSmsDrawer from '../sms/BulkSmsDrawer'
import { BulkExtendDrawer, BulkPackageDrawer } from './BulkDrawers'
import { CUSTOMER_STATUSES } from './constants'
import CustomerActions from './CustomerActions'
import CustomerFormModal from './CustomerFormModal'
import ImportDrawer from './ImportDrawer'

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
    <Select
      allowClear
      showSearch={{ optionFilterProp: 'label' }}
      placeholder={placeholder}
      style={{ width: 160 }}
      value={filters[name]}
      onChange={onChange || ((value) => set({ [name]: value }))}
      options={items}
    />
  )
  const named = (list = []) => list.map((x) => ({ value: String(x.id), label: x.name }))
  const zones = options?.zones.filter((z) => !filters.branch_id || String(z.branch_id) === filters.branch_id)
  const areas = options?.areas.filter((a) => String(a.zone_id) === filters.zone_id)

  const columns = [
    { title: t('cust.code'), dataIndex: 'code', render: (code, c) => <Link to={`/studio/customers/${c.id}`}>{code}</Link> },
    {
      title: t('common.name'),
      dataIndex: 'name',
      render: (name, c) => (
        <>
          <Link to={`/studio/customers/${c.id}`}>
            <strong>{name}</strong>
          </Link>
          <div>{c.mobile}</div>
        </>
      ),
    },
    { title: t('cust.area'), dataIndex: 'location' },
    {
      title: t('cust.package'),
      key: 'package',
      render: (_, c) => c.services.map((s) => <div key={s.id}><OnlineTag online={s.is_online} dot /> {[s.package, s.username].filter(Boolean).join(' · ')}</div>),
    },
    { title: t('cust.expiry'), key: 'expiry', render: (_, c) => c.services.map((s) => <div key={s.id}><DateText value={s.expiry_at} withTime={false} /></div>) },
    { title: t('bill.balance'), dataIndex: 'balance', align: 'right', render: (v) => <Balance value={v} /> },
    { title: t('common.status'), dataIndex: 'status', render: (status) => <StatusTag status={status} /> },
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
          <Space wrap>
            <Button icon={<PrinterOutlined />} onClick={() => setOpen('blank-form')}>
              {t('cust.blankForm')}
            </Button>
            {can('billing.manage') && (
              <Dropdown menu={{ items: bulkItems }} trigger={['click']}>
                <Button>
                  {t('cust.bulk')} <DownOutlined />
                </Button>
              </Dropdown>
            )}
            {can('customers.manage') && (
              <Button icon={<DownloadOutlined />} loading={exporting} onClick={exportExcel}>
                {t('cust.export')}
              </Button>
            )}
            {can('customers.manage') && can('billing.manage') && (
              <Button icon={<UploadOutlined />} onClick={() => setImporting(true)}>
                {t('cust.import')}
              </Button>
            )}
            {can('customers.manage') && (
              <Button type="primary" icon={<PlusOutlined />} onClick={() => navigate('/studio/customers/new')}>
                {t('menu.customerNew')}
              </Button>
            )}
          </Space>
        }
      />
      <DataTable
        url="/studio/customers"
        queryKey={['studio', 'customers']}
        filters={apiFilters}
        columns={columns}
        view={{ filters, initial: {}, apply: (f) => setParams(f, { replace: true }) }}
        canExport={can('customers.manage')}
        bulk={[
          can('sms.send') && { key: 'sms', label: 'SMS', icon: <MessageOutlined />, open: (rows, done) => setTexting({ rows, done }) },
          can('customers.manage') && { key: 'off', label: t('cust.suspend'), icon: <StopOutlined />, danger: true, help: t('cust.suspendHelp'), when: (c) => hasLine(c, 'active'), each: (c) => setLines(c, 'active', 'suspended') },
          can('customers.manage') && { key: 'on', label: t('cust.activate'), icon: <CheckCircleOutlined />, when: (c) => hasLine(c, 'suspended'), each: (c) => setLines(c, 'suspended', 'active') },
        ]}
        toolbar={
          <>
            <Input.Search key={q} allowClear defaultValue={q} placeholder={t('common.search')} style={{ width: 320 }} onSearch={(value) => set({ q: value.trim() })} />
            {select('status', t('common.status'), CUSTOMER_STATUSES.map((value) => ({ value, label: t(`status.${value}`) })))}
            {options?.all_branches && options.branches.length > 1 && select('branch_id', t('locations.branch'), named(options.branches), (v) => set({ branch_id: v, zone_id: null, area_id: null }))}
            {select('zone_id', t('locations.zone'), named(zones), (v) => set({ zone_id: v, area_id: null }))}
            {filters.zone_id && select('area_id', t('locations.area'), named(areas))}
            {select('package_id', t('cust.package'), named(options?.packages))}
            {routers?.length > 0 && select('online', t('net.line'), ['1', '0'].map((value) => ({ value, label: t(value === '1' ? 'net.online' : 'net.offline') })))}
            {routers?.length > 1 && select('router_id', t('net.router'), named(routers))}
            {select('expiring_days', t('cust.expiringSoon'), [0, 3, 7].map((n) => ({ value: String(n), label: n ? t('cust.withinDays', { n }) : t('cust.today') })))}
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
