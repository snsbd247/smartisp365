import { useState } from 'react'
import { Alert, Button, Descriptions, Drawer, Segmented, Select, Skeleton, Space, Tag, Typography } from 'antd'
import { ApiOutlined, DeleteOutlined, PoweroffOutlined } from '@ant-design/icons'
import { keepPreviousData, useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import CustomerSearchSelect from '@/components/CustomerSearchSelect'
import DateText from '@/components/DateText'
import OnuHistory from '@/components/OnuHistory'
import OnuLive from '@/components/OnuLive'
import OnuSignal, { OnuStatus } from '@/components/OnuSignal'
import { useAction } from '@/hooks/useAction'
import { useDevices } from '@/hooks/useDevices'
import { dbm, meters, onuName } from '@/utils/onu'
import CustomerCell from '../../billing/CustomerCell'
import OnuCommandModal from './OnuCommandModal'
import { term } from '@/utils/bangla'

// একটা ONU: সিগন্যাল, গ্রাফ, কার ONU, রিবুট
export default function OnuDrawer({ id, manage, onClose }) {
  const { t } = useTranslation()
  const { run, confirm } = useAction()
  const [days, setDays] = useState(7)
  const [command, setCommand] = useState(null) // deregister / vlan
  const url = `/studio/network/onus/${id}`
  const { data: o, error } = useQuery({ queryKey: ['studio', 'onu', id, days], queryFn: async () => (await api.get(url, { params: { days } })).data.data, placeholderData: keepPreviousData, refetchInterval: 60_000 })
  const { data: devices } = useDevices('olt')
  const device = devices?.find((d) => d.id === o?.device_id) // কমান্ড লাইন আছে কিনা ডিভাইস থেকেই জানা যায়
  return (
    <Drawer open size={640} title={o ? `${term('ONU')} — ${onuName(o)}` : term('ONU')} onClose={onClose}>
      {error && <Alert type="warning" showIcon title={apiErrorMessage(error)} />}
      {!o && !error && <Skeleton active />}
      {o && (
        <>
          {o.removed_at && <Alert type="warning" showIcon style={{ marginBottom: 12 }} title={t('olt.removedHere')} />}
          <Descriptions
            size="small"
            column={{ xs: 1, sm: 2 }}
            items={[
              [t('common.status'), <OnuStatus key="s" status={o.status} />],
              [t('olt.since'), <DateText key="d" value={o.status_since} />],
              [t('olt.rx'), <OnuSignal key="r" onu={o} strong />],
              [t('olt.oltRx'), dbm(o.olt_rx_power)],
              [t('olt.tx'), dbm(o.tx_power)],
              [t('olt.distance'), meters(o.distance_m)],
              [t('olt.temperature'), o.temperature !== null && `${o.temperature}°C`],
              [t('olt.lastOnline'), <DateText key="l" value={o.last_online_at} />],
              [term('OLT'), o.device],
              [t('olt.port'), `${o.port}${o.onu_no !== null ? `:${o.onu_no}` : ''}`],
              [t('olt.fields.serial'), o.serial],
              [term('MAC'), o.mac],
              [t('olt.fields.name'), o.name],
              [t('olt.fields.model'), o.model],
            ].map(([label, children]) => ({ key: label, label, children: children || '—' }))}
          />
          <div style={{ margin: '16px 0' }}>
            <OnuLive url={`${url}/live`} />
          </div>

          <Space style={{ display: 'flex', justifyContent: 'space-between', marginBottom: 8 }} wrap>
            <Typography.Text strong>{t('olt.history')}</Typography.Text>
            <Segmented value={days} onChange={setDays} options={[1, 7, 30, 90].map((value) => ({ value, label: t('olt.days', { n: value }) }))} />
          </Space>
          <OnuHistory history={o.history} />

          <Typography.Title level={5} style={{ marginTop: 24 }}>
            {t('ticket.customer')}
          </Typography.Title>
          {o.customer ? (
            <Space wrap>
              <span>
                <CustomerCell customer={o.customer} />
              </span>
              <Tag>{t(`olt.source.${o.link_source}`)}</Tag>
              {manage && <Button size="small" onClick={() => confirm({ title: t('olt.unlinkConfirm'), content: t('olt.unlinkHelp'), okText: t('olt.unlink'), request: () => api.put(`${url}/link`, { customer_service_id: null }) })}>{t('olt.unlink')}</Button>}
            </Space>
          ) : (
            <Typography.Paragraph type="secondary">{t(o.link_source === 'none' ? 'olt.notAuto' : 'olt.notLinked')}</Typography.Paragraph>
          )}
          {manage && !o.customer && <LinkForm url={url} canAuto={o.link_source === 'none'} run={run} />}

          {manage && (o.can_reboot || device?.can_command) && (
            <Space wrap style={{ marginTop: 24 }}>
              {o.can_reboot && (
                <Button danger icon={<PoweroffOutlined />} onClick={() => confirm({ title: t('olt.rebootConfirm', { name: o.customer?.name ?? onuName(o) }), content: t('olt.rebootHelp'), okText: t('olt.reboot'), request: () => api.post(`${url}/reboot`) })}>
                  {t('olt.reboot')}
                </Button>
              )}
              {device?.can_command && (
                <>
                  <Button icon={<ApiOutlined />} onClick={() => setCommand('vlan')}>
                    {t('olt.cmd.actions.vlan')}
                  </Button>
                  <Button danger icon={<DeleteOutlined />} onClick={() => setCommand('deregister')}>
                    {t('olt.cmd.actions.deregister')}
                  </Button>
                </>
              )}
            </Space>
          )}
          {command && <OnuCommandModal device={device} action={command} onu={o} onClose={() => setCommand(null)} />}
        </>
      )}
    </Drawer>
  )
}

function LinkForm({ url, canAuto, run }) {
  const { t } = useTranslation()
  const [customer, setCustomer] = useState(null)
  const [service, setService] = useState()
  const services = customer?.services ?? []
  return (
    <Space.Compact style={{ width: '100%', flexWrap: 'wrap', gap: 8 }}>
      <CustomerSearchSelect
        value={customer?.id}
        style={{ flex: '1 1 260px' }}
        onChange={(_, c) => {
          setCustomer(c)
          setService(c?.services?.length === 1 ? c.services[0].id : undefined)
        }}
      />
      {services.length > 1 && <Select placeholder={t('cust.connections')} value={service} onChange={setService} style={{ flex: '1 1 160px' }} options={services.map((s) => ({ value: s.id, label: s.username || s.ip_address || s.package }))} />}
      <Button type="primary" disabled={!service} onClick={() => run(() => api.put(`${url}/link`, { customer_service_id: service }))}>
        {t('olt.link')}
      </Button>
      {canAuto && <Button onClick={() => run(() => api.put(`${url}/link`, { auto: true }))}>{t('olt.autoAgain')}</Button>}
    </Space.Compact>
  )
}
