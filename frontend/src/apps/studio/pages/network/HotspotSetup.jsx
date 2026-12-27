import { useState } from 'react'
import { Alert, App, Button, Col, Collapse, Form, Input, Modal, Row, Space, Typography } from 'antd'
import { CopyOutlined, DownloadOutlined } from '@ant-design/icons'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { appBase } from '@/components/payment/payApi'
import { download } from '@/utils/download'

const URL_BASE = '/studio/network/routers'
// এই ঠিকানা শুধু এই কম্পিউটারের; রাউটার এখানে পৌঁছাতে পারে না
const LOCAL_ONLY = ['localhost', '127.0.0.1', '[::1]'].includes(window.location.hostname)

function saveText(name, text) {
  const href = URL.createObjectURL(new Blob([text], { type: 'text/plain' }))
  Object.assign(document.createElement('a'), { href, download: name }).click()
  setTimeout(() => URL.revokeObjectURL(href), 10000)
}

function Code({ text }) {
  return <pre style={{ margin: '8px 0', padding: 12, maxHeight: 160, overflow: 'auto', fontSize: 12, whiteSpace: 'pre-wrap', wordBreak: 'break-all', background: 'rgba(128,128,128,.1)', borderRadius: 8 }}>{text}</pre>
}

// রাউটারে Hotspot বসানো: তিনটা ঘর → Terminal এ পেস্ট করার এক লাইন; লগিন পেজ রাউটার নিজে নামায়, না পারলে ZIP
export default function HotspotSetup({ router, onClose }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [result, setResult] = useState(null)
  const [busy, setBusy] = useState(false)
  const required = [{ required: true, whitespace: true, message: t('login.required') }]

  async function make(values) {
    clearFormErrors(form)
    setBusy(true)
    try {
      setResult((await api.post(`${URL_BASE}/${router.id}/hotspot-setup`, { ...values, base: appBase() })).data.data)
      queryClient.invalidateQueries({ queryKey: ['studio', 'routers'] })
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  async function copy(text) {
    try {
      await navigator.clipboard.writeText(text)
    } catch {
      // http ঠিকানায় clipboard API থাকে না
      const area = Object.assign(document.createElement('textarea'), { value: text })
      document.body.append(area)
      area.select()
      document.execCommand('copy')
      area.remove()
    }
    message.success(t('hsetup.copied'))
  }

  const zip = () => download(`${URL_BASE}/${router.id}/login-page`, { base: appBase() }).catch((e) => message.error(apiErrorMessage(e)))

  return (
    <Modal open width={720} title={`${t('hsetup.title')} — ${router.name}`} onCancel={onClose} footer={null}>
      <Typography.Paragraph type="secondary">{t('hsetup.help')}</Typography.Paragraph>
      {LOCAL_ONLY && <Alert type="warning" showIcon style={{ marginBottom: 16 }} title={t('hsetup.localOnly')} />}
      <Form
        form={form}
        layout="vertical"
        requiredMark={false}
        onFinish={make}
        onValuesChange={() => setResult(null)}
        initialValues={router.hotspot_setup ?? { wan: 'ether1', network: '10.5.50.0/24' }}
      >
        <Row gutter={12}>
          <Col xs={24} sm={8}>
            <Form.Item name="wan" label={t('hsetup.wan')} rules={required} extra={t('hsetup.wanHelp')}>
              <Input maxLength={60} autoComplete="off" />
            </Form.Item>
          </Col>
          <Col xs={24} sm={8}>
            <Form.Item name="port" label={t('hsetup.port')} rules={required} extra={t('hsetup.portHelp')}>
              <Input maxLength={60} autoComplete="off" placeholder="ether5" />
            </Form.Item>
          </Col>
          <Col xs={24} sm={8}>
            <Form.Item name="network" label={t('hsetup.network')} rules={required} extra={t('hsetup.networkHelp')}>
              <Input maxLength={20} autoComplete="off" />
            </Form.Item>
          </Col>
        </Row>
        <Button type={result ? 'default' : 'primary'} htmlType="submit" loading={busy}>
          {t('hsetup.make')}
        </Button>
      </Form>

      {result && (
        <div style={{ marginTop: 20 }}>
          <Typography.Text strong>{t('hsetup.step1')}</Typography.Text>
          <Code text={result.command} />
          <Space wrap>
            <Button type="primary" icon={<CopyOutlined />} onClick={() => copy(result.command)}>
              {t('hsetup.copy')}
            </Button>
            <Button icon={<DownloadOutlined />} onClick={() => saveText(`hotspot-${router.id}.rsc`, result.install)}>
              {t('hsetup.file')}
            </Button>
          </Space>
          <Typography.Paragraph type="secondary" style={{ marginTop: 8 }}>
            {t('hsetup.step1Help', { minutes: result.minutes })}
          </Typography.Paragraph>
          <Alert type="success" showIcon title={t('hsetup.done')} description={t(router.link === 'pull' ? 'hsetup.donePull' : 'hsetup.doneApi')} />
        </div>
      )}

      <Collapse
        ghost
        style={{ marginTop: 12 }}
        items={[
          {
            key: 'page',
            label: t('hsetup.page'),
            children: (
              <>
                <Typography.Paragraph type="secondary">{t('hsetup.pageHelp')}</Typography.Paragraph>
                <Button icon={<DownloadOutlined />} onClick={zip}>
                  {t('hsetup.pageDownload')}
                </Button>
              </>
            ),
          },
          result && {
            key: 'remove',
            label: t('hsetup.remove'),
            children: (
              <>
                <Typography.Paragraph type="secondary">{t('hsetup.removeHelp')}</Typography.Paragraph>
                <Code text={result.remove} />
                <Button danger icon={<CopyOutlined />} onClick={() => copy(result.remove)}>
                  {t('hsetup.copyRemove')}
                </Button>
              </>
            ),
          },
        ].filter(Boolean)}
      />
    </Modal>
  )
}
