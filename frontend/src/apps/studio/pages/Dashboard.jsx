import { useEffect, useState } from 'react'
import { Alert, Skeleton } from 'antd'
import {
  CalendarOutlined,
  CheckCircleOutlined,
  CustomerServiceOutlined,
  ExclamationCircleOutlined,
  FileDoneOutlined,
  PieChartOutlined,
  TeamOutlined,
  UserAddOutlined,
  UserDeleteOutlined,
  WalletOutlined,
  WifiOutlined,
} from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import { useActiveAlerts } from '@/hooks/useAlerts'
import { useBackupStatus } from '@/hooks/useBackupStatus'
import { money } from '@/utils/money'
import { AreasCard, AttentionCard, BillingCard, ExpiringCard, FinanceCard, Kpi, MonthsCard, PaymentsCard, ResellersCard, StatusCard, SystemCard } from './dashboard/cards'
import { digits, percent } from './dashboard/format'

const count = (n) => Number(n || 0).toLocaleString('en-IN')
const taka = (value) => money(Math.round(value || 0))

function logState(logs, t) {
  if (!logs) return null
  if (!logs.enabled) return { state: 'off', text: t('btrc.off') }
  if (!logs.running) return { state: 'bad', text: t('btrc.notRunning') }
  return logs.alerts ? { state: 'bad', text: t('btrc.hasAlerts', { count: logs.alerts }) } : { state: 'ok', text: t('noc.allOk') }
}

// কাস্টমার, টাকা, নেটওয়ার্ক, টিকেট, এলাকা ও রিসেলার এক পাতায়; অনুমতি না থাকলে ওই অংশ আসে না।
export default function Dashboard() {
  const { t } = useTranslation()
  const { can, user } = useAuth()
  const { data: stats, error } = useQuery({
    queryKey: ['studio', 'dashboard'],
    queryFn: async () => (await api.get('/studio/dashboard')).data.data,
    refetchInterval: 60_000,
  })
  // মেনুর ব্যাজের সাথে একই query (StudioLayout)
  const { data: approvals } = useQuery({
    queryKey: ['studio', 'approvals-count'],
    queryFn: async () => (await api.get('/studio/approvals/count')).data.data,
    enabled: can('billing.approve'),
    refetchInterval: 120_000,
  })
  const { data: backup } = useBackupStatus({ enabled: can('backup.view') })
  const { data: alerts } = useActiveAlerts(can('health.view'))
  const { data: btrc } = useQuery({
    queryKey: ['studio', 'btrc-sources'],
    queryFn: async () => (await api.get('/studio/btrc/sources')).data.data,
    enabled: can('btrc.view') && !user?.branch_id,
    refetchInterval: 60_000,
    retry: false,
  })

  return (
    <div className="dash">
      <div className="dash-top">
        <h1>{t('menu.dashboard')}</h1>
        <Clock />
      </div>
      {error && <Alert type="warning" showIcon title={apiErrorMessage(error)} style={{ marginBottom: 12 }} />}
      {!stats && !error && <Skeleton active paragraph={{ rows: 12 }} />}
      {stats && <Board stats={stats} approvals={approvals?.pending} server={alerts} backup={backup} logs={logState(btrc?.status, t)} />}
    </div>
  )
}

function Clock() {
  const { t, i18n } = useTranslation()
  const [now, setNow] = useState(() => dayjs())
  useEffect(() => {
    const timer = setInterval(() => setNow(dayjs()), 15_000)
    return () => clearInterval(timer)
  }, [])
  const weekday = now.toDate().toLocaleDateString(i18n.language === 'bn' ? 'bn-BD' : 'en-GB', { weekday: 'long' })
  return (
    <div className="dash-date">
      <span>
        {t('dashboard.todayIs')}: {digits(now.format('DD-MM-YYYY'), i18n.language)} ({weekday})
      </span>
      <span>
        {t('dashboard.time')}: {digits(now.format('hh:mm A'), i18n.language)}
      </span>
    </div>
  )
}

