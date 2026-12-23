import { useState } from 'react'
import { Button } from 'antd'
import { PlusOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import PageHeader from '@/components/PageHeader'
import { useDevices } from '@/hooks/useDevices'
import DeviceDrawer from './olt/DeviceDrawer'
import DeviceList from './olt/DeviceList'

// Studio → নেটওয়ার্ক → Switch: SNMP আছে এমন switch ও অন্য ডিভাইস
export default function Switches() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const manage = can('network.manage')
  const [adding, setAdding] = useState(false)
  const { data, error } = useDevices('switch')
  return (
    <>
      <PageHeader
        title={t('menu.switches')}
        extra={
          manage && (
            <Button type="primary" icon={<PlusOutlined />} onClick={() => setAdding(true)}>
              {t('olt.addSwitch')}
            </Button>
          )
        }
      />
      <DeviceList devices={data} error={error} kind="switch" manage={manage} />
      {adding && <DeviceDrawer device={{ type: 'switch' }} onClose={() => setAdding(false)} />}
    </>
  )
}
