import dayjs from 'dayjs'
import { Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import LineChart from '@/components/LineChart'
import { dbm } from '@/utils/onu'

// সিগন্যালের গ্রাফ; ONU বন্ধ থাকলে লাইন সেখানে ভাঙে
export default function OnuHistory({ history }) {
  const { t } = useTranslation()
  if (!history?.some((h) => h.rx !== null)) return <Typography.Text type="secondary">{t('olt.noHistory')}</Typography.Text>
  const series = [{ key: 'rx', name: t('olt.rx'), color: '#1565C0' }]
  if (history.some((h) => h.olt_rx !== null)) series.push({ key: 'olt_rx', name: t('olt.oltRx'), color: '#6A1B9A' })
  return <LineChart zero={false} points={history.map((h) => ({ ...h, label: `${dayjs(h.at).format('DD-MM hh:mm A')}${h.status === 'online' ? '' : ` · ${t(`olt.status.${h.status}`)}`}` }))} series={series} format={dbm} ariaLabel={t('olt.history')} />
}
