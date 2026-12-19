import { useState } from 'react'
import { App, Button, Card, Col, Descriptions, Form, Input, Modal, QRCode, Row, Space, Tag, Typography } from 'antd'
import { SafetyCertificateOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, formErrors } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import ChangePasswordForm from '@/components/ChangePasswordForm'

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

function TwoFactorCard() {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const { user, refresh } = useAuth()
  const [setup, setSetup] = useState(null) // { secret, otpauth_url }
  const [busy, setBusy] = useState(false)
  const [disableOpen, setDisableOpen] = useState(false)
  const [codeForm] = Form.useForm()
  const [pwForm] = Form.useForm()

  async function call(fn, form) {
    setBusy(true)
    try {
      await fn()
    } catch (e) {
      if (form) form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  const start = () => call(async () => setSetup((await api.post('/studio/auth/two-factor/setup')).data.data))

  const confirm = ({ code }) =>
    call(async () => {
      const res = await api.post('/studio/auth/two-factor/confirm', { code })
      message.success(res.data.message)
      setSetup(null)
      codeForm.resetFields()
      await refresh()
    }, codeForm)

  const disable = ({ password }) =>
    call(async () => {
      const res = await api.delete('/studio/auth/two-factor', { data: { password } })
      message.success(res.data.message)
      setDisableOpen(false)
      pwForm.resetFields()
      await refresh()
    }, pwForm)

  return (
    <Card
      title={
        <Space>
          <SafetyCertificateOutlined /> {t('profile.twoFactor')}
        </Space>
      }
      extra={user.two_factor_enabled ? <Tag color="success">{t('profile.on')}</Tag> : <Tag>{t('profile.off')}</Tag>}
    >
      {user.two_factor_enabled ? (
        <>
          <Typography.Paragraph>{t('profile.twoFactorOnText')}</Typography.Paragraph>
          <Button danger onClick={() => setDisableOpen(true)}>
            {t('profile.twoFactorDisable')}
          </Button>
        </>
      ) : setup ? (
        <Space orientation="vertical" size="middle" style={{ width: '100%' }}>
          <Typography.Text>{t('profile.twoFactorScan')}</Typography.Text>
          <QRCode value={setup.otpauth_url} size={180} />
          <Typography.Text type="secondary">
            {t('profile.twoFactorManual')} <Typography.Text code copyable>{setup.secret}</Typography.Text>
          </Typography.Text>
          <Form form={codeForm} layout="inline" onFinish={confirm}>
            <Form.Item name="code" rules={[{ required: true, pattern: /^\d{6}$/, message: t('login.codeSixDigits') }]}>
              <Input placeholder="123456" maxLength={6} inputMode="numeric" style={{ width: 140 }} />
            </Form.Item>
            <Button type="primary" htmlType="submit" loading={busy}>
              {t('profile.twoFactorConfirm')}
            </Button>
          </Form>
        </Space>
      ) : (
        <>
          <Typography.Paragraph>{t('profile.twoFactorOffText')}</Typography.Paragraph>
          <Button type="primary" onClick={start} loading={busy}>
            {t('profile.twoFactorEnable')}
          </Button>
        </>
      )}

      <Modal
        open={disableOpen}
        title={t('profile.twoFactorDisable')}
        okText={t('profile.twoFactorDisable')}
        okButtonProps={{ danger: true, loading: busy }}
        onOk={() => pwForm.submit()}
        onCancel={() => setDisableOpen(false)}
        destroyOnHidden
      >
        <Form form={pwForm} layout="vertical" onFinish={disable} requiredMark={false}>
          <Form.Item name="password" label={t('login.password')} rules={[{ required: true, message: t('login.required') }]}>
            <Input.Password autoFocus />
          </Form.Item>
        </Form>
      </Modal>
    </Card>
  )
}
