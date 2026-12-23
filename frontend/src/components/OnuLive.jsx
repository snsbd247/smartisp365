import { useState } from 'react'
import { Alert, Button, Space } from 'antd'
import { AimOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { dbm, LEVEL_COLORS, meters } from '@/utils/onu'
import { OnuStatus } from './OnuSignal'

// বোতাম চাপলে সরাসরি OLT থেকে এই মুহূর্তের সিগন্যাল
export default function OnuLive({ url, size }) {
  const { t } = useTranslation()
  const [state, setState] = useState({})
  async function measure() {
    setState((s) => ({ ...s, busy: true, error: null }))
    try {
      setState({ data: (await api.get(url)).data.data })
    } catch (e) {
      setState({ error: apiErrorMessage(e) })
    }
  }
  const { data, error, busy } = state
  return (
    <div>
      <Button icon={<AimOutlined />} loading={busy} size={size} onClick={measure}>
        {t('olt.measure')}
      </Button>
      {error && <Alert type="warning" showIcon style={{ marginTop: 8 }} title={error} />}
      {data && (
        <Space wrap size={12} style={{ marginTop: 8, display: 'flex' }} aria-live="polite">
          <OnuStatus status={data.status} />
          <span style={{ fontSize: 22, fontWeight: 700, color: LEVEL_COLORS[data.level] }}>{dbm(data.rx_power)}</span>
          {data.level && <span>{t(`olt.level.${data.level}`)}</span>}
          <span style={{ opacity: 0.7 }}>
            {[data.olt_rx_power !== null && `${t('olt.oltRx')} ${dbm(data.olt_rx_power)}`, meters(data.distance_m), data.temperature !== null && `${data.temperature}°C`, dayjs(data.at).format('hh:mm:ss A')].filter(Boolean).join(' · ')}
          </span>
        </Space>
      )}
    </div>
  )
}
