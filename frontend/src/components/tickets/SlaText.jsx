import { Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import dayjs from 'dayjs'
import { durationText, isActiveTicket } from './constants'

// কাজ বাকি থাকলে: আর কত সময় আছে বা কতক্ষণ আগে পার হয়েছে; শেষ হলে: সময়ের মধ্যে না দেরিতে
export default function SlaText({ ticket }) {
  const { t } = useTranslation()
  if (!ticket.sla_due_at) return '—'
  if (!isActiveTicket(ticket)) {
    return ticket.sla_breached ? <Typography.Text type="danger">{t('ticket.sla.late')}</Typography.Text> : <Typography.Text type="success">{t('ticket.sla.met')}</Typography.Text>
  }
  const left = dayjs(ticket.sla_due_at).diff(dayjs())
  if (left <= 0 || ticket.overdue) {
    return (
      <Typography.Text type="danger" strong style={{ whiteSpace: 'nowrap' }}>
        {t('ticket.sla.overdueBy', { time: durationText(left, t) })}
      </Typography.Text>
    )
  }
  return (
    <Typography.Text type={left < 2 * 3600_000 ? 'warning' : undefined} style={{ whiteSpace: 'nowrap' }}>
      {t('ticket.sla.left', { time: durationText(left, t) })}
    </Typography.Text>
  )
}
