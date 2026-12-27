import { useState } from 'react'
import { Link } from 'react-router-dom'
import {
  ApiOutlined,
  CheckCircleFilled,
  CheckOutlined,
  ClusterOutlined,
  DeploymentUnitOutlined,
  ExclamationCircleFilled,
  ExclamationOutlined,
  FileTextOutlined,
  HddOutlined,
  MessageOutlined,
  SafetyCertificateOutlined,
  SaveOutlined,
  TeamOutlined,
  UserSwitchOutlined,
  WalletOutlined,
  WarningOutlined,
} from '@ant-design/icons'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import { money } from '@/utils/money'
import { digits, percent, short, ticks } from './format'

const taka = (value) => money(Math.round(value || 0))
const count = (n) => Number(n || 0).toLocaleString('en-IN')

export function DashCard({ title, to, more, extra, weight, min, children }) {
  const { t } = useTranslation()
  return (
    <article className="dash-card" style={{ '--w': weight, '--min': min }}>
      <div className="dash-card-head">
        <h2>{title}</h2>
        {extra}
        {to && (
          <Link className="more" to={to}>
            {more ?? t('dashboard.details')} →
          </Link>
        )}
      </div>
      {children}
    </article>
  )
}

export function Ring({ color, icon, className = '' }) {
  return <span className={`ring c-${color} ${className}`}>{icon}</span>
}

export function Kpi({ label, value, hint, tone, color, icon, to, bad }) {
  return (
    <Link className="kpi" to={to}>
      <Ring color={color} icon={icon} />
      <div className="kpi-label">{label}</div>
      <div className={`kpi-value${bad ? ' bad' : ''}`} style={{ '--len': Math.max(5, String(value).length) }}>
        {value}
      </div>
      <div className={`kpi-hint ${tone ?? ''}`}>{hint || '\u00a0'}</div>
    </Link>
  )
}

function Donut({ parts, label, value }) {
  const total = parts.reduce((sum, p) => sum + p.value, 0)
  const upTo = (n) => (total ? (parts.slice(0, n).reduce((sum, p) => sum + p.value, 0) / total) * 100 : 0)
  const stops = parts.map((p, i) => `${p.color} ${upTo(i)}% ${upTo(i + 1)}%`)
  return (
    <div className="donut" style={{ background: total ? `conic-gradient(${stops.join(',')})` : 'var(--st-track)' }}>
      <div>
        {label}
        <b>{value}</b>
      </div>
    </div>
  )
}

const STATUS_COLORS = { active: '#12a65b', suspended: '#e43d4b', pending: '#f3a11b', free: '#8c70dc', left: '#8fa8ca' }

// ছেড়ে যাওয়া কাস্টমার মোটে নেই, তাই তাদের পাশে শতাংশ নেই
export function StatusCard({ byStatus, total }) {
  const { t } = useTranslation()
  const parts = Object.entries(STATUS_COLORS).map(([status, color]) => ({ status, color, value: byStatus[status] ?? 0 }))
  return (
    <DashCard title={t('dashboard.statusTitle')} to="/studio/customers" weight={1.08}>
      <div className="donut-wrap">
        <Donut parts={parts.filter((p) => p.status !== 'left')} label={t('dashboard.total')} value={count(total)} />
        <div className="legend">
          {parts.map((p) => (
            <Link key={p.status} className="legend-row" to={`/studio/customers?status=${p.status}`}>
              <i style={{ background: p.color }} />
              {t(`status.${p.status}`)}
              <b>{count(p.value)}</b>
              <small>{p.status === 'left' ? '' : `${percent(p.value, total)}%`}</small>
            </Link>
          ))}
        </div>
      </div>
    </DashCard>
  )
}

const INVOICE_COLORS = { unpaid: 'red', partial: 'orange', paid: 'green', cancelled: 'grey' }

