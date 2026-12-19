import { Button, Empty, Typography } from 'antd'
import { CloseCircleFilled, WarningFilled } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import DateText from '@/components/DateText'
import { useAcknowledge } from '@/hooks/useAlerts'

// চলমান অ্যালার্টের ছোট তালিকা: হেডারের বেল ও ড্যাশবোর্ড
export default function AlertList({ items }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const acknowledge = useAcknowledge()

  if (!items?.length) return <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('alerts.none')} />

  return items.map((alert, index) => (
    <div key={alert.id} style={{ display: 'flex', gap: 10, padding: '10px 0', borderTop: index ? '1px solid #f0f0f0' : undefined }}>
      {alert.severity === 'critical' ? (
        <CloseCircleFilled style={{ color: '#c62828', marginTop: 4, alignSelf: 'flex-start' }} aria-label={t('alerts.severities.critical')} />
      ) : (
        <WarningFilled style={{ color: '#f9a825', marginTop: 4, alignSelf: 'flex-start' }} aria-label={t('alerts.severities.warning')} />
      )}
      <div style={{ flex: 1, minWidth: 0 }}>
        <div style={{ wordBreak: 'break-word' }}>{alert.message}</div>
        <Typography.Text type="secondary" style={{ fontSize: 12 }}>
          <DateText value={alert.opened_at} />
          {alert.acknowledged_by && ` · ${t('alerts.seenBy', { name: alert.acknowledged_by })}`}
        </Typography.Text>
      </div>
      {alert.status === 'open' && can('health.manage') && (
        <Button size="small" disabled={acknowledge.isPending} onClick={() => acknowledge.mutate(alert.id)}>
          {t('alerts.seen')}
        </Button>
      )}
    </div>
  ))
}
