import { Alert, Col, Form, Input, InputNumber, Radio, Row } from 'antd'
import { useTranslation } from 'react-i18next'
import { term } from '@/utils/bangla'

// কাজ শেষের ফর্ম: সার্ভের ফল বা লাইনের সিগন্যাল, কী করা হলো
export default function CompleteFields({ type }) {
  const { t } = useTranslation()
  const feasible = Form.useWatch('feasible')
  return (
    <>
      {type === 'survey' && (
        <Form.Item name="feasible" label={t('field.feasibleQ')} rules={[{ required: true, message: t('login.required') }]}>
          <Radio.Group
            optionType="button"
            options={[
              { value: true, label: t('field.feasibleYes') },
              { value: false, label: t('field.feasibleNo') },
            ]}
          />
        </Form.Item>
      )}
      {type === 'survey' && feasible === false && <Alert type="warning" showIcon style={{ marginBottom: 12 }} title={t('field.whyNot')} />}
      {['survey', 'installation', 'shifting'].includes(type) && (
        <Row gutter={8}>
          <Col span={12}>
            <Form.Item name="cable_m" label={t('field.cable')}>
              <InputNumber min={0} max={20000} precision={0} suffix={term('m')} style={{ width: '100%' }} />
            </Form.Item>
          </Col>
          <Col span={12}>
            <Form.Item name="point" label={t('field.point')}>
              <Input maxLength={150} placeholder="JB-12" />
            </Form.Item>
          </Col>
        </Row>
      )}
      {['installation', 'repair', 'shifting'].includes(type) && (
        <Form.Item name="signal" label={t('field.signal')} extra={t('field.signalHelp')}>
          <InputNumber min={-50} max={10} step={0.1} suffix={term('dBm')} style={{ width: '100%' }} inputMode="text" />
        </Form.Item>
      )}
      <Form.Item name="note" label={t('field.doneNote')} rules={[{ required: true, whitespace: true, message: t('login.required') }]}>
        <Input.TextArea rows={3} maxLength={1000} />
      </Form.Item>
    </>
  )
}
