import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Button, Card, Col, Row, Space, Statistic, Tabs } from 'antd'
import { PlusOutlined, SettingOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PageHeader from '@/components/PageHeader'
import { useDevices } from '@/hooks/useDevices'
import DeviceDrawer from './olt/DeviceDrawer'
import DeviceList from './olt/DeviceList'
import OltSettings from './olt/OltSettings'
import OnuList from './olt/OnuList'

const CARDS = [
  ['online', { state: 'online' }],
  ['offline', { state: 'offline' }],
  ['los', { state: 'los' }],
  ['dying_gasp', { state: 'dying_gasp' }],
  ['weak', { level: 'weak' }],
  ['bad', { level: 'bad' }],
]

// Studio → নেটওয়ার্ক → OLT / ONU
export default function Olt() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const manage = can('network.manage')
  const [params, setParams] = useSearchParams()
  const [open, setOpen] = useState(null) // add / settings
  const { data: devices, error } = useDevices('olt')
  const { data: sum } = useQuery({ queryKey: ['studio', 'onu-summary'], queryFn: async () => (await api.get('/studio/network/onus/summary')).data.data, refetchInterval: 60_000 })
  const go = (next) => setParams(next, { replace: true })

  return (
    <>
      <PageHeader
        title={t('menu.olt')}
        extra={
          manage && (
            <Space wrap>
              <Button icon={<SettingOutlined />} onClick={() => setOpen('settings')}>
                {t('olt.settings')}
              </Button>
              <Button type="primary" icon={<PlusOutlined />} onClick={() => setOpen('add')}>
                {t('olt.addOlt')}
              </Button>
            </Space>
          )
        }
      />
      {sum?.total > 0 && (
        <Row gutter={[12, 12]} style={{ marginBottom: 16 }}>
          {CARDS.map(([key, filter]) => (
            <Col key={key} xs={12} md={8} xl={4}>
              <Card hoverable size="small" role="button" tabIndex={0} onClick={() => go({ tab: 'onus', ...filter })} onKeyDown={(e) => e.key === 'Enter' && go({ tab: 'onus', ...filter })}>
                <Statistic title={t(`olt.sum.${key}`)} value={sum[key]} styles={{ content: { color: ['los', 'bad'].includes(key) && sum[key] ? '#C62828' : undefined } }} />
              </Card>
            </Col>
          ))}
        </Row>
      )}
      <Tabs
        activeKey={params.get('tab') === 'onus' ? 'onus' : 'devices'}
        destroyOnHidden
        onChange={(tab) => go({ tab })}
        items={[
          { key: 'devices', label: `OLT (${devices?.length ?? 0})`, children: <DeviceList devices={devices} error={error} kind="olt" manage={manage} /> },
          { key: 'onus', label: `ONU (${sum?.total ?? 0})`, children: <OnuList key={params.toString()} devices={devices} start={Object.fromEntries(params)} manage={manage} /> },
        ]}
      />
      {open === 'add' && <DeviceDrawer device={{ type: 'olt' }} onClose={() => setOpen(null)} />}
      {open === 'settings' && <OltSettings onClose={() => setOpen(null)} />}
    </>
  )
}
