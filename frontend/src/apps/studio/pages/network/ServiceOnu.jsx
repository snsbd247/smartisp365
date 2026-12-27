import { Card, Collapse, Descriptions, Space, Typography } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import OnuHistory from '@/components/OnuHistory'
import OnuLive from '@/components/OnuLive'
import OnuSignal, { OnuStatus } from '@/components/OnuSignal'
import { dbm, meters, onuName } from '@/utils/onu'
import { term } from '@/utils/bangla'

// প্রোফাইল → কানেকশন কার্ডের ভেতরে: কাস্টমারের ONU, সিগন্যাল ও গ্রাফ। ONU জোড়া না থাকলে কিছু দেখায় না।
export default function ServiceOnu({ service }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const url = `/studio/services/${service.id}/onu`
  const { data } = useQuery({ queryKey: ['studio', 'service-onu', service.id], queryFn: async () => (await api.get(url)).data.data, enabled: can('customers.view'), refetchInterval: 60_000 })
  return data?.onus.map((o) => (
    <Card
      key={o.id}
      size="small"
      style={{ marginTop: 12 }}
      title={
        <Space wrap>
          {term('ONU')}
          <Typography.Text type="secondary">{onuName(o)}</Typography.Text>
          <OnuStatus status={o.status} />
        </Space>
      }
    >
      <Descriptions
        size="small"
        column={{ xs: 1, md: 2, xl: 3 }}
        items={[
          [t('olt.rx'), <OnuSignal key="r" onu={o} strong />],
          [t('olt.oltRx'), dbm(o.olt_rx_power)],
          [t('olt.distance'), meters(o.distance_m)],
          [term('OLT'), `${o.device ?? ''} ${o.port}${o.onu_no !== null ? `:${o.onu_no}` : ''}`],
          [t('olt.since'), <DateText key="s" value={o.status_since} />],
          [t('olt.readAt'), <DateText key="a" value={o.signal_at} />],
        ].map(([label, children]) => ({ key: label, label, children: children || '—' }))}
      />
      <div style={{ margin: '4px 0 12px' }}>
        <OnuLive url={`${url}/${o.id}/live`} />
      </div>
      <Collapse size="small" items={[{ key: 'h', label: t('olt.history7'), children: <OnuHistory history={o.history} /> }]} />
    </Card>
  ))
}
