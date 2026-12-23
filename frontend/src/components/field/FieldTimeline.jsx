import { Timeline, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import DateText from '@/components/DateText'

function text(e, t, labels) {
  switch (e.type) {
    case 'created':
      return t('field.ev.created')
    case 'assigned':
      return e.new ? t('ticket.ev.assigned', { name: e.new }) : t('ticket.ev.unassigned')
    case 'scheduled':
      return e.new ? t('field.ev.scheduled', { at: e.new }) : t('field.ev.unscheduled')
    case 'checkin':
      if (e.new === 'no_gps') return t('field.ev.checkinNoGps')
      return /^\d+$/.test(e.new) ? t('field.ev.checkinAt', { n: e.new }) : t('field.ev.checkin')
    case 'photo':
      return t('field.ev.photo', { n: e.new })
    case 'status':
      return t('field.ev.status', { to: t(`field.${labels}.${e.new}`, e.new ?? '') })
    default:
      return t(`field.ev.${e.type}`, e.type) + (e.type === 'surveyed' ? `: ${t(e.new === 'yes' ? 'field.feasibleYes' : 'field.feasibleNo')}` : '')
  }
}

const COLORS = { failed: 'red', completed: 'green', rejected: 'red', cancelled: 'gray' }

// আবেদন ও কাজের ইতিহাস, পুরোনো আগে। labels = অবস্থার নামের তালিকা: 'st' (কাজ) বা 'req' (আবেদন)
export default function FieldTimeline({ items = [], labels = 'st' }) {
  const { t } = useTranslation()
  return (
    <Timeline
      style={{ marginTop: 8 }}
      items={items.map((e) => ({
        key: e.id,
        color: COLORS[e.type] ?? COLORS[e.new] ?? 'blue',
        content: (
          <>
            <div>{text(e, t, labels)}</div>
            {e.note && <div style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere' }}>{e.note}</div>}
            <Typography.Text type="secondary" style={{ fontSize: 12 }}>
              {e.by ?? t('ticket.system')} · <DateText value={e.at} />
            </Typography.Text>
          </>
        ),
      }))}
    />
  )
}
