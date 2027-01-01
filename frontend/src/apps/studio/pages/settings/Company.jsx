import { useState } from 'react'
import { App, Button, Card, Col, Empty, Form, Input, Result, Row, Skeleton, Space, Typography, Upload } from 'antd'
import { DeleteOutlined, UploadOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import PageHeader from '@/components/PageHeader'
import { COMPANY_KEY, logoUrl } from '@/hooks/useCompany'
import { term } from '@/utils/bangla'

const KEY = ['studio', 'company']
const ENDPOINT = '/studio/settings/company'

// সেটিংস → কোম্পানি: নাম, যোগাযোগ, লাইসেন্স ও লোগো (ওয়েবসাইট ও লগিন পেজে দেখায়)
export default function Company() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data, error, isLoading } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get(ENDPOINT)).data.data })

  if (isLoading) return <Skeleton active />
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />

  const editable = can('settings.manage')
  return (
    <>
      <PageHeader title={t('menu.company')} />
      <Row gutter={[16, 16]}>
        <Col xs={24} lg={16}>
          <CompanyForm data={data} editable={editable} />
        </Col>
        <Col xs={24} lg={8}>
          <LogoCard version={data.logo_version} editable={editable} />
        </Col>
      </Row>
    </>
  )
}

// সংরক্ষণের পর Studio ও পাবলিক দুই cache ই আপডেট
function useSaved() {
  const queryClient = useQueryClient()
  return (res) => {
    queryClient.setQueryData(KEY, res.data.data)
    queryClient.invalidateQueries({ queryKey: COMPANY_KEY })
  }
}

function CompanyForm({ data, editable }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const onSaved = useSaved()

  async function onFinish(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.put(ENDPOINT, values)
      onSaved(res)
      message.success(res.data.message)
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  const field = (name, { span = 12, rules, extra, input = <Input /> } = {}) => (
    <Col xs={24} md={span}>
      <Form.Item name={name} label={t(`company.${name}`)} rules={rules} extra={extra}>
        {input}
      </Form.Item>
    </Col>
  )

  return (
    <Card>
      <Form form={form} layout="vertical" initialValues={data} onFinish={onFinish} disabled={!editable}>
        <Row gutter={16}>
          {field('name', { rules: [{ required: true, whitespace: true, message: t('login.required') }] })}
          {field('tagline')}
          {field('hotline')}
          {field('phone')}
          {field('email')}
          {field('website_url', { input: <Input placeholder="https://" /> })}
          {field('facebook_url', { input: <Input placeholder="https://facebook.com/…" /> })}
          {field('whatsapp', { input: <Input placeholder={term('01XXXXXXXXX')} /> })}
          {field('btrc_license')}
          {field('bin')}
          {field('address', { span: 24, input: <Input.TextArea rows={2} /> })}
          {field('print_footer', { span: 24, extra: t('company.print_footer_help'), input: <Input.TextArea rows={3} maxLength={500} /> })}
          {field('form_terms', { span: 24, extra: t('company.form_terms_help'), input: <Input.TextArea rows={6} maxLength={5000} /> })}
        </Row>
        {editable && (
          <Button type="primary" htmlType="submit" loading={saving}>
            {t('common.save')}
          </Button>
        )}
      </Form>
    </Card>
  )
}

function LogoCard({ version, editable }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const [busy, setBusy] = useState(false)
  const onSaved = useSaved()

  async function run(request) {
    setBusy(true)
    try {
      const res = await request()
      onSaved(res)
      message.success(res.data.message)
    } catch (e) {
      message.error(apiErrorMessage(e))
    } finally {
      setBusy(false)
    }
  }

  function upload(file) {
    const body = new FormData()
    body.append('logo', file)
    run(() => api.post(`${ENDPOINT}/logo`, body))
    return false // antd নিজে আপলোড করবে না
  }

  return (
    <Card title={t('company.logo')}>
      <div style={{ display: 'grid', placeItems: 'center', minHeight: 140, background: '#f5f7fa', borderRadius: 6, marginBottom: 12 }}>
        {version ? (
          <img src={logoUrl(version)} alt={t('company.logo')} style={{ maxHeight: 120, maxWidth: '90%' }} />
        ) : (
          <Empty image={Empty.PRESENTED_IMAGE_SIMPLE} description={t('company.noLogo')} />
        )}
      </div>
      <Typography.Paragraph type="secondary">{t('company.logoHelp')}</Typography.Paragraph>
      {editable && (
        <Space>
          <Upload accept=".png,.jpg,.jpeg,.webp" showUploadList={false} beforeUpload={upload}>
            <Button icon={<UploadOutlined />} loading={busy}>
              {t('company.upload')}
            </Button>
          </Upload>
          {version && (
            <Button danger icon={<DeleteOutlined />} disabled={busy} onClick={() => run(() => api.delete(`${ENDPOINT}/logo`))}>
              {t('common.delete')}
            </Button>
          )}
        </Space>
      )}
    </Card>
  )
}
