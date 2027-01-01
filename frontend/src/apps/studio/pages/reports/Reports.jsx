import { useMemo, useState } from 'react'
import { Link } from 'react-router-dom'
import { Alert, App, Button, Card, DatePicker, Result, Segmented, Select, Space, Table, Tabs, Typography } from 'antd'
import { BarChartOutlined, FileExcelOutlined, PrinterOutlined, WalletOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import PrintModal from '@/components/PrintModal'
import StatusTag from '@/components/StatusTag'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import Tiles from '@/components/Tiles'
import SavedReports from './SavedReports'
import { download } from '@/utils/download'
import { money, num } from '@/utils/money'

// backend ReportService::KEYS এর সাথে মিল রাখতে হবে
const REPORTS = ['dues', 'collection', 'areas', 'packages', 'resellers', 'customers', 'churn', 'expiry', 'usage', 'btrc', 'tickets']
// কোন রিপোর্টে সময়কাল বাছাই করা যায়
const WITH_PERIOD = ['collection', 'areas', 'packages', 'resellers', 'customers', 'churn', 'expiry', 'usage', 'tickets']
const GROUPS = ['day', 'month', 'collector', 'method', 'detail']
// টিকেট রিপোর্টের ভাগ (detail = প্রতিটি টিকেট)
const TICKET_GROUPS = ['category', 'assignee', 'area', 'source', 'detail']
// যেসব রিপোর্টে প্যাকেজ ফিল্টার খাটে না
const NO_PACKAGE = ['tickets']
const METHODS = ['cash', 'bkash', 'nagad', 'bank', 'reseller_balance']
const NUMERIC = ['money', 'number']

// রিপোর্ট: বকেয়ার বয়স, কালেকশন, এলাকা/প্যাকেজ/রিসেলারভিত্তিক, নতুন-বন্ধ কাস্টমার, মেয়াদ শেষ, BTRC — সবখানে প্রিন্ট ও Excel
export default function Reports() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [report, setReport] = useState(() => new URLSearchParams(window.location.search).get('tab') || 'dues')
  const [filters, setFilters] = useState({})
  const [period, setPeriod] = useState(null) // null = সার্ভারের ডিফল্ট (এই মাস; মেয়াদে আগামী ৭ দিন)
  const [picked, setPicked] = useState([]) // কোন কলাম দেখাবে; ফাঁকা = সব
  const [allColumns, setAllColumns] = useState([]) // বাছাইয়ের তালিকা (সার্ভার সব কলাম আলাদা করে পাঠায়)
  const [printing, setPrinting] = useState(false)
  const [exporting, setExporting] = useState(false)
  const { data: options } = useCustomerOptions()

  const params = Object.fromEntries(
    Object.entries({
      ...filters,
      group_by: report === 'collection' ? (filters.group_by ?? 'day') : report === 'tickets' ? (filters.ticket_group ?? 'category') : undefined,
      ticket_group: undefined,
      package_id: NO_PACKAGE.includes(report) ? undefined : filters.package_id,
      method: report === 'collection' ? filters.method : undefined,
      type: report === 'customers' ? (filters.type ?? 'new') : undefined,
      from: WITH_PERIOD.includes(report) ? period?.[0]?.format('YYYY-MM-DD') : undefined,
      to: WITH_PERIOD.includes(report) ? period?.[1]?.format('YYYY-MM-DD') : undefined,
      columns: picked.length ? picked.join(',') : undefined,
    }).filter(([, v]) => v !== undefined && v !== null && v !== ''),
  )

  const { data, error, isFetching, refetch } = useQuery({
    queryKey: ['studio', 'reports', report, params],
    queryFn: async () => {
      const res = (await api.get(`/studio/reports/${report}`, { params })).data.data
      setAllColumns(res.all_columns ?? [])
      return res
    },
    // একই রিপোর্টের ফিল্টার বদলালে আগের সারি দেখায়; অন্য রিপোর্টে গেলে নয়
    placeholderData: (previous) => (previous?.key === report ? previous : undefined),
  })

  const set = (name) => (value) => setFilters((f) => ({ ...f, [name]: value }))
  // সেভ করার সময়: ফিল্টার, আর সময়কাল "নিজের বাছা" হলে তারিখ দুটোও
  const savedFilters =
    periodKey(period) === 'custom' ? { ...filters, from: period[0].format('YYYY-MM-DD'), to: period[1].format('YYYY-MM-DD') } : filters

  // সেভ করা রিপোর্ট খোলা: রিপোর্ট, ফিল্টার, কলাম ও সময়কাল ফিরিয়ে আনা
  const load = (template) => {
    setReport(template.report)
    setFilters(template.params ?? {})
    setPicked(template.columns ?? [])
    setPeriod(periodRange(template.period, template.params))
  }

  const zones = options?.zones ?? []
  const areas = (options?.areas ?? []).filter((a) => !filters.zone_id || a.zone_id === filters.zone_id)

  async function exportExcel() {
    setExporting(true)
    try {
      await download(`/studio/reports/${report}/export`, params)
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setExporting(false)
    }
  }

  const columns = data ? reportColumns(data, t) : []
  // সারিতে আলাদা id নেই, তাই ক্রমিক নম্বরই key
  const rows = useMemo(() => data?.rows.map((row, i) => ({ ...row, __key: i })), [data])

  return (
    <>
      <PageHeader
        title={t('menu.reports')}
        extra={
          <Space wrap>
            <SavedReports report={report} filters={savedFilters} picked={picked} period={periodKey(period)} onLoad={load} />
            <Button icon={<PrinterOutlined />} disabled={!data || isFetching} onClick={() => setPrinting(true)}>
              {t('common.print')}
            </Button>
            <Button icon={<FileExcelOutlined />} loading={exporting} disabled={!data} onClick={exportExcel}>
              {t('common.excel')}
            </Button>
          </Space>
        }
      />
      <Tabs
        activeKey={report}
        onChange={(key) => {
          setReport(key)
          setPeriod(null)
          setPicked([])
        }}
        items={REPORTS.map((key) => ({ key, label: t(`report.titles.${key}`) }))}
      />

      <Card styles={{ body: { padding: 16 } }}>
        <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
          {t(`report.help.${report}`)}
        </Typography.Paragraph>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 16 }}>
          {WITH_PERIOD.includes(report) && (
            <DatePicker.RangePicker
              format="DD-MM-YYYY"
              value={period ?? (data?.period ? [dayjs(data.period.from), dayjs(data.period.to)] : null)}
              onChange={(range) => setPeriod(range)}
              allowClear={false}
              presets={[
                { label: t('report.thisMonth'), value: [dayjs().startOf('month'), dayjs()] },
                { label: t('report.lastMonth'), value: [dayjs().subtract(1, 'month').startOf('month'), dayjs().subtract(1, 'month').endOf('month')] },
                { label: t('report.last30'), value: [dayjs().subtract(29, 'day'), dayjs()] },
                ...(report === 'expiry' ? [{ label: t('report.next7'), value: [dayjs(), dayjs().add(7, 'day')] }] : []),
              ]}
            />
          )}
          {allColumns.length > 1 && (
            <Select
              mode="multiple"
              allowClear
              maxTagCount="responsive"
              style={{ minWidth: 200, maxWidth: 360 }}
              placeholder={t('report.columns')}
              value={picked}
              onChange={setPicked}
              options={allColumns.map((c) => ({ value: c.key, label: columnTitle(c, t) }))}
            />
          )}
          {report === 'collection' && (
            <>
              <Select
                style={{ width: 170 }}
                value={filters.group_by ?? 'day'}
                onChange={set('group_by')}
                options={GROUPS.map((value) => ({ value, label: t(`report.groups.${value}`) }))}
              />
              <Select
                allowClear
                placeholder={t('bill.method')}
                style={{ width: 150 }}
                value={filters.method}
                onChange={set('method')}
                options={METHODS.map((value) => ({ value, label: t(`bill.methods.${value}`) }))}
              />
            </>
          )}
          {report === 'tickets' && (
            <Select
              style={{ width: 170 }}
              value={filters.ticket_group ?? 'category'}
              onChange={set('ticket_group')}
              options={TICKET_GROUPS.map((value) => ({ value, label: t(value === 'detail' ? 'report.groups.ticketDetail' : `report.groups.${value}`) }))}
            />
          )}
          {report === 'customers' && (
            <Segmented
              value={filters.type ?? 'new'}
              onChange={set('type')}
              options={['new', 'left'].map((value) => ({ value, label: t(`report.types.${value}`) }))}
            />
          )}
          {options?.branches?.length > 1 && (
            <Select
              allowClear
              placeholder={t('profile.branch')}
              style={{ width: 160 }}
              value={filters.branch_id}
              onChange={set('branch_id')}
              options={options.branches.map((b) => ({ value: b.id, label: b.name }))}
            />
          )}
          <Select
            allowClear
            showSearch={{ optionFilterProp: 'label' }}
            placeholder={t('report.zone')}
            style={{ width: 160 }}
            value={filters.zone_id}
            onChange={(v) => setFilters((f) => ({ ...f, zone_id: v, area_id: undefined }))}
            options={zones.map((z) => ({ value: z.id, label: z.name }))}
          />
          <Select
            allowClear
            showSearch={{ optionFilterProp: 'label' }}
            placeholder={t('cust.area')}
            style={{ width: 160 }}
            value={filters.area_id}
            onChange={set('area_id')}
            options={areas.map((a) => ({ value: a.id, label: a.name }))}
          />
          {!NO_PACKAGE.includes(report) && (
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('cust.package')}
              style={{ width: 160 }}
              value={filters.package_id}
              onChange={set('package_id')}
              options={(options?.packages ?? []).map((p) => ({ value: p.id, label: p.name }))}
            />
          )}
          {options?.resellers?.length > 0 && (
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('report.reseller')}
              style={{ width: 160 }}
              value={filters.reseller_id}
              onChange={set('reseller_id')}
              options={options.resellers.map((r) => ({ value: r.id, label: r.name }))}
            />
          )}
        </div>

        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} extra={<Button onClick={() => refetch()}>{t('common.retry')}</Button>} />
        ) : (
          <>
            {data?.summary?.length > 0 && (
              <Tiles items={data.summary.map((s, i) => ({ key: s.key, label: t(`report.stats.${s.key}`, s.label), value: s.type === 'money' ? money(s.value) : num(s.value), icon: s.type === 'money' ? WalletOutlined : BarChartOutlined, color: ['blue', 'green', 'purple', 'orange', 'pink'][i % 5] }))} />
            )}
            {data?.truncated && (
              <Alert type="info" showIcon style={{ marginBottom: 12 }} title={t('report.truncated', { shown: data.rows.length, total: data.total_rows })} />
            )}
            <Table
              rowKey="__key"
              size="small"
              bordered
              scroll={{ x: 'max-content' }}
              loading={isFetching}
              columns={columns}
              dataSource={rows}
              pagination={{ defaultPageSize: 50, showSizeChanger: true, pageSizeOptions: [50, 100, 500], showTotal: (total) => t('common.total', { total }) }}
              summary={() =>
                data?.totals && data.rows.length > 0 ? (
                  <Table.Summary fixed>
                    <Table.Summary.Row>
                      {data.columns.map((c, i) => (
                        <Table.Summary.Cell key={c.key} index={i} align={NUMERIC.includes(c.type) ? 'right' : 'left'}>
                          <strong>{i === 0 ? t('report.total') : c.key in data.totals ? formatValue(c.type, data.totals[c.key], t) : ''}</strong>
                        </Table.Summary.Cell>
                      ))}
                    </Table.Summary.Row>
                  </Table.Summary>
                ) : null
              }
            />
          </>
        )}
      </Card>

      {printing && data && <ReportPrint data={data} onClose={() => setPrinting(false)} />}
    </>
  )
}

