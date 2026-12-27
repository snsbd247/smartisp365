import { useState } from 'react'
import { Alert, Button, Empty, Segmented, Skeleton } from 'antd'
import { ArrowDownOutlined, ArrowUpOutlined, BarChartOutlined, ClockCircleOutlined, LineChartOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import LineChart from '@/components/LineChart'
import Section from '@/components/Section'
import ListTable from '@/components/table/ListTable'
import Tiles from '@/components/Tiles'
import { useServiceNetwork } from '@/hooks/useServiceNetwork'
import { formatBytes } from '@/utils/formatBytes'
import { DOWN, traffic, UP } from '@/utils/network'
import LiveDrawer from '../../network/LiveGraph'
import { term } from '@/utils/bangla'

const GB = 1024 ** 3
const sum = (days, key) => days.reduce((n, d) => n + (d[key] ?? 0), 0)

// গত ৭ দিনের ব্যবহারের বার (সারাংশে)
export function WeekUsage({ service }) {
  const { t, i18n } = useTranslation()
  const { data } = useServiceNetwork(service)
  const days = (data?.usage ?? []).slice(-7).map((d) => ({ ...d, total: d.up + d.down }))
  const total = sum(days, 'total')
  const top = Math.max(...days.map((d) => d.total), 0)
  const day = (date) => new Date(`${date}T00:00:00`).toLocaleDateString(i18n.language === 'bn' ? 'bn-BD' : 'en-GB', { day: 'numeric', month: 'short' })
  return (
    <Section icon={<BarChartOutlined />} title={t('cust.usageTitle')} note={`(${t('cust.last7')})`} extra={total > 0 && <span className="cd-total">{t('cust.totalUsage')}: <b>{formatBytes(total)}</b></span>}>
      {total > 0 ? (
        <div className="cd-bars">
          {days.map((d) => (
            <div key={d.date} title={traffic(d.up, d.down)}>
              <div>
                <b>{d.total >= GB ? `${(d.total / GB).toFixed(1)} ${term('GB')}` : formatBytes(d.total)}</b>
                <i style={{ height: `${(d.total / top) * 100}%` }} />
              </div>
              <span>{day(d.date)}</span>
            </div>
          ))}
        </div>
      ) : (
        <div className="cd-none">{t(!service?.router_id ? 'cust.noRouter' : 'net.noUsage')}</div>
      )}
    </Section>
  )
}

// ব্যবহার ট্যাব: ৩০ দিনের মোট, গ্রাফ, দিনের তালিকা ও লাইভ গতি
export default function UsageTab({ services }) {
  const { t } = useTranslation()
  const linked = services.filter((s) => s.router_id)
  const [id, setId] = useState(linked[0]?.id)
  const [live, setLive] = useState(false)
  const service = linked.find((s) => s.id === id)
  const { data } = useServiceNetwork(service)
  if (!service) return <Alert type="info" showIcon title={t(services.length ? 'net.noRouterOnService' : 'cust.noConnection')} />
  const name = service.username || service.ip_address || service.package
  const usage = data?.usage ?? []
  const [up, down] = [sum(usage, 'up'), sum(usage, 'down')]
  return (
    <>
      <div className="list-bar">
        {linked.length > 1 && <Segmented value={id} onChange={setId} options={linked.map((s) => ({ value: s.id, label: s.username || s.ip_address || s.package }))} />}
        <div className="list-tools">
          <Button type="primary" icon={<LineChartOutlined />} onClick={() => setLive(true)}>
            {t('net.live')}
          </Button>
        </div>
      </div>
      {!data ? (
        <Skeleton active />
      ) : (
        <>
          <Tiles
            items={[
              { label: t('net.download'), value: formatBytes(down), hint: t('cust.last30'), icon: ArrowDownOutlined, color: 'green' },
              { label: t('net.upload'), value: formatBytes(up), hint: t('cust.last30'), icon: ArrowUpOutlined, color: 'blue' },
              { label: t('cust.totalUsage'), value: formatBytes(up + down), hint: t('cust.last30'), icon: BarChartOutlined, color: 'purple' },
              { label: t('net.thisSession'), value: data.session ? formatBytes(data.session.bytes_up + data.session.bytes_down) : '—', hint: t(data.is_online ? 'net.online' : 'net.offline'), icon: ClockCircleOutlined, color: 'orange' },
            ]}
          />
          <Section icon={<LineChartOutlined />} title={t('net.usageGraph')}>
            {up + down > 0 ? (
              <LineChart
                points={usage.map((d) => ({ label: dayjs(d.date).format('DD-MM'), up: d.up, down: d.down }))}
                format={formatBytes}
                series={[
                  { key: 'down', name: t('net.download'), color: DOWN },
                  { key: 'up', name: t('net.upload'), color: UP },
                ]}
              />
            ) : (
              <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('net.noUsage')} />
            )}
          </Section>
          <div style={{ height: 14 }} />
          <ListTable
            name="customer-usage"
            title={`${t('cust.usageTitle')} — ${name}`}
            rowKey="date"
            size="small"
            dataSource={[...usage].reverse().filter((d) => d.up + d.down > 0)}
            columns={[
              { title: t('bill.date'), dataIndex: 'date', render: (v) => dayjs(v).format('DD-MM-YYYY') },
              { title: t('net.download'), dataIndex: 'down', align: 'right', render: formatBytes },
              { title: t('net.upload'), dataIndex: 'up', align: 'right', render: formatBytes },
              { title: t('cust.totalUsage'), key: 'total', align: 'right', render: (_, d) => <strong>{formatBytes(d.up + d.down)}</strong> },
            ]}
          />
        </>
      )}
      {live && <LiveDrawer title={`${t('net.live')} — ${name}`} url={`/studio/services/${service.id}/live`} toPoint={(d) => ({ up: d.up, down: d.down, online: d.online })} onClose={() => setLive(false)} />}
    </>
  )
}
