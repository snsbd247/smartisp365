import { useState } from 'react'
import { App, Button, Card, Col, Form, Input, InputNumber, Radio, Result, Row, Skeleton, Switch } from 'antd'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import { withNulls } from '@/utils/form'
import { term } from '@/utils/bangla'

const URL = '/studio/btrc/settings'
const KEY = ['studio', 'btrc-settings']

export default function LogSettings() {
  const { data, error } = useQuery({ queryKey: KEY, queryFn: async () => (await api.get(URL)).data.data })
  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  return data ? <SettingsForm data={data} /> : <Card><Skeleton active /></Card>
}

function SettingsForm({ data }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { message } = App.useApp()
  const queryClient = useQueryClient()
  const [form] = Form.useForm()
  const [saving, setSaving] = useState(false)
  const store = Form.useWatch('store', form)
  const required = [{ required: true, message: t('login.required') }]

  async function save(values) {
    clearFormErrors(form)
    setSaving(true)
    try {
      const res = await api.put(URL, withNulls(values))
      queryClient.setQueryData(KEY, res.data.data)
      queryClient.invalidateQueries({ queryKey: ['studio', 'btrc-sources'] })
      form.setFieldValue('clickhouse_password', undefined)
      message.success(t('btrc.saved'))
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
    } finally {
      setSaving(false)
    }
  }

  const num = (name, min, max, suffix, extra) => (
    <Col xs={24} md={8}>
      <Form.Item name={name} label={t(`btrc.f.${name}`)} rules={required} extra={extra}>
        <InputNumber min={min} max={max} suffix={suffix} style={{ width: '100%' }} />
      </Form.Item>
    </Col>
  )
  const text = (name, extra, props, md = 12) => (
    <Col xs={24} md={md}>
      <Form.Item name={name} label={t(`btrc.f.${name}`)} extra={extra}>
        <Input maxLength={200} {...props} />
      </Form.Item>
    </Col>
  )
  return (
    <Card>
      <Form form={form} layout="vertical" disabled={!can('btrc.manage')} initialValues={data} onFinish={save} autoComplete="off" scrollToFirstError style={{ maxWidth: 900 }}>
        <Row gutter={16}>
          <Col span={24}>
            <Form.Item name="collector" label={t('btrc.f.collector')} valuePropName="checked" extra={t('btrc.collectorHelp')}>
              <Switch />
            </Form.Item>
          </Col>
          {text('server_address', t('btrc.serverHelp'), { placeholder: data.server ?? '192.168.88.10', maxLength: 15 }, 8)}
          {num('syslog_port', 1, 65535)}
          {num('flow_port', 1, 65535)}
          <Col span={24}>
            <Form.Item name="store" label={t('btrc.f.store')} extra={t(store === 'clickhouse' ? 'btrc.clickhouseHelp' : 'btrc.databaseHelp')}>
              <Radio.Group options={[{ value: 'database', label: term('MySQL') }, { value: 'clickhouse', label: term('ClickHouse') }]} />
            </Form.Item>
          </Col>
          {store === 'clickhouse' && (
            <>
              {text('clickhouse_url', null, { placeholder: 'http://127.0.0.1:8123' })}
              {text('clickhouse_database')}
              {text('clickhouse_user')}
              <Col xs={24} md={12}>
                <Form.Item name="clickhouse_password" label={t('btrc.f.clickhouse_password')}>
                  <Input.Password maxLength={200} autoComplete="new-password" placeholder={data.has_password ? '••••••••' : ''} />
                </Form.Item>
              </Col>
            </>
          )}
          {num('hot_days', 7, 1000, t('btrc.days'), t('btrc.hotHelp'))}
          {num('archive_days', 30, 3650, t('btrc.days'), t('btrc.archiveHelp'))}
          {num('stale_minutes', 5, 1440, t('btrc.minutes'))}
          {text('archive_path', t('btrc.archivePathHelp', { path: data.default_path }))}
          {text('copy_path', t('btrc.copyPathHelp'), { placeholder: 'E:\\btrc-logs' })}
          {num('unlock_minutes', 5, 120, t('btrc.minutes'))}
        </Row>
        {can('btrc.manage') && (
          <Button type="primary" htmlType="submit" loading={saving}>
            {t('common.save')}
          </Button>
        )}
      </Form>
    </Card>
  )
}
