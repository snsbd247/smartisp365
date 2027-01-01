import { useState } from 'react'
import { Alert, Button, Checkbox, Col, Form, Input, InputNumber, Row, Select, Switch, Typography } from 'antd'
import { ApiOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage, clearFormErrors, formErrors } from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { withNulls } from '@/utils/form'
import { duration } from '@/utils/network'
import CliFields from './CliFields'
import { cliBody, cliInitial, commandsBody } from './cli'
import ProfileFields from './ProfileFields'
import { fromCustom, toCustom } from './profile'
import { term } from '@/utils/bangla'

const URL = '/studio/network/devices'

// OLT, switch বা অন্য SNMP ডিভাইস যোগ ও বদল
export default function DeviceDrawer({ device, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data: options } = useCustomerOptions()
  const { data: profiles } = useQuery({ queryKey: ['studio', 'device-profiles'], queryFn: async () => (await api.get('/studio/network/device-profiles')).data.data, staleTime: Infinity, enabled: device.type === 'olt' })
  const isNew = !device.id
  const olt = device.type === 'olt'
  const [version, setVersion] = useState(device.snmp_version ?? '2c')
  const required = [{ required: true, whitespace: true, message: t('login.required') }]
  if (olt && !profiles) return null

  const body = ({ customize, custom, clear_write, snmp_v3, cli, cli_commands, ...values }) => ({ ...withNulls(values), ...(values.snmp_version === '3' && { snmp_v3: withNulls(snmp_v3 ?? {}) }), type: values.type ?? 'olt', clear_write: !!clear_write, profile_custom: olt && (customize || values.profile === 'custom') ? toCustom(custom) : null, ...(olt && { cli: cliBody(cli), cli_commands: commandsBody(cli_commands) }) })

  return (
    <FormDrawer
      onValuesChange={(changed) => changed.snmp_version && setVersion(changed.snmp_version)}
      size={olt ? 640 : 520}
      title={isNew ? t(olt ? 'olt.addOlt' : 'olt.addSwitch') : `${t('common.edit')} — ${device.name}`}
      initialValues={{ snmp_port: 161, snmp_version: '2c', ...device, community: undefined, customize: !!device.profile_custom, custom: fromCustom(device.profile_custom), ...(olt && cliInitial(device)) }}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = isNew ? await api.post(URL, body(values)) : await api.put(`${URL}/${device.id}`, body(values))
        queryClient.invalidateQueries()
        return res
      }}
    >
      {isNew && <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('olt.readOnly')} />}
      <Form.Item name="name" label={t('common.name')} rules={required}>
        <Input maxLength={100} placeholder={term(olt ? 'OLT-1 POP' : 'Core Switch')} />
      </Form.Item>
      {olt ? (
        <Form.Item name="profile" label={t('olt.brand')} extra={t('olt.brandHelp')} rules={[{ required: true, message: t('login.required') }]}>
          <Select options={profiles.map((p) => ({ value: p.key, label: p.key === 'custom' ? t('olt.customBrand') : p.label }))} />
        </Form.Item>
      ) : (
        <Form.Item name="type" label={t('olt.type')}>
          <Select options={['switch', 'other'].map((value) => ({ value, label: t(`olt.types.${value}`) }))} />
        </Form.Item>
      )}
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="host" label={t('net.host')} rules={required}>
            <Input maxLength={100} placeholder="10.0.1.1" autoComplete="off" />
          </Form.Item>
        </Col>
        <Col span={6}>
          <Form.Item name="snmp_port" label={t('olt.snmpPort')} rules={[{ required: true, message: t('login.required') }]}>
            <InputNumber min={1} max={65535} precision={0} style={{ width: '100%' }} />
          </Form.Item>
        </Col>
        <Col span={6}>
          <Form.Item name="snmp_version" label={t('olt.version')}>
            <Select options={['2c', '1', '3'].map((value) => ({ value, label: `v${value}` }))} />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item noStyle dependencies={['snmp_version']}>
        {({ getFieldValue }) =>
          getFieldValue('snmp_version') === '3' ? (
            <V3Fields saved={device.snmp_v3} olt={olt} required={required} />
          ) : (
            <Form.Item name="community" label={t('olt.community')} extra={t(isNew ? 'olt.communityHelp' : 'olt.keepCommunity')} rules={isNew || device.snmp_version === '3' ? required : []}>
              <Input.Password maxLength={100} autoComplete="new-password" />
            </Form.Item>
          )
        }
      </Form.Item>
      <TestButton id={device.id} body={body} />
      {olt && version !== '3' && (
        <>
          <Form.Item name="write_community" label={t('olt.writeCommunity')} extra={t(device.has_write ? 'olt.keepCommunity' : 'olt.writeHelp')}>
            <Input.Password maxLength={100} autoComplete="new-password" />
          </Form.Item>
          {device.has_write && device.snmp_version !== '3' && (
            <Form.Item name="clear_write" valuePropName="checked">
              <Checkbox>{t('olt.clearWrite')}</Checkbox>
            </Form.Item>
          )}
        </>
      )}
      {options?.all_branches && options.branches.length > 1 && (
        <Form.Item name="branch_id" label={t('locations.branch')}>
          <Select allowClear placeholder={t('net.allBranches')} options={options.branches.map((b) => ({ value: b.id, label: b.name }))} />
        </Form.Item>
      )}
      <Form.Item name="notes" label={t('cust.notes')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
      {!isNew && (
        <Form.Item name="is_active" label={t('status.active')} valuePropName="checked" extra={t('olt.activeHelp')}>
          <Switch />
        </Form.Item>
      )}
      {olt && <CliFields device={device} />}
      {olt && <ProfileFields profiles={profiles} />}
    </FormDrawer>
  )
}

