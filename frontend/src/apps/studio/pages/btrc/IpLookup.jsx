import dayjs from 'dayjs'
import { Col, DatePicker, Form, Input, InputNumber, Select } from 'antd'
import { useTranslation } from 'react-i18next'
import SearchPage from './SearchPage'
import { FORMAT } from './shared'
import { term } from '@/utils/bangla'

// Studio → BTRC লগ → IP Lookup: Public IP + পোর্ট + সময় → কোন কাস্টমার
export default function IpLookup() {
  const { t } = useTranslation()
  const required = [{ required: true, message: t('login.required') }]
  return (
    <SearchPage
      title={t('menu.ipLookup')}
      url="/studio/btrc/lookup/ip"
      initialValues={{ window: 60 }}
      toBody={(v) => ({ ...v, ip: v.ip.trim(), dst_ip: v.dst_ip?.trim() || null, time: v.time.format(FORMAT) })}
    >
      <Col xs={24} md={8}>
        <Form.Item name="ip" label={term('Public IP')} rules={required}>
          <Input maxLength={15} placeholder="103.154.48.10" />
        </Form.Item>
      </Col>
      <Col xs={12} md={4}>
        <Form.Item name="port" label={t('btrc.port')} tooltip={t('btrc.portHelp')}>
          <InputNumber min={1} max={65535} controls={false} style={{ width: '100%' }} />
        </Form.Item>
      </Col>
      <Col xs={12} md={4}>
        <Form.Item name="proto" label={t('btrc.proto')}>
          <Select allowClear placeholder={t('common.all')} options={[{ value: 6, label: term('TCP') }, { value: 17, label: term('UDP') }, { value: 1, label: term('ICMP') }]} />
        </Form.Item>
      </Col>
      <Col xs={24} md={8}>
        <Form.Item name="dst_ip" label={t('btrc.destinationIp')}>
          <Input maxLength={15} />
        </Form.Item>
      </Col>
      <Col xs={24} md={8}>
        <Form.Item name="time" label={t('btrc.time')} rules={required} extra={t('btrc.timeHelp')}>
          <DatePicker showTime format="DD-MM-YYYY HH:mm:ss" style={{ width: '100%' }} disabledDate={(d) => d.isAfter(dayjs())} />
        </Form.Item>
      </Col>
      <Col xs={24} md={4}>
        <Form.Item name="window" label={t('btrc.window')}>
          <InputNumber min={0} max={3600} prefix="±" suffix={t('btrc.seconds')} style={{ width: '100%' }} />
        </Form.Item>
      </Col>
      <Col xs={0} md={12} />
    </SearchPage>
  )
}
