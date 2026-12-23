import { useEffect, useState } from 'react'
import { Alert, Drawer, Space, Statistic, Typography } from 'antd'
import dayjs from 'dayjs'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import LineChart from '@/components/LineChart'
import { bps, DOWN, UP } from '@/utils/network'

const EVERY = 2500
const KEEP = 60

// লাইভ গতির গ্রাফ: খোলা থাকা পর্যন্ত ২.৫ সেকেন্ড পরপর এক বিন্দু।
// toPoint(data) → { up, down, online? }; কাস্টমারের দিক থেকে (down = ডাউনলোড)
export function LiveGraph({ url, params, toPoint, names }) {
  const { t } = useTranslation()
  const [points, setPoints] = useState([])
  const [error, setError] = useState(null)
  const key = JSON.stringify(params ?? {})

  useEffect(() => {
    let timer
    let alive = true
    async function tick() {
      try {
        const data = (await api.get(url, { params: JSON.parse(key) })).data.data
        if (!alive) return
        setError(null)
        setPoints((list) => [...list, { label: dayjs(data.at).format('HH:mm:ss'), ...toPoint(data) }].slice(-KEEP))
      } catch (e) {
        if (!alive) return
        setError(e)
      }
      timer = setTimeout(tick, document.hidden ? EVERY * 4 : EVERY)
    }
    setPoints([]) // eslint-disable-line react-hooks/set-state-in-effect
    tick()
    return () => {
      alive = false
      clearTimeout(timer)
    }
  }, [url, key]) // eslint-disable-line react-hooks/exhaustive-deps

  const last = points.at(-1)
  return (
    <>
      {error && <Alert type="warning" showIcon style={{ marginBottom: 12 }} title={apiErrorMessage(error)} />}
      {last?.online === false && <Alert type="info" showIcon style={{ marginBottom: 12 }} title={t('net.notOnlineNow')} />}
      <Space size={32} style={{ marginBottom: 12 }}>
        <Statistic title={names?.down ?? t('net.download')} value={last ? bps(last.down) : '—'} styles={{ content: { color: DOWN } }} />
        <Statistic title={names?.up ?? t('net.upload')} value={last ? bps(last.up) : '—'} styles={{ content: { color: UP } }} />
      </Space>
      {points.length > 0 ? (
        <LineChart
          points={points}
          format={bps}
          ariaLabel={t('net.live')}
          series={[
            { key: 'down', name: names?.down ?? t('net.download'), color: DOWN },
            { key: 'up', name: names?.up ?? t('net.upload'), color: UP },
          ]}
        />
      ) : (
        !error && <Typography.Text type="secondary">{t('net.connecting')}</Typography.Text>
      )}
    </>
  )
}

export default function LiveDrawer({ title, onClose, ...graph }) {
  return (
    <Drawer open title={title} size={640} onClose={onClose}>
      <LiveGraph {...graph} />
    </Drawer>
  )
}