// SNMP v3: ইউজার, আর ডিভাইসে যেমন দেওয়া সেই অনুযায়ী auth ও privacy
function V3Fields({ saved, olt, required }) {
  const { t } = useTranslation()
  const secret = (kind, on) => on && (
    <Form.Item name={['snmp_v3', `${kind}_key`]} label={t(`olt.v3.${kind}Key`)} extra={saved?.[kind] ? t('olt.keepCommunity') : undefined} rules={saved?.[kind] ? [{ min: 8, message: t('olt.v3.min8') }] : [...required, { min: 8, message: t('olt.v3.min8') }]}>
      <Input.Password maxLength={100} autoComplete="new-password" />
    </Form.Item>
  )
  return (
    <>
      <Form.Item name={['snmp_v3', 'user']} label={t('olt.v3.user')} extra={t('olt.v3.userHelp')} rules={required}>
        <Input maxLength={32} autoComplete="off" />
      </Form.Item>
      <Form.Item noStyle dependencies={[['snmp_v3', 'auth'], ['snmp_v3', 'priv']]}>
        {({ getFieldValue }) => {
          const auth = getFieldValue(['snmp_v3', 'auth'])
          return (
            <Row gutter={12}>
              <Col span={12}>
                <Form.Item name={['snmp_v3', 'auth']} label={t('olt.v3.auth')}>
                  <Select allowClear placeholder={t('olt.v3.none')} options={[{ value: 'md5', label: term('MD5') }, { value: 'sha', label: term('SHA') }, { value: 'sha256', label: term('SHA-256') }]} />
                </Form.Item>
              </Col>
              <Col span={12}>{secret('auth', auth)}</Col>
              {auth && (
                <>
                  <Col span={12}>
                    <Form.Item name={['snmp_v3', 'priv']} label={t('olt.v3.priv')}>
                      <Select allowClear placeholder={t('olt.v3.none')} options={[{ value: 'aes', label: term('AES') }, { value: 'des', label: term('DES') }]} />
                    </Form.Item>
                  </Col>
                  <Col span={12}>{secret('priv', getFieldValue(['snmp_v3', 'priv']))}</Col>
                </>
              )}
            </Row>
          )
        }}
      </Form.Item>
      {olt && (
        <Form.Item name={['snmp_v3', 'write']} valuePropName="checked">
          <Checkbox>{t('olt.v3.write')}</Checkbox>
        </Form.Item>
      )}
    </>
  )
}

// সংরক্ষণের আগেই ফর্মের তথ্য দিয়ে পরীক্ষা
function TestButton({ id, body }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const [busy, setBusy] = useState(false)
  const [result, setResult] = useState(null)
  async function test() {
    clearFormErrors(form)
    setBusy(true)
    setResult(null)
    try {
      const values = form.getFieldsValue()
      const { data } = (await api.post(`${URL}/test`, { ...body(values), name: values.name || 'test', id })).data
      setResult({ type: 'success', title: t('net.testOk', { name: data.name || '—' }), text: [data.descr, `${t('net.uptime')}: ${duration(data.uptime_seconds, t)}`] })
    } catch (e) {
      form.setFields(formErrors(e))
      setResult({ type: 'error', title: apiErrorMessage(e), text: [] })
    } finally {
      setBusy(false)
    }
  }
  return (
    <div style={{ marginBottom: 24 }}>
      <Button icon={<ApiOutlined />} loading={busy} onClick={test}>
        {t('net.test')}
      </Button>
      {result && <Alert style={{ marginTop: 12 }} type={result.type} showIcon title={result.title} description={result.text.filter(Boolean).map((line) => <Typography.Text key={line} style={{ display: 'block' }}>{line}</Typography.Text>)} />}
    </div>
  )
}