function Board({ stats, approvals, server, backup, logs }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { customers, billing, tickets, network } = stats
  const byStatus = customers?.by_status ?? {}
  // তালিকার মতোই: ছেড়ে যাওয়া ও শুধু WiFi কোড কেনা কাস্টমার মোটে নেই
  const total = ['active', 'suspended', 'pending', 'free'].reduce((sum, s) => sum + (byStatus[s] ?? 0), 0)
  const growth = customers ? customers.new_this_month - customers.left_this_month : 0
  const attention = [...stats.attention, approvals > 0 && { key: 'approvals', count: approvals, to: '/studio/billing/approvals' }].filter(Boolean)

  const kpis = [
    customers && { key: 'totalCustomers', icon: <TeamOutlined />, color: 'blue', value: count(total), to: '/studio/customers', tone: growth < 0 ? 'bad' : growth ? '' : 'plain', hint: t('dashboard.growth', { n: `${growth > 0 ? '+' : ''}${growth}` }) },
    customers && { key: 'activeCustomers', icon: <CheckCircleOutlined />, color: 'green', value: count(byStatus.active), to: '/studio/customers?status=active', hint: `(${percent(byStatus.active ?? 0, total)}%)` },
    network && { key: 'onlineNow', icon: <WifiOutlined />, color: 'green', value: count(network.online), to: '/studio/network/services', hint: `(${percent(network.online, network.online + network.offline)}%)` },
    customers && { key: 'newMonth', icon: <UserAddOutlined />, color: 'blue', value: `+${count(customers.new_this_month)}`, to: '/studio/customers', hint: t('dashboard.newHint') },
    customers && { key: 'leftMonth', icon: <UserDeleteOutlined />, color: 'red', value: count(customers.left_this_month), to: '/studio/customers?status=left', tone: customers.left_this_month ? 'bad' : 'plain', hint: t('dashboard.leftHint') },
    customers && { key: 'expiringSoon', icon: <CalendarOutlined />, color: 'purple', value: count(customers.expiring_3_days), to: '/studio/customers?expiring_days=3', tone: 'plain', hint: t('dashboard.expiringHint') },
    billing && { key: 'todayCollection', icon: <WalletOutlined />, color: 'green', value: taka(billing.today), to: '/studio/billing/payments', hint: t('dashboard.todayHint') },
    billing && { key: 'monthCollection', icon: <PieChartOutlined />, color: 'blue', value: taka(billing.month), to: '/studio/billing/payments', hint: t('dashboard.monthHint') },
    billing && { key: 'totalDue', icon: <ExclamationCircleOutlined />, color: 'orange', value: taka(billing.due), bad: billing.due > 0, to: '/studio/billing/dues', tone: 'plain', hint: t('dashboard.dueCustomers', { n: count(billing.due_customers) }) },
    tickets && { key: 'openTickets', icon: <CustomerServiceOutlined />, color: 'blue', value: count(tickets.active), to: '/studio/support/tickets', tone: tickets.overdue ? 'bad' : 'plain', hint: t('dashboard.ticketsOverdue', { n: tickets.overdue }) },
    tickets && { key: 'resolvedToday', icon: <FileDoneOutlined />, color: 'green', value: count(tickets.resolved_today), to: '/studio/support/tickets?view=all', hint: t('dashboard.resolvedHint') },
  ].filter(Boolean)

  return (
    <>
      {kpis.length > 0 && (
        <section className="kpis" style={{ '--n': kpis.length }}>
          {kpis.map(({ key, ...k }) => (
            <Kpi key={key} label={t(`dashboard.${key}`)} {...k} />
          ))}
        </section>
      )}
      <section className="dash-row">
        {customers && <StatusCard byStatus={byStatus} total={total} />}
        {billing && <BillingCard billing={billing} />}
        <AttentionCard items={attention} />
      </section>
      <section className="dash-row">
        {billing && <MonthsCard months={billing.months} to={can('reports.view') ? '/studio/reports?tab=collection' : '/studio/billing/payments'} />}
        {billing && <FinanceCard billing={billing} to={can('accounts.view') ? '/studio/accounts/cash-bank' : '/studio/billing/payments'} />}
        <SystemCard stats={stats} server={server} backup={backup} logs={logs} />
      </section>
      <section className="dash-row">
        {stats.expiring && <ExpiringCard items={stats.expiring} total={customers.expiring_7_days} />}
        {stats.recent_payments && <PaymentsCard items={stats.recent_payments} />}
        {stats.areas && <AreasCard areas={stats.areas} to={can('reports.view') ? '/studio/reports?tab=areas' : undefined} />}
        {stats.resellers && <ResellersCard resellers={stats.resellers} />}
      </section>
    </>
  )
}
