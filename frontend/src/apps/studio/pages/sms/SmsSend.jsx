import { useState } from 'react'
import { useNavigate } from 'react-router-dom'
import { Alert, App, Button, Card, Col, Descriptions, Form, Input, Row, Segmented, Select, Switch, Typography } from 'antd'
import { EyeOutlined, SendOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, formErrors } from '@/api/client'
import PageHeader from '@/components/PageHeader'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { CONNECTION_TYPES, CUSTOMER_STATUSES } from '../customers/constants'
import SmsComposer from './SmsComposer'

const BULK_VARS = ['name', 'code', 'due', 'expiry', 'package', 'company', 'hotline']

// Studio → SMS পাঠান: কাস্টমার বাছাই করে (এলাকা, প্যাকেজ, বকেয়া, মেয়াদ…) বা নম্বর লিখে; আগে দেখে নিয়ে পাঠানো
export default function SmsSend() {
  const { t } = useTranslation()
  const { message, modal } = App.useApp()
  const navigate = useNavigate()
  const [form] = Form.useForm()
  const [mode, setMode] = useState('customers')
  const [filter, setFilter] = useState({ status: 'active' })
  const [preview, setPreview] = useState(null)
  const [busy, setBusy] = useState(false)
  const { data: options } = useCustomerOptions()
  const { data: summary } = useQuery({
    queryKey: ['studio', 'sms-summary'],
    queryFn: async () => (await api.get('/studio/sms/summary')).data.data,
  })

  const set = (changes) => {
    setFilter((f) => Object.fromEntries(Object.entries({ ...f, ...changes }).filter(([, v]) => v !== undefined && v !== null && v !== '')))
    setPreview(null)
  }
  const named = (list = []) => list.map((x) => ({ value: x.id, label: x.name }))
  const zones = options?.zones.filter((z) => !filter.branch_id || z.branch_id === filter.branch_id)
  const areas = options?.areas.filter((a) => a.zone_id === filter.zone_id)
  const select = (name, label, items, onChange) => (
    <Col xs={24} sm={12} lg={8}>
      <Form.Item label={label} htmlFor={`sms-${name}`} style={{ marginBottom: 12 }}>
        <Select
          id={`sms-${name}`}
          allowClear
          showSearch={{ optionFilterProp: 'label' }}
          placeholder={t('common.all')}
          value={filter[name]}
          onChange={onChange || ((v) => set({ [name]: v }))}
          options={items}
        />
      </Form.Item>
    </Col>
  )

  async function payload() {
    const values = await form.validateFields()
    return { mode, body: values.body, numbers: values.numbers, filter: mode === 'customers' ? filter : undefined }
  }

  async function call(url, body) {
    setBusy(true)
    try {
      return await api.post(url, body)
    } catch (e) {
      form.setFields(formErrors(e))
      message.error(apiErrorMessage(e))
      return null
    } finally {
      setBusy(false)
    }
  }

  async function onPreview() {
    const res = await call('/studio/sms/preview', await payload())
    if (res) setPreview(res.data.data)
  }

  async function onSend() {
    const body = await payload()
    const check = await call('/studio/sms/preview', body)
    if (!check) return
    const p = check.data.data
    setPreview(p)
    if (!p.count) {
      message.warning(t('sms.nobody'))
      return
    }
    modal.confirm({
      title: t('sms.confirmTitle', { n: p.count }),
      content: t('sms.confirmBody', { parts: p.total_parts }),
      okText: t('sms.send'),
      cancelText: t('common.cancel'),
      onOk: async () => {
        const res = await call('/studio/sms/send', body)
        if (res) {
          message.success(res.data.message)
          navigate('/studio/sms/logs?tab=batches')
        }
      },
    })
  }

  return (
    <>
      <PageHeader title={t('menu.smsSend')} />
      {summary && !summary.live && <Alert type="warning" showIcon title={t('sms.testMode')} style={{ marginBottom: 16 }} />}
      <Row gutter={16}>
        <Col xs={24} lg={15}>
          <Card style={{ marginBottom: 16 }}>
            <Segmented
              value={mode}
              onChange={(v) => {
                setMode(v)
                setPreview(null)
              }}
              options={[
                { value: 'customers', label: t('sms.toCustomers') },
                { value: 'numbers', label: t('sms.toNumbers') },
              ]}
              style={{ marginBottom: 16 }}
            />
            <Form form={form} layout="vertical" requiredMark={false} onValuesChange={() => setPreview(null)}>
              {mode === 'customers' ? (
                <Row gutter={12}>
                  {select('status', t('common.status'), CUSTOMER_STATUSES.map((value) => ({ value, label: t(`status.${value}`) })))}
                  {options?.all_branches &&
                    options.branches.length > 1 &&
                    select('branch_id', t('locations.branch'), named(options.branches), (v) => set({ branch_id: v, zone_id: null, area_id: null }))}
                  {select('zone_id', t('locations.zone'), named(zones), (v) => set({ zone_id: v, area_id: null }))}
                  {filter.zone_id && select('area_id', t('locations.area'), named(areas))}
                  {select('package_id', t('cust.package'), named(options?.packages))}
                  {select('connection_type', t('pkg.connectionType'), CONNECTION_TYPES.map((value) => ({ value, label: t(`pkg.types.${value}`, value) })))}
                  {options?.resellers?.length > 0 && select('reseller_id', t('menu.resellers'), named(options.resellers))}
                  {select('expiring_days', t('cust.expiringSoon'), [0, 3, 7].map((n) => ({ value: n, label: n ? t('cust.withinDays', { n }) : t('cust.today') })))}
                  <Col xs={24} sm={12} lg={8}>
                    <Form.Item label={t('sms.dueOnly')} htmlFor="sms-due" style={{ marginBottom: 12 }}>
                      <Switch id="sms-due" checked={!!filter.due} onChange={(v) => set({ due: v ? 1 : null })} />
                    </Form.Item>
                  </Col>
                </Row>
              ) : (
                <Form.Item name="numbers" label={t('sms.numbers')} extra={t('sms.numbersHelp')} rules={[{ required: true, message: t('login.required') }]}>
                  <Input.TextArea rows={4} placeholder="017XXXXXXXX, 018XXXXXXXX" />
                </Form.Item>
              )}
              <Form.Item name="body" label={t('sms.message')} rules={[{ required: true, whitespace: true, message: t('sms.bodyRequired') }]}>
                <SmsComposer templates vars={mode === 'customers' ? BULK_VARS : ['company', 'hotline']} />
              </Form.Item>
              <div style={{ display: 'flex', flexWrap: 'wrap', gap: 8, justifyContent: 'flex-end' }}>
                <Button icon={<EyeOutlined />} onClick={onPreview} loading={busy}>
                  {t('sms.preview')}
                </Button>
                <Button type="primary" icon={<SendOutlined />} onClick={onSend} loading={busy}>
                  {t('sms.send')}
                </Button>
              </div>
            </Form>
          </Card>
        </Col>
        <Col xs={24} lg={9}>
          <Card title={t('sms.preview')} style={{ marginBottom: 16 }}>
            {preview ? (
              <>
                <Descriptions
                  column={1}
                  size="small"
                  items={[
                    { key: 'c', label: t('sms.recipients'), children: <strong>{preview.count}</strong> },
                    { key: 'p', label: t('sms.partsEach'), children: preview.parts },
                    { key: 't', label: t('sms.totalParts'), children: <strong>{preview.total_parts}</strong> },
                  ]}
                />
                <Typography.Text type="secondary">{t('sms.sample')}</Typography.Text>
                <div style={{ whiteSpace: 'pre-wrap', overflowWrap: 'anywhere', padding: 10, marginTop: 4, borderRadius: 8, background: 'rgba(21,101,192,.08)' }}>
                  {preview.sample}
                </div>
              </>
            ) : (
              <Typography.Text type="secondary">{t('sms.previewHelp')}</Typography.Text>
            )}
          </Card>
        </Col>
      </Row>
    </>
  )
}
