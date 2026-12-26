import { Alert, Button, Card, Col, Result, Row, Select, Skeleton, Space, Tag, Typography, theme } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import dayjs from 'dayjs'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import { ALERTS_KEY, useAcknowledge, useActiveAlerts } from '@/hooks/useAlerts'
import { useFilters } from '@/hooks/useFilters'
import TelegramCard from '../../components/TelegramCard'

const LEVEL_COLORS = { ok: 'success', warning: 'warning', critical: 'error', unknown: 'default', off: 'default' }
const STATUS_COLORS = { open: 'error', acknowledged: 'processing', resolved: 'success' }

// সেটিংস → সার্ভার ও অ্যালার্ট
export default function Health() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data, error } = useQuery({
    queryKey: ['studio', 'health'],
    queryFn: async () => (await api.get('/studio/health')).data.data,
    refetchInterval: 60000,
  })

  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  if (!data) return <Skeleton active />

  return (
    <>
      <PageHeader
        title={t('menu.health')}
        extra={
          data.checked_at && (
            <Typography.Text type="secondary">
              {t('health.checkedAt')}: <DateText value={data.checked_at} />
            </Typography.Text>
          )
        }
      />
      {!data.is_current && (
        <Alert type="error" showIcon title={t('health.notRunning')} description={t('backup.noSchedulerHelp')} style={{ marginBottom: 16 }} />
      )}
      <Row gutter={[12, 12]} style={{ marginBottom: 16 }}>
        {data.results.map((r) => (
          <Col key={`${r.type}${r.target}`} xs={24} sm={12} lg={8} xxl={6}>
            <CheckCard result={r} />
          </Col>
        ))}
      </Row>
      {data.history.length > 1 && (
        <Card title={t('health.last24h')} style={{ marginBottom: 16 }}>
          <Row gutter={[24, 16]}>
            <Col xs={24} lg={12}>
              <UsageChart label={t('health.checks.cpu')} points={data.history.map(([time, cpu]) => [time, cpu])} />
            </Col>
            <Col xs={24} lg={12}>
              <UsageChart label={t('health.checks.memory')} points={data.history.map(([time, , memory]) => [time, memory])} />
            </Col>
          </Row>
        </Card>
      )}
      <AlertTable manage={can('health.manage')} />
      {can('health.manage') && (
        <Row style={{ marginTop: 16 }}>
          <Col xs={24} lg={12}>
            <TelegramCard />
          </Col>
        </Row>
      )}
    </>
  )
}

function CheckCard({ result }) {
  const { t } = useTranslation()
  return (
    <Card size="small" style={{ height: '100%' }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 8 }}>
        <Typography.Text type="secondary">
          {t(`health.checks.${result.type}`, result.type)} {result.target}
        </Typography.Text>
        <Tag color={LEVEL_COLORS[result.level]} style={{ marginInlineEnd: 0 }}>
          {t(`health.levels.${result.level}`)}
        </Tag>
      </div>
      <div style={{ fontWeight: 600, fontSize: 16 }}>{result.value ?? '—'}</div>
      {result.message && <Typography.Text style={{ fontSize: 12, wordBreak: 'break-word' }}>{result.message}</Typography.Text>}
    </Card>
  )
}

const WIDTH = 600
const HEIGHT = 120
const GAP_SECONDS = 20 * 60 // এর বেশি ফাঁক = সার্ভার বন্ধ ছিল, লাইন জোড়া লাগে না