export function BillingCard({ billing }) {
  const { t } = useTranslation()
  const billed = billing.month_billed
  const paid = billing.month_billed_paid
  const done = percent(paid, billed)
  const rows = [
    { key: 'billed', value: billed, color: 'blue', icon: <FileTextOutlined /> },
    { key: 'collected', value: paid, color: 'green', icon: <CheckOutlined />, tone: 'good', part: done },
    { key: 'remaining', value: Math.max(0, billed - paid), color: 'red', icon: <ExclamationOutlined />, tone: 'warn', part: +(100 - done).toFixed(1) },
  ]
  return (
    <DashCard title={t('dashboard.billingProgress')} to="/studio/billing/invoices" weight={1.12}>
      {billed > 0 ? (
        <>
          <div className="bill-track" role="progressbar" aria-valuenow={done} aria-valuemin={0} aria-valuemax={100} aria-label={t('dashboard.collected')}>
            <div style={{ width: `${Math.min(100, done)}%` }} />
          </div>
          {rows.map((r) => (
            <div key={r.key} className={`bill-row ${r.tone ?? ''}`}>
              <Ring color={r.color} icon={r.icon} />
              {t(`dashboard.${r.key}`)}
              <b>
                {taka(r.value)}
                {r.part !== undefined && ` (${r.part}%)`}
              </b>
            </div>
          ))}
          <div className="chips">
            {Object.entries(INVOICE_COLORS).map(([status, color]) => (
              <span key={status} className={`chip c-${color}`}>
                {t(`status.${status}`)}: {count(billing.invoice_status?.[status]?.count)}
              </span>
            ))}
          </div>
        </>
      ) : (
        <div className="dash-empty">{t('dashboard.noBills')}</div>
      )}
    </DashCard>
  )
}

const URGENT = ['outages_open', 'routers_down', 'olts_down', 'tickets_overdue', 'orders_overdue', 'switches_down', 'onu_los', 'router_sync_failed']
const VISIBLE = 4

export function AttentionCard({ items }) {
  const { t } = useTranslation()
  const [all, setAll] = useState(false)
  const rank = (item) => (URGENT.includes(item.key) ? URGENT.indexOf(item.key) : URGENT.length)
  const sorted = [...items].sort((a, b) => rank(a) - rank(b))
  return (
    <DashCard
      title={t('dashboard.attention')}
      weight={1.05}
      extra={
        items.length > VISIBLE && (
          <button type="button" className="more" onClick={() => setAll(!all)} aria-expanded={all}>
            {all ? t('dashboard.showLess') : `${t('dashboard.seeAll')} (${items.length}) →`}
          </button>
        )
      }
    >
      {items.length === 0 && (
        <div className="all-clear">
          <CheckCircleFilled /> {t('dashboard.allClear')}
        </div>
      )}
      {(all ? sorted : sorted.slice(0, VISIBLE)).map((item) => {
        const urgent = rank(item) < URGENT.length
        return (
          <Link key={item.key} className="alert-row" to={item.to}>
            <Ring color={urgent ? 'red' : 'orange'} icon={urgent ? <ExclamationOutlined /> : <WarningOutlined />} />
            {t(`dashboard.att.${item.key}`, { days: item.days })}
            <b>{count(item.count)}</b>
          </Link>
        )
      })}
    </DashCard>
  )
}

export function MonthsCard({ months, to }) {
  const { t, i18n } = useTranslation()
  const scale = ticks(Math.max(...months.map((m) => m.amount)))
  const top = scale.at(-1)
  const month = (m, style) => new Date(`${m}-01T00:00:00`).toLocaleDateString(i18n.language === 'bn' ? 'bn-BD' : 'en-GB', { month: style })
  return (
    <DashCard title={t('dashboard.collectionHistory')} to={to} weight={1.08}>
      <div className="bars">
        <div className="bars-axis" aria-hidden="true">
          {[...scale].reverse().map((v) => (
            <span key={v}>{digits(short(v, t), i18n.language)}</span>
          ))}
        </div>
        <div className="bars-plot">
          {months.map((m) => (
            <div key={m.month} className="bar-col" title={`${month(m.month, 'long')}: ${money(m.amount)}`}>
              <div className="bar-box">
                <b>{m.amount > 0 && `৳${short(m.amount, t)}`}</b>
                <i style={{ height: `${(m.amount / top) * 100}%` }} />
              </div>
              <span>{month(m.month, 'long')}</span>
            </div>
          ))}
        </div>
      </div>
    </DashCard>
  )
}

const METHOD_COLORS = { cash: '#12a65b', bkash: '#e2136e', nagad: '#f29b16', rocket: '#8b50df', bank: '#1678e7', card: '#0f9aa8', reseller_balance: '#5b6ee1' }
const METHOD_TAGS = { cash: 'green', bkash: 'pink', nagad: 'orange', rocket: 'purple' }
const FALLBACK = ['#9ab0ce', '#c08552', '#6b8e23', '#708090']

