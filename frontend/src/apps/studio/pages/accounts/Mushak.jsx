import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Button, Card, DatePicker, Result, Space, Table, Tabs, Tag, theme, Typography } from 'antd'
import { PrinterOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import PrintModal from '@/components/PrintModal'
import MushakInfo from '@/components/mushak/MushakInfo'
import { plain } from '@/components/mushak/plain'
import { money } from '@/utils/money'

// সরকারি হিসাব পুস্তক: মূসক-৬.১ (ক্রয়), মূসক-৬.২ (বিক্রয়), মূসক-৯.১ (দাখিলপত্র)।
// ছকের লেখা সরকারি ফরমের ভাষা — i18n key acc.mushak.*; টাকার অঙ্ক প্রিন্টে plain() (ইংরেজি অঙ্ক, দুই দশমিক)।
const BOOKS = ['purchases', 'sales', 'return']

// প্রতিটা পুস্তকের কলাম: key + টাকার কলাম কি না
const COLUMNS = {
  purchases: [
    ['date', 'date'],
    ['challan_no'],
    ['supplier'],
    ['supplier_bin'],
    ['address'],
    ['description'],
    ['net', 'money'],
    ['vat', 'money'],
    ['rebate', 'money'],
    ['total', 'money'],
  ],
  sales: [
    ['date', 'date'],
    ['challan_no'],
    ['buyer'],
    ['buyer_bin'],
    ['address'],
    ['description'],
    ['qty'],
    ['unit'],
    ['net', 'money'],
    ['sd', 'money'],
    ['vat', 'money'],
    ['total', 'money'],
  ],
}

// মূসক-৯.১ এর অংশভিত্তিক ছক: [অংশের key, [মানের key, ডেটার পথ]...]
const RETURN_SECTIONS = [
  ['sales', [['net', 'sales.net'], ['sd', 'sales.sd'], ['vat', 'sales.vat'], ['total', 'sales.total']]],
  ['purchase', [['net', 'purchase.net'], ['vat', 'purchase.vat'], ['total', 'purchase.total'], ['rebate', 'rebate']]],
  ['payable', [['payableNow', 'payable']]],
  ['carry', [['carryNext', 'carry']]],
]

const pick = (data, path) => path.split('.').reduce((o, k) => (o == null ? o : o[k]), data)
const showDay = (d) => (d ? dayjs(d).format('DD-MM-YYYY') : '')

// মূসক-৯.১ এর সারি: অংশের শিরোনাম + তার মানগুলো
function returnRows(data, t) {
  const rows = []
  for (const [section, items] of RETURN_SECTIONS) {
    rows.push({ _k: `h-${section}`, head: true, label: t(`acc.mushak.ret.${section}`) })
    for (const [key, path] of items) {
      rows.push({ _k: `${section}-${key}`, label: t(`acc.mushak.ret.${key}`), amount: pick(data, path) })
    }
  }
  return rows
}

export default function Mushak() {
  const { t } = useTranslation()
  const { token } = theme.useToken()
  const [query, setQuery] = useSearchParams()
  const book = BOOKS.includes(query.get('book')) ? query.get('book') : 'purchases'
  const [month, setMonth] = useState(() => dayjs().subtract(1, 'month'))
  const [printing, setPrinting] = useState(false)

  const params = { month: month.format('YYYY-MM') }
  const { data, error, isFetching, refetch } = useQuery({
    queryKey: ['studio', 'mushak', book, params.month],
    queryFn: async () => (await api.get(`/studio/accounts/mushak/${book}`, { params })).data.data,
  })

  const isReturn = book === 'return'
  const defs = COLUMNS[book] ?? []
  const formNo = t(`acc.mushak.forms.${book}`)
  const heading = `${formNo} · ${t(`acc.mushak.books.${book}`)}`
  const seller = data?.seller ?? {}

  const columns = defs.map(([key, type]) => ({
    key,
    dataIndex: key,
    title: t(`acc.mushak.col.${key}`),
    align: type === 'money' ? 'right' : undefined,
    render: (value, row) => {
      if (type === 'date') return showDay(value)
      const text = type === 'money' ? money(value) : value
      if (key === 'challan_no' && row.cancelled) {
        return (
          <Space size={4}>
            <span>{text}</span>
            <Tag color="error">{t('acc.mushak.cancelled')}</Tag>
          </Space>
        )
      }
      return type === 'money' ? <span style={{ whiteSpace: 'nowrap' }}>{text}</span> : text
    },
  }))

  const returnColumns = [
    {
      key: 'label',
      dataIndex: 'label',
      title: t('acc.mushak.ret.item'),
      render: (value, row) => (row.head ? <strong>{value}</strong> : value),
    },
    {
      key: 'amount',
      dataIndex: 'amount',
      title: t('acc.mushak.ret.amount'),
      align: 'right',
      width: 200,
      render: (value, row) => (row.head ? '' : <span style={{ whiteSpace: 'nowrap' }}>{money(value)}</span>),
    },
  ]

  return (
    <>
      <PageHeader
        title={t('menu.mushak')}
        extra={
          <Space>
            <DatePicker picker="month" format="MM-YYYY" allowClear={false} value={month} onChange={setMonth} />
            <Button icon={<PrinterOutlined />} disabled={!data || isFetching} onClick={() => setPrinting(true)}>
              {t('common.print')}
            </Button>
          </Space>
        }
      />
      <Tabs activeKey={book} onChange={(key) => setQuery({ book: key }, { replace: true })} items={BOOKS.map((key) => ({ key, label: t(`acc.mushak.forms.${key}`) }))} />
      <Card styles={{ body: { padding: 16 } }}>
        <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
          {t(`acc.mushak.bookHelp.${book}`)}
        </Typography.Paragraph>
        {error ? (
          <Result status="warning" title={apiErrorMessage(error)} extra={<Button onClick={() => refetch()}>{t('common.retry')}</Button>} />
        ) : isReturn ? (
          <Table
            rowKey="_k"
            size="small"
            bordered
            loading={isFetching}
            columns={returnColumns}
            dataSource={data ? returnRows(data, t) : []}
            pagination={false}
            onRow={(row) => (row.head ? { style: { background: token.colorFillQuaternary } } : {})}
          />
        ) : (
          <Table
            rowKey={(row) => row._i}
            size="small"
            bordered
            loading={isFetching}
            columns={columns}
            dataSource={(data?.rows ?? []).map((row, i) => ({ ...row, _i: i }))}
            scroll={{ x: 'max-content' }}
            pagination={{ defaultPageSize: 100, showSizeChanger: true, pageSizeOptions: [100, 500], hideOnSinglePage: true }}
            onRow={(row) => (row.cancelled ? { style: { color: token.colorTextDescription, background: token.colorFillQuaternary } } : {})}
            summary={() =>
              data?.totals && data.rows.length > 0 ? (
                <Table.Summary fixed>
                  <Table.Summary.Row>
                    {defs.map(([key, type], i) => (
                      <Table.Summary.Cell key={key} index={i} align={type === 'money' ? 'right' : 'left'}>
                        <strong>{i === 0 ? t('acc.mushak.grand') : key in data.totals ? money(data.totals[key]) : ''}</strong>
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
        <PrintModal title={heading} width={isReturn ? 760 : 1100} header={false} onClose={() => setPrinting(false)}>
          <div style={{ fontSize: 13 }}>
            <div style={{ display: 'flex', justifyContent: 'space-between', alignItems: 'flex-start' }}>
              <div style={{ flex: 1 }} />
              <div style={{ textAlign: 'center', flex: 3 }}>
                <div style={{ fontWeight: 700 }}>{t('acc.mushak.government')}</div>
                <div style={{ fontWeight: 700 }}>{t('acc.mushak.board')}</div>
                <div style={{ fontWeight: 700, fontSize: 16, marginTop: 6 }}>{t(`acc.mushak.books.${book}`)}</div>
                <div>{t(`acc.mushak.rules.${book}`)}</div>
              </div>
              <div style={{ flex: 1, textAlign: 'right' }}>
                <span style={{ border: '1px solid #262626', padding: '2px 8px', fontWeight: 700 }}>{formNo}</span>
              </div>
            </div>
            <div style={{ margin: '12px 0' }}>
              <MushakInfo
                rows={[
                  [t('acc.mushak.sellerName'), seller.name || t('app.name')],
                  [t('acc.mushak.sellerBin'), seller.bin || '………………………………'],
                  [t('acc.mushak.sellerAddress'), seller.address],
                  [t('acc.mushak.taxPeriod'), dayjs(`${data.month}-01`).format('MM-YYYY')],
                ]}
              />
            </div>
            {isReturn ? (
              <table className="print-table">
                <thead>
                  <tr>
                    <th>{t('acc.mushak.ret.item')}</th>
                    <th className="num">{t('acc.mushak.ret.amount')}</th>
                  </tr>
                </thead>
                <tbody>
                  {returnRows(data, t).map((row) =>
                    row.head ? (
                      <tr key={row._k} style={{ fontWeight: 700, background: '#fafafa' }}>
                        <td colSpan={2}>{row.label}</td>
                      </tr>
                    ) : (
                      <tr key={row._k}>
                        <td>{row.label}</td>
                        <td className="num">{plain(row.amount)}</td>
                      </tr>
                    ),
                  )}
                </tbody>
              </table>
            ) : (
              <div style={{ overflowX: 'auto' }}>
                <table className="print-table print-wide">
                  <thead>
                    <tr>
                      <th>{t('acc.mushak.serial')}</th>
                      {defs.map(([key, type]) => (
                        <th key={key} className={type === 'money' ? 'num' : undefined}>
                          {t(`acc.mushak.col.${key}`)}
                        </th>
                      ))}
                    </tr>
                  </thead>
                  <tbody>
                    {data.rows.map((row, i) => (
                      <tr key={`${row.challan_no}-${i}`} style={row.cancelled ? { color: '#8c8c8c', background: '#fafafa' } : undefined}>
                        <td className="num">{i + 1}</td>
                        {defs.map(([key, type]) => (
                          <td key={key} className={type === 'money' ? 'num' : type === 'date' ? 'day' : undefined}>
                            {type === 'money' ? plain(row[key]) : type === 'date' ? showDay(row[key]) : row[key]}
                            {key === 'challan_no' && row.cancelled ? ` (${t('acc.mushak.cancelled')})` : ''}
                          </td>
                        ))}
                      </tr>
                    ))}
                    <tr style={{ fontWeight: 700 }}>
                      <td />
                      {defs.map(([key, type], i) => (
                        <td key={key} className={type === 'money' ? 'num' : undefined}>
                          {i === 0 ? t('acc.mushak.grand') : type === 'money' && key in data.totals ? plain(data.totals[key]) : ''}
                        </td>
                      ))}
                    </tr>
                  </tbody>
                </table>
              </div>
            )}
            <div style={{ marginTop: 32 }}>
              <MushakInfo
                rows={[
                  [t('acc.mushak.signatory'), seller.signatory || '………………………………'],
                  [t('acc.mushak.post'), seller.signatory_title || '………………………………'],
                  [t('acc.mushak.signature'), '………………………………'],
                  [t('acc.mushak.seal'), ' '],
                ]}
              />
            </div>
          </div>
        </PrintModal>
      )}
    </>
  )
}