// ০–১০০% এর ২৪ ঘণ্টার রেখা
function UsageChart({ label, points }) {
  const { token } = theme.useToken()
  const valid = points.filter(([, value]) => value !== null)
  if (!valid.length) return null

  const end = points[points.length - 1][0]
  const start = end - 86400
  const x = (time) => ((time - start) / 86400) * WIDTH
  const y = (value) => HEIGHT - (value / 100) * HEIGHT
  const path = valid
    .map(([time, value], i) => `${i === 0 || time - valid[i - 1][0] > GAP_SECONDS ? 'M' : 'L'}${x(time).toFixed(1)} ${y(value).toFixed(1)}`)
    .join(' ')
  const now = valid[valid.length - 1][1]
  const max = Math.max(...valid.map(([, value]) => value))

  return (
    <div>
      <div style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 4 }}>
        <Typography.Text strong>{label}</Typography.Text>
        <Typography.Text type="secondary">
          {now}% · max {max}%
        </Typography.Text>
      </div>
      <svg viewBox={`0 0 ${WIDTH} ${HEIGHT}`} preserveAspectRatio="none" role="img" aria-label={`${label}: ${now}%, max ${max}%`} style={{ width: '100%', height: HEIGHT, display: 'block' }}>
        {[0, 50, 100].map((value) => (
          <line key={value} x1="0" x2={WIDTH} y1={y(value)} y2={y(value)} stroke={token.colorSplit} vectorEffect="non-scaling-stroke" />
        ))}
        <path d={path} fill="none" stroke="#1565c0" strokeWidth="2" strokeLinejoin="round" strokeLinecap="round" vectorEffect="non-scaling-stroke" />
      </svg>
      <div style={{ display: 'flex', justifyContent: 'space-between', fontSize: 12, color: token.colorTextTertiary, marginTop: 4 }}>
        {[start, start + 43200, end].map((time) => (
          <span key={time}>{dayjs.unix(time).format('hh:mm A')}</span>
        ))}
      </div>
    </div>
  )
}

function AlertTable({ manage }) {
  const { t } = useTranslation()
  const [filters, setFilters, view] = useFilters('alerts')
  const acknowledge = useAcknowledge()
  const { data: active } = useActiveAlerts(true) // নতুন অ্যালার্ট এলে তালিকাও আবার আনতে

  const columns = [
    { title: t('audit.time'), key: 'time', render: (_, r) => <DateText value={r.opened_at} /> },
    { title: t('alerts.severity'), key: 'severity', render: (_, r) => <Tag color={LEVEL_COLORS[r.severity]}>{t(`alerts.severities.${r.severity}`)}</Tag> },
    { title: t('alerts.message'), key: 'message', render: (_, r) => <div style={{ minWidth: 220, maxWidth: 520, wordBreak: 'break-word' }}>{r.message}</div> },
    { title: t('common.status'), key: 'status', render: (_, r) => <Tag color={STATUS_COLORS[r.status]}>{t(`alerts.statuses.${r.status}`)}</Tag> },
    { title: t('alerts.resolvedAt'), key: 'resolved', render: (_, r) => <DateText value={r.resolved_at} /> },
    {
      title: t('common.actions'),
      key: 'actions',
      render: (_, r) =>
        manage && r.status === 'open' ? (
          <Button size="small" disabled={acknowledge.isPending} onClick={() => acknowledge.mutate(r.id)}>
            {t('alerts.seen')}
          </Button>
        ) : (
          r.acknowledged_by && t('alerts.seenBy', { name: r.acknowledged_by })
        ),
    },
  ]

  return (
    <DataTable
      url="/studio/alerts"
      queryKey={[...ALERTS_KEY, 'list', active?.items.map((a) => a.id).join()]}
      filters={filters}
      view={view}
      columns={columns}
      toolbar={
        <Space wrap>
          <Typography.Text strong>{t('dashboard.alerts')}</Typography.Text>
          <Select
            allowClear
            placeholder={t('common.status')}
            style={{ width: 160 }}
            value={filters.status}
            onChange={(status) => setFilters((f) => ({ ...f, status }))}
            options={Object.keys(STATUS_COLORS).map((value) => ({ value, label: t(`alerts.statuses.${value}`) }))}
          />
          <Select
            allowClear
            placeholder={t('alerts.severity')}
            style={{ width: 150 }}
            value={filters.severity}
            onChange={(severity) => setFilters((f) => ({ ...f, severity }))}
            options={['critical', 'warning'].map((value) => ({ value, label: t(`alerts.severities.${value}`) }))}
          />
        </Space>
      }
    />
  )
}
