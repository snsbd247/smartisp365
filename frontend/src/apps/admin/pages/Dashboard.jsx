import { Alert, Card, Col, List, Row, Statistic, Tag, Typography } from 'antd'
import {
  TeamOutlined,
  WifiOutlined,
  DollarOutlined,
  RiseOutlined,
  WarningOutlined,
  CustomerServiceOutlined,
} from '@ant-design/icons'
import { useTranslation } from 'react-i18next'

// ফেজ ১: শুধু লেআউট। আসল ডাটা backend API যুক্ত হলে আসবে।
export default function Dashboard() {
  const { t } = useTranslation()

  const kpis = [
    { key: 'totalCustomers', icon: <TeamOutlined />, value: '—' },
    { key: 'onlineNow', icon: <WifiOutlined />, value: '—' },
    { key: 'todayCollection', icon: <DollarOutlined />, value: '—', prefix: '৳' },
    { key: 'monthRevenue', icon: <RiseOutlined />, value: '—', prefix: '৳' },
    { key: 'totalDue', icon: <WarningOutlined />, value: '—', prefix: '৳' },
    { key: 'openTickets', icon: <CustomerServiceOutlined />, value: '—' },
  ]

  const systemStatus = [
    { key: 'lastBackup', status: '—' },
    { key: 'logIngestion', status: '—' },
  ]

  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('menu.dashboard')}
      </Typography.Title>
      <Alert type="info" showIcon title={t('dashboard.noData')} style={{ marginBottom: 16 }} />

      <Row gutter={[16, 16]}>
        {kpis.map((k) => (
          <Col key={k.key} xs={24} sm={12} lg={8} xxl={4}>
            <Card>
              <Statistic
                title={t(`dashboard.${k.key}`)}
                value={k.value}
                prefix={
                  <>
                    {k.icon} {k.prefix}
                  </>
                }
              />
            </Card>
          </Col>
        ))}
      </Row>

      <Row gutter={[16, 16]} style={{ marginTop: 16 }}>
        <Col xs={24} lg={16}>
          <Card title={t('dashboard.alerts')} style={{ minHeight: 240 }} />
        </Col>
        <Col xs={24} lg={8}>
          <Card title={t('dashboard.systemStatus')} style={{ minHeight: 240 }}>
            <List
              dataSource={systemStatus}
              renderItem={(item) => (
                <List.Item extra={<Tag>{item.status}</Tag>}>{t(`dashboard.${item.key}`)}</List.Item>
              )}
            />
          </Card>
        </Col>
      </Row>
    </>
  )
}
