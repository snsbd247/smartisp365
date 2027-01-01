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
import Book61 from '@/components/mushak/Book61'
import Book62 from '@/components/mushak/Book62'
import Return91 from '@/components/mushak/Return91'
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

const showDay = (d) => (d ? dayjs(d).format('DD-MM-YYYY') : '')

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
          <div style={{ overflowX: 'auto' }}>{data ? <Return91 data={data} /> : null}</div>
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
      {printing && data && !isReturn && (book === 'purchases'
        ? <Book61 data={data} onClose={() => setPrinting(false)} />
        : <Book62 data={data} onClose={() => setPrinting(false)} />)}
      {printing && data && isReturn && (
        <PrintModal title={heading} width={1100} header={false} onClose={() => setPrinting(false)}>
          <Return91 data={data} />
        </PrintModal>
      )}
    </>
  )
}
