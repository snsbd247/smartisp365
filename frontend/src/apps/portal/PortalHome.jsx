import { Alert, Button, Card, Col, Row, Statistic, Tag, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'

const statusColor = { active: 'success', suspended: 'warning', left: 'error', free: 'processing', pending: 'default' }

// পোর্টাল হোম (UI.md §৫): প্যাকেজ, মেয়াদ, বকেয়া, [এখনই পরিশোধ করুন]
export default function PortalHome() {
  const { t } = useTranslation()
  const { user } = useAuth()

  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('portal.greeting', { name: user.name })}
      </Typography.Title>
      <Card style={{ marginBottom: 16 }}>
        <Row gutter={[16, 16]} align="middle">
          <Col span={12}>
            <Statistic title={t('portal.customerId')} value={user.code} />
          </Col>
          <Col span={12} style={{ textAlign: 'right' }}>
            <Tag color={statusColor[user.status] || 'default'}>{t(`portal.status.${user.status}`, user.status)}</Tag>
          </Col>
        </Row>
      </Card>
      <Row gutter={[16, 16]}>
        <Col span={12}>
          <Card>
            <Statistic title={t('portal.package')} value="—" />
          </Card>
        </Col>
        <Col span={12}>
          <Card>
            <Statistic title={t('portal.due')} value="—" prefix="৳" />
          </Card>
        </Col>
      </Row>
      <Button type="primary" size="large" block disabled style={{ marginTop: 16, height: 52 }}>
        {t('portal.payNow')}
      </Button>
      <Alert type="info" showIcon title={t('portal.phaseNote')} style={{ marginTop: 16 }} />
    </>
  )
}
