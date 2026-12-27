import { Col, Form, InputNumber, Row, Switch } from 'antd'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import { term } from '@/utils/bangla'

const URL = '/studio/network/olt-settings'

export default function OltSettings({ onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  const { data } = useQuery({ queryKey: ['studio', 'olt-settings'], queryFn: async () => (await api.get(URL)).data.data })
  if (!data) return null
  const number = (name, props, extra) => (
    <Form.Item name={name} label={t(`olt.set.${name}`)} extra={extra} rules={[{ required: true, message: t('login.required') }]}>
      <InputNumber precision={0} style={{ width: '100%' }} {...props} />
    </Form.Item>
  )
  return (
    <FormDrawer
      title={t('olt.settings')}
      size={520}
      initialValues={data}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.put(URL, values)
        queryClient.invalidateQueries()
        return res
      }}
    >
      <Row gutter={12}>
        <Col span={12}>{number('device_minutes', { min: 1, max: 60, suffix: t('net.unitMinute') })}</Col>
        <Col span={12}>{number('onu_minutes', { min: 5, max: 240, suffix: t('net.unitMinute') })}</Col>
        <Col span={12}>{number('signal_good', { min: -40, max: 0, precision: 1, suffix: term('dBm') }, t('olt.set.goodHelp'))}</Col>
        <Col span={12}>{number('signal_bad', { min: -40, max: 0, precision: 1, suffix: term('dBm') }, t('olt.set.badHelp'))}</Col>
      </Row>
      {number('mass_down', { min: 2, max: 100 }, t('olt.set.massHelp'))}
      <Form.Item name="signal_alert" label={t('olt.set.signal_alert')} valuePropName="checked" extra={t('olt.set.signalHelp')}>
        <Switch />
      </Form.Item>
      {number('history_days', { min: 7, max: 730, suffix: t('net.unitDay') })}
      <Form.Item name="traps" label={t('olt.set.traps')} valuePropName="checked" extra={t('olt.set.trapsHelp')}>
        <Switch />
      </Form.Item>
      {number('trap_port', { min: 1, max: 65535 }, t('olt.set.trapPortHelp'))}
    </FormDrawer>
  )
}