export function FinanceCard({ billing, to }) {
  const { t } = useTranslation()
  const total = billing.by_method.reduce((sum, m) => sum + m.amount, 0)
  const parts = billing.by_method.map((m, i) => ({ ...m, value: m.amount, color: METHOD_COLORS[m.method] ?? FALLBACK[i % FALLBACK.length] }))
  return (
    <DashCard title={t('dashboard.finance')} to={to} weight={1.12}>
      {parts.length ? (
        <div className="donut-wrap">
          <Donut parts={parts} label={t('dashboard.total')} value={`৳${short(total, t)}`} />
          <div className="legend">
            {parts.map((m) => (
              <div key={m.method} className="legend-row" title={t('dashboard.payments', { n: m.count })}>
                <i style={{ background: m.color }} />
                {t(`bill.methods.${m.method}`, m.method)}
                <b>{taka(m.amount)}</b>
                <small>{percent(m.amount, total)}%</small>
              </div>
            ))}
          </div>
        </div>
      ) : (
        <div className="dash-empty">{t('dashboard.noPaymentsMonth')}</div>
      )}
      {billing.advance > 0 && (
        <div className="chips">
          <span className="chip c-green">
            {t('dashboard.advance')}: {taka(billing.advance)}
          </span>
        </div>
      )}
    </DashCard>
  )
}

const TONES = { ok: 'green', warn: 'orange', bad: 'red', off: 'grey' }

function SystemRow({ icon, name, state, text, to }) {
  return (
    <Link className={`sys-row c-${TONES[state]}`} to={to}>
      <Ring color="blue" icon={icon} className="square" />
      {name}
      <b>{text}</b>
      <span className="mark">{state === 'ok' ? <CheckCircleFilled /> : <ExclamationCircleFilled />}</span>
    </Link>
  )
}

export function SystemCard({ stats, server, backup, logs }) {
  const { t } = useTranslation()
  const { network, olts, onu, sms_live: sms } = stats
  const device = (total, down) => (down ? { state: 'bad', text: t('dashboard.sys.down', { n: down, total }) } : { state: 'ok', text: t('dashboard.sys.up', { n: total }) })
  const rows = [
    network && { key: 'routers', icon: <ClusterOutlined />, to: '/studio/network/routers', ...device(network.routers, network.down.length) },
    olts && { key: 'olts', icon: <DeploymentUnitOutlined />, to: '/studio/network/olt', ...device(olts.total, olts.down) },
    onu && { key: 'onus', icon: <ApiOutlined />, to: '/studio/network/olt?tab=onus', state: onu.online < onu.total ? 'warn' : 'ok', text: t('dashboard.sys.online', { n: count(onu.online), total: count(onu.total) }) },
    server && { key: 'server', icon: <HddOutlined />, to: '/studio/settings/health', state: server.items.length ? 'bad' : 'ok', text: server.items.length ? t('dashboard.sys.alerts', { n: server.items.length }) : t('dashboard.sys.normal') },
    sms !== null && sms !== undefined && { key: 'sms', icon: <MessageOutlined />, to: '/studio/sms/logs', state: sms ? 'ok' : 'warn', text: t(sms ? 'dashboard.sys.live' : 'dashboard.sys.test') },
    backup && {
      key: 'backup', icon: <SaveOutlined />, to: '/studio/settings/backup',
      state: !backup.last_success_at || backup.is_stale ? 'bad' : 'ok',
      text: backup.last_success_at ? dayjs(backup.last_success_at).format(dayjs(backup.last_success_at).isSame(dayjs(), 'day') ? 'hh:mm A' : 'DD-MM-YYYY hh:mm A') : t('dashboard.sys.never'),
    },
    logs && { key: 'logs', icon: <SafetyCertificateOutlined />, to: '/studio/btrc/sources', ...logs },
  ].filter(Boolean)
  if (!rows.length) return null
  return (
    <DashCard title={t('dashboard.systemStatus')} weight={1.05}>
      {rows.map(({ key, ...row }) => (
        <SystemRow key={key} name={t(`dashboard.sys.${key}`)} {...row} />
      ))}
    </DashCard>
  )
}

function DashTable({ heads, empty, children }) {
  if (!children.length) return <div className="dash-empty">{empty}</div>
  return (
    <div className="table-box">
      <table className="dash-table">
        <thead>
          <tr>
            {heads.map(([label, cls]) => (
              <th key={label} className={cls}>
                {label}
              </th>
            ))}
          </tr>
        </thead>
        <tbody>{children}</tbody>
      </table>
    </div>
  )
}

function CustomerCells({ customer }) {
  return (
    <>
      <td className="id">
        <Link to={`/studio/customers/${customer?.id}`}>{customer?.code}</Link>
      </td>
      <td className="cut" title={customer?.name}>
        {customer?.name}
      </td>
    </>
  )
}

