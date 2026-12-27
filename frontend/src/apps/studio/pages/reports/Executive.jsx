import { Card, Col, Result, Row, Skeleton, Table, Tag, Typography } from 'antd'
import { CustomerServiceOutlined, FileTextOutlined, PercentageOutlined, RiseOutlined, TeamOutlined, UserAddOutlined, UserDeleteOutlined, UserOutlined, WalletOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import LineChart from '@/components/LineChart'
import PageHeader from '@/components/PageHeader'
import Tiles from '@/components/Tiles'
import { colors } from '@/theme'
import { money } from '@/utils/money'

const monthLabel = (m) => dayjs(`${m}-01`).format('MM-YYYY')

// আগের মাসের একই মাপের সাথে তুলনা; goodUp = বাড়লে ভালো
function Change({ now, before, goodUp = true }) {
  const { t } = useTranslation()
  if (!before) return <Typography.Text type="secondary">{'\u00a0'}</Typography.Text>
  const pct = Math.round(((now - before) / Math.abs(before)) * 100)
  const good = pct === 0 ? null : pct > 0 === goodUp
  return (
    <Typography.Text type="secondary">
      <Tag color={good === null ? 'default' : good ? 'success' : 'error'}>{`${pct > 0 ? '+' : ''}${pct}%`}</Tag>
      {t('exec.vsPrev')}
    </Typography.Text>
  )
}

// Studio → মালিকের ড্যাশবোর্ড: ১২ মাসের বৃদ্ধি, আয়, আদায়, লাভ, সাপোর্ট, সেরা এলাকা ও প্যাকেজ
export default function Executive() {
  const { t } = useTranslation()
  const { data, error } = useQuery({ queryKey: ['studio', 'executive'], queryFn: async () => (await api.get('/studio/reports/executive')).data.data })
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />

  const { months, support } = data
  // চলতি মাস অসম্পূর্ণ, তাই টাকার তুলনা শেষ দুই পূর্ণ মাসে
  const [prev2, last, now] = months.slice(-3)
  const hasMoney = last.billed !== undefined
  const hasProfit = last.profit !== undefined
  const rate = (m) => (m.billed ? Math.round((m.collected / m.billed) * 100) : 0)
  const points = months.map((m) => ({ ...m, label: monthLabel(m.month) }))
  const chart = (title, series, format) => (
    <Col xs={24} xl={12}>
      <Card title={title} style={{ height: '100%' }}>
        <LineChart points={points} series={series.map(([key, color]) => ({ key, color, name: t(`exec.${key}`) }))} format={format} ariaLabel={title} />
      </Card>
    </Col>
  )
  const cards = [
    { key: 'customers', icon: TeamOutlined, color: 'blue', value: now.customers, note: <Change now={now.customers} before={last.customers} /> },
    { key: 'net', icon: UserAddOutlined, color: 'green', value: now.new - now.left, note: t('dashboard.newLeft', { n: now.new, left: now.left }) },
    { key: 'churn', icon: UserDeleteOutlined, color: 'red', value: `${last.churn}%`, note: <Change now={last.churn} before={prev2.churn} goodUp={false} />, month: last.month },
    hasMoney && { key: 'billed', icon: FileTextOutlined, color: 'blue', value: money(last.billed), note: <Change now={last.billed} before={prev2.billed} />, month: last.month },
    hasMoney && { key: 'rate', icon: PercentageOutlined, color: 'green', value: `${rate(last)}%`, note: `${money(last.collected)} / ${money(last.billed)}`, month: last.month },
    hasMoney && { key: 'arpu', icon: UserOutlined, color: 'purple', value: money(last.arpu), note: <Change now={last.arpu} before={prev2.arpu} />, month: last.month },
    hasMoney && { key: 'due', icon: WalletOutlined, color: 'orange', value: money(data.due), tone: data.due > 0 ? 'bad' : '' },
    hasProfit && { key: 'profit', icon: RiseOutlined, color: 'green', value: money(last.profit), note: <Change now={last.profit} before={prev2.profit} />, month: last.month },
    { key: 'support', icon: CustomerServiceOutlined, color: 'pink', value: support.hours === null ? '—' : t('exec.hours', { n: support.hours }), note: t('exec.supportNote', { opened: support.opened, solved: support.solved, late: support.late }) },
  ].filter(Boolean)
  const num = (key, title, isMoney) => ({ title, dataIndex: key, align: 'right', render: (v) => (isMoney ? money(v) : v) })

  return (
    <>
      <PageHeader title={t('menu.executive')} />
      <Tiles min={270} items={cards.map(({ note, month, ...c }) => ({ ...c, label: `${t(`exec.${c.key}Card`)}${month ? ` (${monthLabel(month)})` : ''}`, hint: note }))} />
      <Row gutter={[14, 14]}>
        {chart(t('exec.growth'), [['customers', colors.primary]], String)}
        {chart(t('exec.newLeft'), [['new', colors.success], ['left', colors.danger]], String)}
        {hasMoney && chart(t('exec.billing'), [['billed', colors.primary], ['collected', colors.success]], money)}
        {hasProfit && chart(t('exec.books'), [['income', colors.success], ['expense', colors.danger]], money)}
        <Col xs={24} xl={12}>
          <Card title={t(hasMoney ? 'exec.topAreas' : 'exec.bigAreas')} style={{ height: '100%' }}>
            <Table
              rowKey={(r) => `${r.zone}|${r.area}`}
              size="small"
              pagination={false}
              scroll={{ x: 'max-content' }}
              dataSource={data.areas}
              columns={[
                { title: t('locations.area'), key: 'area', render: (_, r) => (r.area === '—' ? r.zone : `${r.area}, ${r.zone}`) },
                num('customers', t('exec.customers')),
                hasMoney && num('collected', t('exec.collected'), true),
                hasMoney && num('due', t('exec.dueCard'), true),
              ].filter(Boolean)}
            />
          </Card>
        </Col>
        <Col xs={24} xl={12}>
          <Card title={t('exec.topPackages')} style={{ height: '100%' }}>
            <Table
              rowKey="package"
              size="small"
              pagination={false}
              scroll={{ x: 'max-content' }}
              dataSource={data.packages}
              columns={[
                { title: t('exec.package'), dataIndex: 'package' },
                num('active', t('exec.connections')),
                num('new', t('exec.newThisMonth')),
                hasMoney && num('monthly', t('exec.monthly'), true),
              ].filter(Boolean)}
            />
          </Card>
        </Col>
        <Col span={24}>
          <Card title={t('exec.table')}>
            <Table
              rowKey="month"
              size="small"
              pagination={false}
              scroll={{ x: 'max-content' }}
              dataSource={[...months].reverse()}
              columns={[
                { title: t('exec.month'), dataIndex: 'month', render: monthLabel },
                num('customers', t('exec.customers')),
                num('new', t('exec.new')),
                num('left', t('exec.left')),
                { title: t('exec.churnCard'), dataIndex: 'churn', align: 'right', render: (v) => `${v}%` },
                ...(hasMoney ? [num('billed', t('exec.billed'), true), num('collected', t('exec.collected'), true), num('arpu', t('exec.arpuCard'), true)] : []),
                ...(hasProfit ? [num('income', t('exec.income'), true), num('expense', t('exec.expense'), true), num('profit', t('exec.profitCard'), true)] : []),
              ]}
            />
          </Card>
        </Col>
      </Row>
    </>
  )
}
