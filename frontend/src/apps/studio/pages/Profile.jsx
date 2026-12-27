import { Card, Col, Descriptions, Row, Table, Tag, Typography } from 'antd'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import ChangePasswordForm from '@/components/ChangePasswordForm'
import DateText from '@/components/DateText'
import MyHr from '@/components/hr/MyHr'
import LoginStatusTag from '../components/LoginStatusTag'
import TwoFactorCard from '../components/TwoFactorCard'
import { term } from '@/utils/bangla'

// Studio প্রোফাইল: তথ্য, পাসওয়ার্ড পরিবর্তন, 2FA (Google Authenticator)
export default function Profile() {
  const { t } = useTranslation()
  const { user } = useAuth()

  return (
    <>
      <Typography.Title level={4} style={{ marginTop: 0 }}>
        {t('common.profile')}
      </Typography.Title>
      <Row gutter={[16, 16]}>
        <Col xs={24} lg={12}>
          <Card title={t('profile.info')}>
            <Descriptions column={1} size="small">
              <Descriptions.Item label={t('profile.name')}>{user.name}</Descriptions.Item>
              <Descriptions.Item label={t('login.mobile')}>{user.mobile || '—'}</Descriptions.Item>
              <Descriptions.Item label={t('profile.email')}>{user.email || '—'}</Descriptions.Item>
              <Descriptions.Item label={t('profile.role')}>
                {user.role_labels?.map((r) => <Tag key={r}>{r}</Tag>)}
              </Descriptions.Item>
              <Descriptions.Item label={t('profile.branch')}>{user.branch?.name || t('common.allBranches')}</Descriptions.Item>
            </Descriptions>
          </Card>
        </Col>
        <Col xs={24} lg={12}>
          <TwoFactorCard />
        </Col>
        <Col xs={24} lg={12}>
          <Card title={t('profile.changePassword')}>
            <ChangePasswordForm strong />
          </Card>
        </Col>
        <Col xs={24} lg={12}>
          <RecentLogins />
        </Col>
        <Col xs={24} lg={12}>
          <MyHr base="/studio/me/hr" quiet />
        </Col>
      </Row>
    </>
  )
}

// নিজের শেষ ১০টি লগিন চেষ্টা — অচেনা ডিভাইস/IP দেখলে পাসওয়ার্ড বদলানোর জন্য
function RecentLogins() {
  const { t } = useTranslation()
  const { data, isLoading } = useQuery({
    queryKey: ['studio', 'my-logins'],
    queryFn: async () => (await api.get('/studio/my-logins')).data.data,
  })

  return (
    <Card title={t('security.recentLogins')} styles={{ body: { padding: 0 } }}>
      <Typography.Paragraph type="secondary" style={{ padding: '12px 16px 0' }}>
        {t('security.recentLoginsHelp')}
      </Typography.Paragraph>
      <Table
        rowKey="id"
        size="small"
        loading={isLoading}
        pagination={false}
        scroll={{ x: 'max-content' }}
        dataSource={data}
        columns={[
          { title: t('audit.time'), key: 'time', render: (_, a) => <DateText value={a.created_at} /> },
          { title: t('security.result'), key: 'status', render: (_, a) => <LoginStatusTag status={a.status} /> },
          { title: t('security.device'), key: 'device', render: (_, a) => a.device || '—' },
          { title: term('IP'), key: 'ip', render: (_, a) => a.ip || '—' },
        ]}
      />
    </Card>
  )
}
