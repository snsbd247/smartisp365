import { Card, Col, Descriptions, Row, Tag, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { useAuth } from '@/auth/AuthContext'
import ChangePasswordForm from '@/components/ChangePasswordForm'
import TwoFactorCard from '../components/TwoFactorCard'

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
      </Row>
    </>
  )
}
