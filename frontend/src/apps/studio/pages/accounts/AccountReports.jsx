import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { App, Button, Card, DatePicker, Result, Select, Space, Statistic, Table, Tabs, theme, Typography } from 'antd'
import { FileExcelOutlined, PrinterOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import PrintModal from '@/components/PrintModal'
import { download } from '@/utils/download'
import { money } from '@/utils/money'
import { EntryModal } from './JournalEntry'
import { accountGroups, DAY, fiscalYear, rangePresets, useAccountOptions } from './utils'

// backend AccountReports::KEYS
const REPORTS = ['pl', 'balance', 'cashflow', 'months', 'trial', 'ledger', 'daybook', 'vat']
const AS_OF = ['balance', 'trial'] // একটা তারিখ পর্যন্ত; বাকিগুলোয় সময়কাল
const SUMMARY = {
  pl: ['income', 'expense', 'profit'],
  balance: ['assets', 'liabilities', 'equity'],
  cashflow: ['opening', 'in', 'out', 'closing'],
  ledger: ['opening', 'closing'],
  vat: ['opening', 'added', 'paid', 'closing'],
}

function format(type, value) {
  if (value === null || value === undefined || value === '') return ''
  if (type === 'money') return money(value)
  if (type === 'date') return dayjs(value).format('DD-MM-YYYY')
  if (type === 'month') return dayjs(`${value}-01`).format('MM-YYYY')
  return value
}

const showDay = (d) => dayjs(d).format('DD-MM-YYYY')

// Studio → অ্যাকাউন্টস → রিপোর্ট: লাভ-ক্ষতি, ব্যালেন্স শিট, ক্যাশ ফ্লো, খতিয়ান ইত্যাদি; খাতে চাপলে তার খতিয়ান
export default function AccountReports() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { token } = theme.useToken()
  const { data: options } = useAccountOptions()
  const [query, setQuery] = useSearchParams()
  const report = REPORTS.includes(query.get('report')) ? query.get('report') : 'pl'
  const accountId = query.get('account_id')
  const [range, setRange] = useState(null) // [from, to]; null = রিপোর্টের নিজের ডিফল্ট
  const [branch, setBranch] = useState()
  const [printing, setPrinting] = useState(false)
  const [exporting, setExporting] = useState(false)
  const [entry, setEntry] = useState(null)
  const asOf = AS_OF.includes(report)

  const params = Object.fromEntries(
    Object.entries({
      from: asOf ? undefined : range?.[0]?.format(DAY),
      to: range?.[1]?.format(DAY),
      branch_id: branch,
      account_id: report === 'ledger' ? accountId : undefined,
    }).filter(([, v]) => v),
  )
  const { data, error, isFetching, refetch } = useQuery({
    queryKey: ['studio', 'account-report', report, params],
    queryFn: async () => (await api.get(`/studio/accounts/reports/${report}`, { params })).data.data,
    placeholderData: (previous) => (previous?.key === report ? previous : undefined),
  })

  const reportTitle = (d) => (d.key === 'ledger' ? `${t('acc.reports.ledger')} — ${d.account?.name}` : t(`acc.reports.${d.key}`))
  const columnTitle = (c) => t(`acc.col.${c.key}`, c.label)
  const text = (row, c) => {
    const value = row[c.key]
    return row.label && ['name', 'narration'].includes(c.key) && value ? t(`acc.rows.${row.label}`, value) : format(c.type, value)
  }
  const openLedger = (id) => setQuery({ report: 'ledger', account_id: id })

  async function exportExcel() {
    setExporting(true)
    try {
      await download(`/studio/accounts/reports/${report}/export`, params)
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setExporting(false)
    }
  }

  const columns = (data?.columns ?? []).map((c) => ({
    key: c.key,
    title: columnTitle(c),
    align: c.type === 'money' ? 'right' : undefined,
    onCell: (row) => (row.kind ? { style: { fontWeight: 600, background: row.kind === 'total' ? token.colorPrimaryBg : token.colorFillQuaternary } } : {}),
    render: (_, row) => {
      const value = text(row, c)
      if (c.key === 'name' && row.account_id && report !== 'daybook') return <a onClick={() => openLedger(row.account_id)}>{value}</a>
      if (c.key === 'entry_no' && row.entry_id) return <a onClick={() => setEntry(row.entry_id)}>{value}</a>
      if (c.type === 'money' && Number(row[c.key]) < 0) return <Typography.Text type="danger" style={{ fontSize: 'inherit' }}>{value}</Typography.Text>
      return <span style={c.type === 'money' ? { whiteSpace: 'nowrap' } : undefined}>{value}</span>
    },
  }))
  const period = data && (data.period ? `${showDay(data.period.from)} — ${showDay(data.period.to)}` : data.as_of && t('acc.asOf', { date: showDay(data.as_of) }))

  return (
    <>
      <PageHeader
        title={t('menu.accountReports')}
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
          setQuery({ report: key }, { replace: true })
          setRange(null)
        }}
        items={REPORTS.map((key) => ({ key, label: t(`acc.reports.${key}`) }))}
      />
      <Card styles={{ body: { padding: 16 } }}>
        <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
          {t(`acc.reportHelp.${report}`)}
        </Typography.Paragraph>
        <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, marginBottom: 16 }}>
          {report === 'ledger' && (
            <Select
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('acc.category')}
              style={{ width: 260 }}
              value={data?.account?.id}
              onChange={openLedger}
              options={accountGroups(options?.accounts, t, { manual: false, cash: true })}
            />
          )}
          {asOf ? (
            <DatePicker
              format="DD-MM-YYYY"
              allowClear={false}
              value={range?.[1] ?? (data?.as_of ? dayjs(data.as_of) : null)}
              onChange={(d) => setRange([null, d])}
              presets={[
                { label: t('acc.todayLabel'), value: dayjs() },
                { label: t('acc.lastMonthEnd'), value: dayjs().subtract(1, 'month').endOf('month') },
              ]}
            />
          ) : (
            <DatePicker.RangePicker
              format="DD-MM-YYYY"
              allowClear={false}
              value={range?.[0] ? range : data?.period ? [dayjs(data.period.from), dayjs(data.period.to)] : null}
              onChange={setRange}
              presets={[...rangePresets(t), { label: t('acc.fiscalYear'), value: fiscalYear() }]}
            />
          )}
          {options?.branches?.length > 1 && (
            <Select allowClear placeholder={t('common.allBranches')} style={{ width: 180 }} value={branch} onChange={setBranch} options={options.branches.map((b) => ({ value: b.id, label: b.name }))} />
          )}
        </div>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} extra={<Button onClick={() => refetch()}>{t('common.retry')}</Button>} />
        ) : (
          <>
            {data && SUMMARY[report] && (
              <Space size={32} wrap style={{ marginBottom: 16 }}>
                {SUMMARY[report].map((key) => (
                  <Statistic
                    key={key}
                    title={t(`acc.sum.${report}.${key}`)}
                    value={money(data.summary[key])}
                    styles={{ content: { fontSize: 18, color: data.summary[key] < 0 ? token.colorError : undefined } }}
                  />
                ))}
              </Space>
            )}
            <Table
              rowKey="_i"
              size="small"
              bordered
              loading={isFetching}
              columns={columns}
              dataSource={data?.rows.map((row, i) => ({ ...row, _i: i }))}
              scroll={{ x: 'max-content' }}
              pagination={{ defaultPageSize: 100, showSizeChanger: true, pageSizeOptions: [100, 500], hideOnSinglePage: true }}
              summary={() =>
                data?.totals && data.rows.length > 0 ? (
                  <Table.Summary fixed>
                    <Table.Summary.Row>
                      {data.columns.map((c, i) => (
                        <Table.Summary.Cell key={c.key} index={i} align={c.type === 'money' ? 'right' : 'left'}>
                          <strong>{i === 0 ? t('report.total') : c.key in data.totals ? format(c.type, data.totals[c.key]) : ''}</strong>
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
      {entry && <EntryModal id={entry} onClose={() => setEntry(null)} />}
      {printing && data && (
        <PrintModal title={reportTitle(data)} onClose={() => setPrinting(false)} width={data.columns.length > 5 ? 1000 : 760}>
          <div style={{ textAlign: 'center', marginBottom: 12 }}>
            <div style={{ fontSize: 16, fontWeight: 700 }}>{reportTitle(data)}</div>
            <div>{period}</div>
          </div>
          <table className="print-table">
            <thead>
              <tr>
                {data.columns.map((c) => (
                  <th key={c.key} className={c.type === 'money' ? 'num' : undefined}>
                    {columnTitle(c)}
                  </th>
                ))}
              </tr>
            </thead>
            <tbody>
              {data.rows.map((row, i) => (
                <tr key={i} style={row.kind ? { fontWeight: 700, background: row.kind === 'total' ? '#e6f0fa' : '#fafafa' } : undefined}>
                  {data.columns.map((c) => (
                    <td key={c.key} className={c.type === 'money' ? 'num' : undefined}>
                      {text(row, c)}
                    </td>
                  ))}
                </tr>
              ))}
              {data.totals && (
                <tr style={{ fontWeight: 700 }}>
                  {data.columns.map((c, i) => (
                    <td key={c.key} className={c.type === 'money' ? 'num' : undefined}>
                      {i === 0 ? t('report.total') : c.key in data.totals ? format(c.type, data.totals[c.key]) : ''}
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
