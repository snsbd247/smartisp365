import { useState } from 'react'
import { App, Button, Col, Form, Input, Row, Select } from 'antd'
import { AimOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import { money, speed } from '@/utils/money'
import { currentPosition } from './constants'
import { term } from '@/utils/bangla'

// নতুন কানেকশনের আবেদন: ওয়েবসাইট ও স্টাফ অ্যাপের একই ঘর। options = connection-options
export default function ApplyFields({ options, gps = false }) {
  const { t } = useTranslation()
  const { message } = App.useApp()
  const form = Form.useFormInstance()
  const [locating, setLocating] = useState(false)
  const zoneId = Form.useWatch('zone_id', form)
  const lat = Form.useWatch('lat', { form, preserve: true })
  const required = [{ required: true, whitespace: true, message: t('login.required') }]
  const areas = options.areas.filter((a) => !zoneId || a.zone_id === zoneId)
  const named = (list) => list.map((x) => ({ value: x.id, label: x.name }))

  async function locate() {
    setLocating(true)
    const place = await currentPosition()
    setLocating(false)
    if (!place) message.warning(t('field.noLocation'))
    else form.setFieldsValue({ lat: place.lat, lng: place.lng })
  }

  return (
    <>
      <Form.Item name="name" label={t('common.name')} rules={required}>
        <Input maxLength={150} autoComplete="name" />
      </Form.Item>
      <Form.Item name="mobile" label={t('login.mobile')} rules={required}>
        <Input maxLength={20} inputMode="tel" autoComplete="tel" placeholder={term('01XXXXXXXXX')} />
      </Form.Item>
      <Form.Item name="address" label={t('portal.address')} rules={required} extra={t('field.addressHelp')}>
        <Input.TextArea rows={2} maxLength={500} autoComplete="street-address" />
      </Form.Item>
      {options.zones.length > 0 && (
        <Row gutter={12}>
          <Col span={12}>
            <Form.Item name="zone_id" label={t('report.zone')}>
              <Select allowClear showSearch={{ optionFilterProp: 'label' }} options={named(options.zones)} onChange={() => form.setFieldValue('area_id', undefined)} />
            </Form.Item>
          </Col>
          <Col span={12}>
            <Form.Item name="area_id" label={t('cust.area')}>
              <Select allowClear showSearch={{ optionFilterProp: 'label' }} options={named(areas)} />
            </Form.Item>
          </Col>
        </Row>
      )}
      {options.packages.length > 0 && (
        <Form.Item name="package_id" label={t('cust.package')}>
          <Select allowClear options={options.packages.map((p) => ({ value: p.id, label: `${p.name} · ${speed(p.download_kbps)} · ${money(p.price)}` }))} />
        </Form.Item>
      )}
      <Form.Item name="lat" hidden>
        <Input />
      </Form.Item>
      <Form.Item name="lng" hidden>
        <Input />
      </Form.Item>
      {gps && (
        <Button icon={<AimOutlined />} loading={locating} onClick={locate} style={{ marginBottom: 16 }}>
          {t(lat ? 'field.locationTaken' : 'field.takeLocation')}
        </Button>
      )}
      <Form.Item name="note" label={t('field.note')}>
        <Input.TextArea rows={2} maxLength={1000} />
      </Form.Item>
    </>
  )
}