export function ExpiringCard({ items, total }) {
  const { t } = useTranslation()
  return (
    <DashCard title={`${t('dashboard.expiring')} (${count(total)})`} to="/studio/customers?expiring_days=7" more={t('dashboard.seeAll')} weight={1.18} min="270px">
      <DashTable heads={[[t('cust.code')], [t('common.name')], [t('cust.area')], [t('cust.expiry')]]} empty={t('dashboard.noExpiring')}>
        {items.map((s) => {
          const days = dayjs(s.expiry_at).startOf('day').diff(dayjs().startOf('day'), 'day')
          return (
            <tr key={s.id}>
              <CustomerCells customer={s.customer} />
              <td className="cut" title={s.area}>
                {s.area ?? '—'}
              </td>
              <td className={days <= 3 ? 'late' : 'soon'}>{dayjs(s.expiry_at).format('DD-MM-YYYY')}</td>
            </tr>
          )
        })}
      </DashTable>
    </DashCard>
  )
}

export function PaymentsCard({ items }) {
  const { t } = useTranslation()
  return (
    <DashCard title={t('dashboard.recentPayments')} to="/studio/billing/payments" more={t('dashboard.seeAll')} weight={1.12} min="270px">
      <DashTable heads={[[t('audit.time')], [t('dashboard.customer')], [t('bill.amount'), 'num'], [t('bill.method')]]} empty={t('dashboard.noPayments')}>
        {items.map((p) => {
          const at = dayjs(p.paid_at)
          return (
            <tr key={p.id}>
              <td title={at.format('DD-MM-YYYY hh:mm A')}>{at.format(at.isSame(dayjs(), 'day') ? 'hh:mm A' : 'DD-MM-YYYY')}</td>
              <td className="id" title={p.customer?.name}>
                <Link to={`/studio/customers/${p.customer?.id}`}>{p.customer?.code}</Link>
              </td>
              <td className="num">
                <b>{money(p.amount)}</b>
              </td>
              <td title={p.collector ?? undefined}>
                <span className={`chip c-${METHOD_TAGS[p.method] ?? 'blue'}`}>{t(`bill.methods.${p.method}`, p.method)}</span>
              </td>
            </tr>
          )
        })}
      </DashTable>
    </DashCard>
  )
}

export function AreasCard({ areas, to }) {
  const { t } = useTranslation()
  // রাউটার যোগ না হওয়া পর্যন্ত অনলাইনের বদলে চালু কতজন
  const live = areas.items.some((a) => a.linked > 0)
  return (
    <DashCard title={t('dashboard.areaHealth')} to={to} weight={0.95} min="250px">
      <DashTable heads={[[t('cust.area'), 'cut'], [t('dashboard.customer'), 'num'], [t(live ? 'dashboard.online' : 'status.active'), 'num']]} empty={t('dashboard.noAreas')}>
        {areas.items.map((a) => {
          const [part, of] = live ? [a.online, a.linked] : [a.active, a.total]
          return (
            <tr key={a.area_id ?? 'none'}>
              <td className="cut" title={a.name}>
                {a.name ?? t('dashboard.noArea')}
              </td>
              <td className="num">{count(a.total)}</td>
              <td className="num good">{of ? `${count(part)} (${percent(part, of)}%)` : '—'}</td>
            </tr>
          )
        })}
      </DashTable>
    </DashCard>
  )
}

export function ResellersCard({ resellers }) {
  const { t } = useTranslation()
  const { month } = resellers
  const rows = [
    { key: 'resellers', value: count(resellers.count), color: 'blue', icon: <UserSwitchOutlined /> },
    { key: 'resellerCustomers', value: count(resellers.customers), color: 'purple', icon: <TeamOutlined /> },
    month && { key: 'resellerBilled', value: taka(month.billed), color: 'blue', icon: <FileTextOutlined /> },
    month && { key: 'collected', value: taka(month.paid), color: 'green', icon: <CheckOutlined /> },
    month && { key: 'remaining', value: taka(Math.max(0, month.billed - month.paid)), color: 'red', icon: <ExclamationOutlined /> },
    resellers.low_balance > 0 && { key: 'lowBalance', value: resellers.low_balance, color: 'orange', icon: <WalletOutlined /> },
  ].filter(Boolean)
  return (
    <DashCard title={t('dashboard.resellerSummary')} to="/studio/resellers" weight={0.9} min="230px">
      {rows.map((r) => (
        <div key={r.key} className="sys-row">
          <Ring color={r.color} icon={r.icon} />
          {t(`dashboard.${r.key}`)}
          <b>{r.value}</b>
        </div>
      ))}
    </DashCard>
  )
}