// সময়কাল সেভ হয় নাম দিয়ে (এই মাস, গত মাস…), তাই পরে খুললে তখনকার তারিখ আসে
const PERIODS = {
  this_month: () => [dayjs().startOf('month'), dayjs()],
  last_month: () => [dayjs().subtract(1, 'month').startOf('month'), dayjs().subtract(1, 'month').endOf('month')],
  last30: () => [dayjs().subtract(29, 'day'), dayjs()],
  next7: () => [dayjs(), dayjs().add(7, 'day')],
}

function periodKey(period) {
  if (!period) return null
  const same = ([from, to]) => from.isSame(period[0], 'day') && to.isSame(period[1], 'day')
  return Object.keys(PERIODS).find((key) => same(PERIODS[key]())) ?? 'custom'
}

function periodRange(key, params) {
  if (!key) return null
  if (key === 'custom') return params?.from && params?.to ? [dayjs(params.from), dayjs(params.to)] : null
  return PERIODS[key]?.() ?? null
}

// কলামের শিরোনাম i18n থেকে; না থাকলে সার্ভারের (বাংলা) লেবেল
function columnTitle(column, t) {
  return t(`report.col.${column.key}`, column.label)
}

function formatValue(type, value, t) {
  if (value === null || value === undefined || value === '') return '—'
  if (type === 'money') return money(value)
  if (type === 'date') return dayjs(value).format('DD-MM-YYYY')
  if (type === 'method') return t(`bill.methods.${value}`, value)
  if (type === 'status') return t(`status.${value}`, value)
  if (type === 'priority') return t(`ticket.priorities.${value}`, value)
  if (type === 'source') return t(`ticket.sources.${value}`, value)
  if (type === 'sla') return t(`ticket.sla.${value}`, value)
  return value
}

