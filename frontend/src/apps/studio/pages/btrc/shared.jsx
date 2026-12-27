import { Alert, Descriptions, Table, Tag } from 'antd'
import { useTranslation } from 'react-i18next'
import DateText from '@/components/DateText'
import { term } from '@/utils/bangla'

export const FORMAT = 'YYYY-MM-DD HH:mm:ss'

export const count = (n) => Number(n ?? 0).toLocaleString('en-US')

const time = (v) => (v ? <DateText value={v.replace(' ', 'T')} seconds /> : '—')

function Person({ customer: c, title }) {
  const { t } = useTranslation()
  if (!c) return null
  const items = [
    ['cust.code', c.code],
    ['common.name', c.name],
    ['cust.fatherName', c.father_name],
    ['login.mobile', c.mobile],
    ['cust.nid', c.nid],
    ['company.address', [c.address, c.area, c.zone].filter(Boolean).join(', ')],
    ['cust.connectionDate', c.connection_date && <DateText value={c.connection_date} withTime={false} />],
  ].filter(([, v]) => v)
  return <Descriptions title={title} size="small" bordered column={{ xs: 1, md: 2 }} style={{ marginBottom: 16 }} items={items.map(([key, children]) => ({ key, label: t(key), children }))} />
}

function Sessions({ rows, withCustomer }) {
  const { t } = useTranslation()
  return (
    <Table
      size="small"
      rowKey={(r) => `${r.kind}${r.service_id}${r.username}${r.started_at}${r.ip}`}
      dataSource={rows}
      pagination={rows.length > 100 ? { pageSize: 100 } : false}
      scroll={{ x: 'max-content' }}
      style={{ marginBottom: 16 }}
      columns={[
        withCustomer && { title: t('dashboard.customer'), key: 'c', render: (_, r) => (r.customer ? <><strong>{r.customer.code}</strong> {r.customer.name}</> : r.voucher ? `${t('btrc.voucher')} ${r.voucher}` : t('btrc.unknownUser')) },
        { title: t('cust.username'), dataIndex: 'username', render: (v) => v || '—' },
        { title: term('IP'), dataIndex: 'ip' },
        { title: term('MAC'), dataIndex: 'mac', render: (v) => v || '—' },
        { title: t('common.type'), key: 'k', render: (_, r) => (r.kind === 'assigned' ? t('btrc.fixedIp') : r.type.toUpperCase()) },
        { title: t('net.router'), dataIndex: 'router', render: (v) => v || '—' },
        { title: t('btrc.start'), dataIndex: 'started_at', render: time },
        { title: t('btrc.end'), dataIndex: 'ended_at', render: (v) => (v ? time(v) : <Tag color="success">{t('btrc.running')}</Tag>) },
      ].filter(Boolean)}
    />
  )
}

function Nat({ rows }) {
  const { t } = useTranslation()
  const port = (r, side) => (r.port_from && side === 'nat' ? `${r.port_from}–${r.port_to}` : r[`${side}_port`])
  return (
    <Table
      size="small"
      dataSource={rows.map((r, key) => ({ ...r, key }))}
      pagination={rows.length > 100 ? { pageSize: 100 } : false}
      scroll={{ x: 'max-content' }}
      columns={[
        { title: t('btrc.start'), dataIndex: 'started_at', render: time },
        { title: t('btrc.end'), dataIndex: 'ended_at', render: time },
        { title: t('btrc.proto'), dataIndex: 'proto', render: (v) => v || '—' },
        { title: t('btrc.privateIp'), key: 's', render: (_, r) => [r.src_ip, port(r, 'src')].filter(Boolean).join(' : ') },
        { title: term('Public IP'), key: 'n', render: (_, r) => [r.nat_ip, port(r, 'nat')].filter(Boolean).join(' : ') },
        { title: t('btrc.destination'), key: 'd', render: (_, r) => (r.dst_ip ? `${r.dst_ip} : ${r.dst_port}` : '—') },
        { title: t('net.router'), dataIndex: 'source', render: (v) => v || '—' },
      ]}
    />
  )
}

// খোঁজার ফল: পেজে, পুরোনো রেকর্ডে ও প্রিন্টে একই
export function LookupResult({ lookup }) {
  const { t } = useTranslation()
  const { result: r, params: p } = lookup
  const heading = { fontWeight: 600, margin: '0 0 8px' }
  const people = [...new Map(r.matches.filter((m) => m.customer).map((m) => [m.customer.id, m.customer])).values()]
  const isIp = lookup.kind === 'ip'
  return (
    <>
      <Descriptions
        size="small"
        column={{ xs: 1, md: 2 }}
        style={{ marginBottom: 12 }}
        items={[
          isIp
            ? { key: 'q', label: term('Public IP'), children: `${p.ip}${p.port ? ` : ${p.port}` : ''}` }
            : { key: 'q', label: t('btrc.period'), children: <>{time(p.from)} — {time(p.to)}</> },
          isIp && { key: 't', label: t('btrc.time'), children: <>{time(p.time)} (± {p.window ?? 60} {t('btrc.seconds')})</> },
          { key: 'r', label: t('btrc.reference'), children: lookup.reference_no },
          { key: 'w', label: t('btrc.reason'), children: lookup.reason },
          { key: 'u', label: t('btrc.searchedBy'), children: <>{lookup.user} · <DateText value={lookup.created_at} seconds /></> },
          isIp && { key: 'm', label: t('btrc.method'), children: t(`btrc.methods.${r.method}`) },
        ].filter(Boolean)}
      />
      {r.notes.map((n) => (
        <Alert key={n} type={n === 'limited' ? 'info' : 'warning'} showIcon title={t(`btrc.notes.${n}`)} style={{ marginBottom: 12 }} />
      ))}
      {isIp ? (
        <>
          {!r.matches.length && !r.nat.length && <Alert type="warning" showIcon title={t('btrc.nothing')} description={t('btrc.nothingHelp')} />}
          {people.map((c, i) => <Person key={c.id} customer={c} title={people.length > 1 ? `${t('dashboard.customer')} ${i + 1}` : t('dashboard.customer')} />)}
          {r.matches.length > 0 && <><div style={heading}>{t('btrc.sessions')}</div><Sessions rows={r.matches} withCustomer /></>}
        </>
      ) : (
        <>
          <Person customer={r.customer} title={t('dashboard.customer')} />
          <div style={heading}>{t('btrc.sessions')} ({r.sessions.length})</div>
          <Sessions rows={r.sessions} />
        </>
      )}
      {r.nat.length > 0 && <><div style={heading}>{t('btrc.natLog')} ({r.nat.length})</div><Nat rows={r.nat} /></>}
    </>
  )
}
