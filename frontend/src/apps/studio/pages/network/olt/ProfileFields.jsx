import { Alert, Col, Form, Input, InputNumber, Row, Select, Switch, Typography } from 'antd'
import { useTranslation } from 'react-i18next'
import { FIELDS, fromCustom, INDEXES, MAPPED, NUMERIC } from './profile'

// উন্নত: এই OLT এর SNMP ঘর নিজে বসানো। চালু করলে বাছা ব্র্যান্ডের ঘরগুলো দিয়ে শুরু হয়।
export default function ProfileFields({ profiles }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const brand = Form.useWatch('profile', form)
  const customize = Form.useWatch('customize', form)
  const forced = brand === 'custom'
  const start = (on) => on && !form.getFieldValue(['custom', 'fields']) && form.setFieldValue('custom', fromCustom(profiles.find((p) => p.key === (brand ?? 'custom'))))
  return (
    <>
      <Typography.Title level={5}>{t('olt.advanced')}</Typography.Title>
      {!forced && (
        <Form.Item name="customize" label={t('olt.customize')} valuePropName="checked" extra={t('olt.customizeHelp')}>
          <Switch onChange={start} />
        </Form.Item>
      )}
      {(customize || forced) && (
        <>
          <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('olt.customTip')} />
          <Form.Item name={['custom', 'index']} label={t('olt.index')} rules={[{ required: true, message: t('login.required') }]} initialValue="if_onu">
            <Select options={INDEXES.map((value) => ({ value, label: t(`olt.indexes.${value}`) }))} />
          </Form.Item>
          {FIELDS.map((key) => (
            <Row key={key} gutter={8}>
              <Col xs={24} sm={NUMERIC.includes(key) || MAPPED.includes(key) ? 14 : 24}>
                <Form.Item name={['custom', 'fields', key, 'oid']} label={t(`olt.fields.${key}`)} style={{ marginBottom: 12 }} rules={key === 'status' ? [{ required: true, message: t('login.required') }] : []}>
                  <Input maxLength={300} placeholder="1.3.6.1.4.1…" style={{ fontSize: 12 }} />
                </Form.Item>
              </Col>
              {NUMERIC.includes(key) && (
                <>
                  <Col xs={12} sm={5}>
                    <Form.Item name={['custom', 'fields', key, 'mul']} label={t('olt.mul')} style={{ marginBottom: 12 }}>
                      <InputNumber placeholder="1" style={{ width: '100%' }} />
                    </Form.Item>
                  </Col>
                  <Col xs={12} sm={5}>
                    <Form.Item name={['custom', 'fields', key, 'add']} label={t('olt.add')} style={{ marginBottom: 12 }}>
                      <InputNumber placeholder="0" style={{ width: '100%' }} />
                    </Form.Item>
                  </Col>
                </>
              )}
              {MAPPED.includes(key) && (
                <Col xs={24} sm={10}>
                  <Form.Item name={['custom', 'fields', key, 'map']} label={t('olt.map')} style={{ marginBottom: 12 }}>
                    <Input placeholder="1=online, 2=offline" style={{ fontSize: 12 }} />
                  </Form.Item>
                </Col>
              )}
            </Row>
          ))}
          <Row gutter={8}>
            <Col xs={24} sm={14}>
              <Form.Item name={['custom', 'reboot', 'oid']} label={t('olt.rebootOid')}>
                <Input maxLength={200} style={{ fontSize: 12 }} />
              </Form.Item>
            </Col>
            <Col xs={12} sm={5}>
              <Form.Item name={['custom', 'reboot', 'value']} label={t('olt.value')}>
                <InputNumber precision={0} placeholder="1" style={{ width: '100%' }} />
              </Form.Item>
            </Col>
          </Row>
        </>
      )}
    </>
  )
}