function reportColumns(data, t) {
  return data.columns.map((c) => ({
    key: c.key,
    title: columnTitle(c, t),
    align: NUMERIC.includes(c.type) ? 'right' : undefined,
    render: (_, row) => {
      const value = row[c.key]
      if (c.type === 'customer' && row.customer_id) return <Link to={`/studio/customers/${row.customer_id}`}>{value}</Link>
      if (c.type === 'status' && value) return <StatusTag status={value} />
      return formatValue(c.type, value, t)
    },
  }))
}

// টাকা ও সংখ্যা ডানে, তারিখ এক লাইনে; ইউজারনেম, আইপি ও ম্যাক হুবহু ইংরেজি অঙ্কে
const cellClass = (c) => (NUMERIC.includes(c.type) ? 'num' : c.type === 'date' ? 'day' : ['username', 'ip_address', 'mac_address'].includes(c.key) ? 'latin' : undefined)

function ReportPrint({ data, onClose }) {
  const { t } = useTranslation()
  const period = data.period
    ? `${dayjs(data.period.from).format('DD-MM-YYYY')} — ${dayjs(data.period.to).format('DD-MM-YYYY')}`
    : dayjs(data.as_of).format('DD-MM-YYYY')
  return (
    <PrintModal title={t(`report.titles.${data.key}`)} onClose={onClose} width={1000}>
      <div style={{ textAlign: 'center', marginBottom: 12 }}>
        <div style={{ fontSize: 16, fontWeight: 700 }}>{t(`report.titles.${data.key}`)}</div>
        <div>{period}</div>
      </div>
      {data.summary?.length > 0 && (
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 24, justifyContent: 'center', marginBottom: 12 }}>
          {data.summary.map((s) => (
            <span key={s.key}>
              {t(`report.stats.${s.key}`, s.label)}: <strong>{s.type === 'money' ? money(s.value) : s.value}</strong>
            </span>
          ))}
        </div>
      )}
      <table className={`print-table${data.columns.length > 9 ? ' print-wide' : ''}`}>
        <thead>
          <tr>
            {data.columns.map((c) => (
              <th key={c.key} className={NUMERIC.includes(c.type) ? 'num' : undefined}>
                {columnTitle(c, t)}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>
          {data.rows.map((row, i) => (
            <tr key={i}>
              {data.columns.map((c) => (
                <td key={c.key} className={cellClass(c)}>
                  {formatValue(c.type, row[c.key], t)}
                </td>
              ))}
            </tr>
          ))}
          {data.totals && (
            <tr>
              {data.columns.map((c, i) => (
                <td key={c.key} className={NUMERIC.includes(c.type) ? 'num' : undefined}>
                  <strong>{i === 0 ? t('report.total') : c.key in data.totals ? formatValue(c.type, data.totals[c.key], t) : ''}</strong>
                </td>
              ))}
            </tr>
          )}
        </tbody>
      </table>
      {data.truncated && (
        <Typography.Paragraph type="secondary" style={{ marginTop: 8 }}>
          {t('report.truncated', { shown: data.rows.length, total: data.total_rows })}
        </Typography.Paragraph>
      )}
    </PrintModal>
  )
}
