import { useMemo, useState } from 'react'
import { App, Button, Card, DatePicker, Result, Select, Space, Table, Tabs, Tag, Typography } from 'antd'
import { FileExcelOutlined, PrinterOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import PrintModal from '@/components/PrintModal'
import { download } from '@/utils/download'
import { money } from '@/utils/money'
import { useInventoryOptions, warehouseOptions } from './utils'

// backend InventoryReportController::KEYS
const REPORTS = ['stock', 'sales', 'purchases', 'technicians']
const WITH_PERIOD = ['sales', 'purchases']
const NUMERIC = ['money', 'number']

function format(type, value, t) {
  if (value === null || value === undefined || value === '') return '—'
  if (type === 'money') return money(value)
  if (type === 'number') return Number(value).toLocaleString('en-IN', { maximumFractionDigits: 2 })
  if (type === 'unit') return t(`inv.units.${value}`, value)
  return value
}

const title = (c, t) => t(`inv.col.${c.key}`, c.label)

// Studio → ইনভেন্টরি → রিপোর্ট: স্টক ও মূল্য, বিক্রি ও লাভ, পারচেজ ও সাপ্লায়ার, টেকনিশিয়ানের কাছে মাল — প্রিন্ট ও Excel
export default function InventoryReports() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { data: options } = useInventoryOptions()
  const [report, setReport] = useState('stock')
  const [period, setPeriod] = useState(null)
  const [filters, setFilters] = useState({})
  const [printing, setPrinting] = useState(false)
  const [exporting, setExporting] = useState(false)

  const params = Object.fromEntries(
    Object.entries({
      ...(report === 'stock' ? filters : {}),
      from: WITH_PERIOD.includes(report) ? period?.[0]?.format('YYYY-MM-DD') : undefined,
      to: WITH_PERIOD.includes(report) ? period?.[1]?.format('YYYY-MM-DD') : undefined,
    }).filter(([, v]) => v !== undefined && v !== null && v !== ''),
  )

  const { data, error, isFetching, refetch } = useQuery({
    queryKey: ['studio', 'inventory-report', report, params],
    queryFn: async () => (await api.get(`/studio/inventory/reports/${report}`, { params })).data.data,
    placeholderData: (previous) => (previous?.key === report ? previous : undefined),
  })
  const rows = useMemo(() => data?.rows.map((row, i) => ({ ...row, __key: i })), [data])
  const columns = (data?.columns ?? []).map((c) => ({
    key: c.key,
    title: title(c, t),
    align: NUMERIC.includes(c.type) ? 'right' : undefined,
    render: (_, row) =>
      c.key === 'product' && row.low ? (
        <Space size={4}>
          {row.product}
          <Tag color="orange">{t('inv.low')}</Tag>
        </Space>
      ) : (
        format(c.type, row[c.key], t)
      ),
  }))

  async function exportExcel() {
    setExporting(true)
    try {
      await download(`/studio/inventory/reports/${report}/export`, params)
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setExporting(false)
    }
  }

  return (
    <>
      <PageHeader
        title={t('menu.invReports')}
        extra={
          <Space>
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
        }}
        items={REPORTS.map((key) => ({ key, label: t(`inv.reports.${key}`) }))}
      />
      <Card styles={{ body: { padding: 16 } }}>
        <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
          {t(`inv.reportHelp.${report}`)}
        </Typography.Paragraph>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 16 }}>
          {WITH_PERIOD.includes(report) && (
            <DatePicker.RangePicker
              format="DD-MM-YYYY"
              allowClear={false}
              value={period ?? (data?.period ? [dayjs(data.period.from), dayjs(data.period.to)] : null)}
              onChange={setPeriod}
              presets={[
                { label: t('report.thisMonth'), value: [dayjs().startOf('month'), dayjs()] },
                { label: t('report.lastMonth'), value: [dayjs().subtract(1, 'month').startOf('month'), dayjs().subtract(1, 'month').endOf('month')] },
                { label: t('report.last30'), value: [dayjs().subtract(29, 'day'), dayjs()] },
              ]}
            />
          )}
          {report === 'stock' && (
            <>
              <Select
                allowClear
                placeholder={t('inv.warehouse')}
                style={{ width: 200 }}
                onChange={(warehouse_id) => setFilters((f) => ({ ...f, warehouse_id }))}
                options={warehouseOptions(options?.warehouses)}
              />
              <Select
                allowClear
                placeholder={t('inv.category')}
                style={{ width: 170 }}
                onChange={(category_id) => setFilters((f) => ({ ...f, category_id }))}
                options={(options?.categories ?? []).map((c) => ({ value: c.id, label: c.name }))}
              />
            </>
          )}
          {data?.summary && (
            <Space style={{ marginInlineStart: 'auto' }}>
              <Tag>{t('inv.productCountN', { n: data.summary.products })}</Tag>
              {data.summary.low > 0 && <Tag color="orange">{t('inv.lowCountN', { n: data.summary.low })}</Tag>}
            </Space>
          )}
        </div>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} extra={<Button onClick={() => refetch()}>{t('common.retry')}</Button>} />
        ) : (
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
                        <strong>{i === 0 ? t('report.total') : c.key in data.totals ? format(c.type, data.totals[c.key], t) : ''}</strong>
                      </Table.Summary.Cell>
                    ))}
                  </Table.Summary.Row>
                </Table.Summary>
              ) : null
            }
          />
        )}
      </Card>
      {printing && data && (
        <PrintModal title={t(`inv.reports.${data.key}`)} onClose={() => setPrinting(false)} width={1000}>
          <div style={{ textAlign: 'center', marginBottom: 12 }}>
            <div style={{ fontSize: 16, fontWeight: 700 }}>{t(`inv.reports.${data.key}`)}</div>
            <div>
              {data.period
                ? `${dayjs(data.period.from).format('DD-MM-YYYY')} — ${dayjs(data.period.to).format('DD-MM-YYYY')}`
                : dayjs().format('DD-MM-YYYY')}
            </div>
          </div>
          <table className="print-table">
            <thead>
              <tr>
                {data.columns.map((c) => (
                  <th key={c.key} className={NUMERIC.includes(c.type) ? 'num' : undefined}>
                    {title(c, t)}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {data.rows.map((row, i) => (
                <tr key={i}>
                  {data.columns.map((c) => (
                    <td key={c.key} className={NUMERIC.includes(c.type) ? 'num' : undefined}>
                      {format(c.type, row[c.key], t)}
                    </td>
                  ))}
                </tr>
              ))}
              {data.totals && (
                <tr>
                  {data.columns.map((c, i) => (
                    <td key={c.key} className={NUMERIC.includes(c.type) ? 'num' : undefined}>
                      <strong>{i === 0 ? t('report.total') : c.key in data.totals ? format(c.type, data.totals[c.key], t) : ''}</strong>
                    </td>
                  ))}
                </tr>
              )}
            </tbody>
          </table>
        </PrintModal>
      )}
    </>
  )
}
