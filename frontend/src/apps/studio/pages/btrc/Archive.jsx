import { useState } from 'react'
import dayjs from 'dayjs'
import { Alert, App, Button, Card, DatePicker, Empty, Progress, Result, Skeleton, Space, Tabs, Tag, Tooltip, Typography } from 'antd'
import { CalendarOutlined, DatabaseOutlined, DownloadOutlined, FileExcelOutlined, HddOutlined, PrinterOutlined, RiseOutlined, SafetyCertificateOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import PrintModal from '@/components/PrintModal'
import ListTable from '@/components/table/ListTable'
import Tiles from '@/components/Tiles'
import { download } from '@/utils/download'
import { formatBytes } from '@/utils/formatBytes'
import { count } from './shared'
import { useUnlock } from './useUnlock'
import { term } from '@/utils/bangla'

const TYPES = ['session', 'nat', 'syslog']

// Studio → BTRC লগ → Archive: প্রতিদিনের ফাইল ও SHA-256 চেইন, মাসিক রিপোর্ট, জায়গার হিসাব
export default function Archive() {
  const { t } = useTranslation()
  return (
    <>
      <PageHeader title={t('menu.logArchive')} />
      <Storage />
      <Tabs
        items={[
          { key: 'files', label: t('btrc.files'), children: <Files /> },
          { key: 'month', label: t('btrc.monthReport'), children: <Month /> },
        ]}
      />
    </>
  )
}

function Storage() {
  const { t } = useTranslation()
  const { data, error } = useQuery({ queryKey: ['studio', 'btrc-storage'], queryFn: async () => (await api.get('/studio/btrc/storage')).data.data })
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Card style={{ marginBottom: 16 }}><Skeleton active paragraph={{ rows: 2 }} /></Card>
  const s = data.storage
  const used = s.disk_total ? Math.round((1 - s.disk_free / s.disk_total) * 100) : 0
  const kept = s.database_bytes + s.archive_bytes
  const short = s.needed_bytes - kept > s.disk_free
  return (
    <>
      <Tiles
        min={210}
        items={[
          { label: t('btrc.perDay'), value: s.measured_days ? formatBytes(s.archive_per_day) : '—', hint: t('btrc.rowsPerDay', { count: count(s.rows_per_day) }), icon: CalendarOutlined, color: 'blue' },
          { label: t('btrc.kept'), value: formatBytes(kept), hint: t('btrc.keptParts', { db: formatBytes(s.database_bytes), files: formatBytes(s.archive_bytes) }), icon: DatabaseOutlined, color: 'purple' },
          { label: t('btrc.needed'), value: s.measured_days ? formatBytes(s.needed_bytes) : '—', hint: t('btrc.neededHelp', { count: s.measured_days }), icon: RiseOutlined, color: 'orange' },
          { label: t('btrc.diskFree'), value: formatBytes(s.disk_free), hint: <Progress percent={used} size="small" status={used > 90 ? 'exception' : 'normal'} />, icon: HddOutlined, color: 'green' },
        ]}
      />
      {short && <Alert type="error" showIcon title={t('btrc.diskShort')} style={{ marginBottom: 16 }} />}
    </>
  )
}

function Files() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { message, modal } = App.useApp()
  const queryClient = useQueryClient()
  const { guard, unlockModal } = useUnlock()
  const [busy, setBusy] = useState(false)

  async function verify() {
    setBusy(true)
    try {
      const { data } = await api.post('/studio/btrc/archives/verify')
      queryClient.invalidateQueries({ queryKey: ['studio', 'btrc-archives'] })
      if (data.data.problems.length) modal.error({ title: data.message, content: data.data.problems.map((p) => <div key={p}>{p}</div>) })
      else message.success(data.message)
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  return (
    <>
      <DataTable
        title={t('btrc.files')}
        url="/studio/btrc/archives"
        queryKey={['studio', 'btrc-archives']}
        toolbar={
          <>
            <Typography.Text type="secondary" style={{ flex: 1, minWidth: 240 }}>{t('btrc.chainHelp')}</Typography.Text>
            {can('btrc.manage') && <Button icon={<SafetyCertificateOutlined />} loading={busy} onClick={verify}>{t('btrc.verify')}</Button>}
          </>
        }
        locale={{ emptyText: <Empty description={t('btrc.noFiles')} /> }}
        columns={[
          { title: t('btrc.date'), dataIndex: 'date', render: (v) => <DateText value={v} withTime={false} /> },
          { title: t('common.type'), dataIndex: 'type', render: (v) => t(`btrc.logTypes.${v}`) },
          { title: t('btrc.rows'), dataIndex: 'row_count', align: 'right', render: count },
          { title: t('btrc.size'), dataIndex: 'size_bytes', align: 'right', render: formatBytes },
          { title: term('SHA-256'), dataIndex: 'sha256', render: (v) => <Typography.Text code copyable={{ text: v }}>{v.slice(0, 16)}…</Typography.Text> },
          { title: t('btrc.copy'), dataIndex: 'copied_at', render: (v) => (v ? <DateText value={v} /> : '—') },
          { title: t('common.status'), key: 's', render: (_, a) => (a.problem ? <Tag color="error">{a.problem}</Tag> : a.deleted_at ? <Tag>{t('btrc.expired')}</Tag> : <Tooltip title={<DateText value={a.verified_at} />}><Tag color="success">{t('btrc.verified')}</Tag></Tooltip>) },
          can('btrc.manage') && {
            title: '',
            key: 'a',
            render: (_, a) => !a.deleted_at && <Button size="small" type="text" icon={<DownloadOutlined />} aria-label={t('btrc.download')} onClick={() => guard(() => download(`/studio/btrc/archives/${a.id}/download`)).catch((e) => message.error(apiErrorMessage(e)))} />,
          },
        ].filter(Boolean)}
      />
      {unlockModal}
    </>
  )
}

function Month() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [month, setMonth] = useState(dayjs())
  const [printing, setPrinting] = useState(false)
  const key = month.format('YYYY-MM')
  const { data, error } = useQuery({ queryKey: ['studio', 'btrc-month', key], queryFn: async () => (await api.get('/studio/btrc/month', { params: { month: key } })).data.data })
  return (
    <Card
      extra={
        <Space wrap>
          <DatePicker picker="month" value={month} onChange={(v) => v && setMonth(v)} format="MM-YYYY" allowClear={false} disabledDate={(d) => d.isAfter(dayjs())} />
          <Button icon={<PrinterOutlined />} disabled={!data} onClick={() => setPrinting(true)}>{t('btrc.printPdf')}</Button>
          <Button icon={<FileExcelOutlined />} disabled={!data} onClick={() => download('/studio/btrc/month', { month: key, export: 1 }).catch((e) => message.error(apiErrorMessage(e)))}>{term('Excel')}</Button>
        </Space>
      }
    >
      {error ? <Result status="warning" title={apiErrorMessage(error)} /> : data ? <MonthBody data={data} /> : <Skeleton active />}
      {printing && (
        <PrintModal title={t('btrc.monthReport')} width={900} onClose={() => setPrinting(false)}>
          <div style={{ textAlign: 'center', fontWeight: 600, fontSize: 16, marginBottom: 12 }}>{t('btrc.monthReport')} — {month.format('MM-YYYY')}</div>
          <MonthBody data={data} full />
        </PrintModal>
      )}
    </Card>
  )
}

function MonthBody({ data, full }) {
  const { t } = useTranslation()
  const { summary: s, days, gaps } = data
  return (
    <>
      <Space size={[24, 8]} wrap style={{ marginBottom: 16 }}>
        {[['btrc.activeCustomers', s.customers], ['btrc.devices', s.sources], ...TYPES.map((k) => [`btrc.logTypes.${k}`, s[k]]), ['btrc.lookups', s.lookups]].map(([label, value]) => (
          <span key={label}>{t(label)}: <strong>{count(value)}</strong></span>
        ))}
      </Space>
      <ListTable
        title={t('btrc.monthReport')}
        name="btrc-days"
        size="small"
        rowKey="date"
        pagination={false}
        dataSource={days}
        scroll={full ? undefined : { x: 'max-content' }}
        locale={{ emptyText: <Empty description={t('btrc.noDays')} /> }}
        columns={[
          { title: t('btrc.date'), dataIndex: 'date', render: (v) => <DateText value={v} withTime={false} /> },
          ...TYPES.map((k) => ({
            title: t(`btrc.logTypes.${k}`),
            key: k,
            render: (_, d) => (d[k] ? <>{count(d[k].rows)}<div style={{ fontSize: 11, fontFamily: 'monospace', overflowWrap: 'anywhere' }}>{full ? d[k].sha256 : `${d[k].sha256.slice(0, 12)}…`}</div></> : '—'),
          })),
        ]}
      />
      <div style={{ fontWeight: 600, margin: '16px 0 8px' }}>{t('btrc.gaps')}</div>
      {gaps.length ? gaps.map((g, i) => <div key={i}>• {g.message} — <DateText value={g.from} /> – {g.to ? <DateText value={g.to} /> : t('btrc.running')} ({t('btrc.gapMinutes', { count: g.minutes })})</div>) : t('btrc.noGaps')}
    </>
  )
}
