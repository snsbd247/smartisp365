import { Col, Form, Input, InputNumber, Row, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { useDeviceCommands } from '@/hooks/useDeviceCommands'
import { ACTIONS, MAX_CHARS, MAX_LINES, toLines } from './cli'

// OLT এর কমান্ড লাইন (Telnet): লগিন আর ঐচ্ছিক নিজের কমান্ড
export default function CliFields({ device }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const brand = Form.useWatch('profile', form)
  const { data: meta } = useDeviceCommands()
  const templates = meta?.templates?.[brand]
  const lineRules = [
    {
      validator: (_, value) => {
        const lines = toLines(value)
        if (lines.length > MAX_LINES) return Promise.reject(new Error(t('olt.cmd.maxLines', { n: MAX_LINES })))
        if (lines.some((line) => line.length > MAX_CHARS)) return Promise.reject(new Error(t('olt.cmd.maxChars', { n: MAX_CHARS })))
        return Promise.resolve()
      },
    },
  ]
  return (
    <>
      <Typography.Title level={5}>{t('olt.cmd.section')}</Typography.Title>
      <Typography.Paragraph type="secondary">{t('olt.cmd.intro')}</Typography.Paragraph>
      <Row gutter={12}>
        <Col xs={24} sm={12}>
          <Form.Item name={['cli', 'host']} label={t('olt.cmd.host')} extra={t('olt.cmd.hostHelp')}>
            <Input maxLength={100} placeholder={form.getFieldValue('host') || '10.0.1.1'} autoComplete="off" />
          </Form.Item>
        </Col>
        <Col xs={12} sm={6}>
          <Form.Item name={['cli', 'port']} label={t('olt.cmd.port')}>
            <InputNumber min={1} max={65535} precision={0} placeholder="23" style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col xs={12} sm={6}>
          <Form.Item name={['cli', 'user']} label={t('olt.cmd.user')}>
            <Input maxLength={40} autoComplete="off" />
          </Form.Item>
        </Col>
      </Row>
      <Row gutter={12}>
        <Col xs={24} sm={12}>
          <Form.Item name={['cli', 'password']} label={t('olt.cmd.password')} extra={device.cli?.has_password ? t('olt.cmd.newPassword') : undefined}>
            <Input.Password maxLength={100} autoComplete="new-password" placeholder={device.cli?.has_password ? t('olt.cmd.newPassword') : undefined} />
          </Form.Item>
        </Col>
        <Col xs={24} sm={12}>
          <Form.Item name={['cli', 'enable']} label={t('olt.cmd.enable')} extra={device.cli?.has_enable ? t('olt.cmd.newPassword') : t('olt.cmd.enableHelp')}>
            <Input.Password maxLength={100} autoComplete="new-password" placeholder={device.cli?.has_enable ? t('olt.cmd.newPassword') : undefined} />
          </Form.Item>
        </Col>
      </Row>
      <Typography.Paragraph type="secondary">{t('olt.cmd.ownHelp')}</Typography.Paragraph>
      {ACTIONS.map((action) => (
        <Form.Item key={action} name={['cli_commands', action]} label={t(`olt.cmd.own.${action}`)} rules={lineRules}>
          <Input.TextArea rows={4} style={{ fontSize: 12 }} placeholder={templates?.[action]?.join('\n')} />
        </Form.Item>
      ))}
    </>
  )
}
