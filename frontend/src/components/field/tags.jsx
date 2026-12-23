import { Tag, Tooltip, Typography } from 'antd'
import { ClockCircleOutlined, FireOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import DateText from '@/components/DateText'
import { WORK_COLORS } from './constants'

const REQUEST_COLORS = { new: 'gold', survey: 'purple', approved: 'blue', installing: 'processing', completed: 'success', rejected: 'error' }

export function WorkTypeTag({ type }) {
  const { t } = useTranslation()
  return <Tag color={WORK_COLORS[type]}>{t(`field.types.${type}`)}</Tag>
}

export function UrgentTag({ order }) {
  const { t } = useTranslation()
  if (!order.is_urgent) return null
  return (
    <Tag color="red" icon={<FireOutlined />}>
      {t('field.urgent')}
    </Tag>
  )
}

export function RequestStatusTag({ request }) {
  const { t } = useTranslation()
  return (
    <>
      <Tag color={REQUEST_COLORS[request.status]}>{t(`field.req.${request.status}`)}</Tag>
      {request.survey && request.status === 'survey' && (
        <Tag color={request.survey.feasible ? 'success' : 'error'}>{t(request.survey.feasible ? 'field.feasibleYes' : 'field.feasibleNo')}</Tag>
      )}
    </>
  )
}

// কখন যাওয়ার কথা; সময় পার হলে লাল
export function ScheduleText({ order }) {
  const { t } = useTranslation()
  if (!order.scheduled_at) return <Typography.Text type="secondary">{t('field.noTime')}</Typography.Text>
  return (
    <Typography.Text type={order.overdue ? 'danger' : undefined}>
      <ClockCircleOutlined /> <DateText value={order.scheduled_at} />
    </Typography.Text>
  )
}

// GPS ছাড়া, দূর থেকে check-in, OTP ছাড়া শেষ — অফিসের চোখে পড়ার জন্য
export function OrderFlags({ order }) {
  const { t } = useTranslation()
  return (
    <>
      {order.no_gps && <Tag>{t('field.noGps')}</Tag>}
      {order.far && (
        <Tooltip title={t('field.farHelp')}>
          <Tag color="orange">{t('field.farN', { n: order.checkin_distance })}</Tag>
        </Tooltip>
      )}
      {order.failed_visits > 0 && <Tag color="orange">{t('field.failedN', { n: order.failed_visits })}</Tag>}
      {order.otp === 'verified' && <Tag color="success">{t('field.otpOk')}</Tag>}
      {order.otp === 'skipped' && <Tag>{t('field.otpSkipped')}</Tag>}
    </>
  )
}
