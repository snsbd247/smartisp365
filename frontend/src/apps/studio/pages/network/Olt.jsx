import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Button, Space, Tabs } from 'antd'
import { CloseCircleOutlined, DisconnectOutlined, ExclamationCircleOutlined, PlusOutlined, PoweroffOutlined, SettingOutlined, WarningOutlined, WifiOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PageHeader from '@/components/PageHeader'
import { useDevices } from '@/hooks/useDevices'
import Tiles from '@/components/Tiles'
import DeviceDrawer from './olt/DeviceDrawer'
import DeviceList from './olt/DeviceList'
import OltSettings from './olt/OltSettings'
import OnuList from './olt/OnuList'
import { term } from '@/utils/bangla'

const CARDS = [
  ['online', { state: 'online' }, WifiOutlined, 'green'],
  ['offline', { state: 'offline' }, DisconnectOutlined, 'grey'],
  ['los', { state: 'los' }, CloseCircleOutlined, 'red', 'bad'],
  ['dying_gasp', { state: 'dying_gasp' }, PoweroffOutlined, 'purple'],
  ['weak', { level: 'weak' }, WarningOutlined, 'orange'],
  ['bad', { level: 'bad' }, ExclamationCircleOutlined, 'pink', 'bad'],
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
        <Tiles items={CARDS.map(([key, filter, icon, color, tone]) => ({ key, label: t(`olt.sum.${key}`), value: sum[key], icon, color, tone: sum[key] ? tone : '', onClick: () => go({ tab: 'onus', ...filter }) }))} />
      )}
      <Tabs
        activeKey={params.get('tab') === 'onus' ? 'onus' : 'devices'}
        destroyOnHidden
        onChange={(tab) => go({ tab })}
        items={[
          { key: 'devices', label: `${term('OLT')} (${devices?.length ?? 0})`, children: <DeviceList devices={devices} error={error} kind="olt" manage={manage} /> },
          { key: 'onus', label: `${term('ONU')} (${sum?.total ?? 0})`, children: <OnuList key={params.toString()} devices={devices} start={Object.fromEntries(params)} manage={manage} /> },
        ]}
      />
      {open === 'add' && <DeviceDrawer device={{ type: 'olt' }} onClose={() => setOpen(null)} />}
      {open === 'settings' && <OltSettings onClose={() => setOpen(null)} />}
    </>
  )
}
