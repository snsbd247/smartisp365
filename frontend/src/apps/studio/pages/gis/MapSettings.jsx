import { Button, Col, Form, Input, InputNumber, Row } from 'antd'
import { useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import { term } from '@/utils/bangla'

const number = (min, max, step, precision) => <InputNumber min={min} max={max} step={step} precision={precision} style={{ width: '100%' }} />

export default function MapSettings({ settings, view, onClose }) {
  const { t } = useTranslation()
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      title={t('gis.settings')}
      initialValues={settings}
      onClose={onClose}
      onSubmit={async (values) => {
        const res = await api.put('/studio/gis/settings', values)
        queryClient.invalidateQueries({ queryKey: ['gis'] })
        return res
      }}
    >
      <Form.Item label={t('gis.startPlace')} extra={t('gis.startPlaceHelp')}>
        <Form.Item noStyle shouldUpdate>
          {(form) => <Button onClick={() => form.setFieldsValue(view())}>{t('gis.useThisView')}</Button>}
        </Form.Item>
      </Form.Item>
      <Row gutter={12}>
        <Col span={9}><Form.Item name="lat" label={term('Latitude')} rules={[{ required: true }]}>{number(-90, 90, 0.001, 6)}</Form.Item></Col>
        <Col span={9}><Form.Item name="lng" label={term('Longitude')} rules={[{ required: true }]}>{number(-180, 180, 0.001, 6)}</Form.Item></Col>
        <Col span={6}><Form.Item name="zoom" label={term('Zoom')} rules={[{ required: true }]}>{number(3, 19, 1)}</Form.Item></Col>
      </Row>
      <Form.Item name="tx_power" label={t('gis.txPower')} extra={t('gis.txPowerHelp')} rules={[{ required: true }]}>{number(-10, 10, 0.5)}</Form.Item>
      <Row gutter={12}>
        <Col span={12}><Form.Item name="fiber_loss" label={t('gis.fiberLoss')} rules={[{ required: true }]}>{number(0, 5, 0.05)}</Form.Item></Col>
        <Col span={12}><Form.Item name="splice_loss" label={t('gis.spliceLoss')} rules={[{ required: true }]}>{number(0, 3, 0.05)}</Form.Item></Col>
      </Row>
      <Form.Item name="tile_url" label={t('gis.tileUrl')} extra={t('gis.tileUrlHelp')} rules={[{ required: true }]}><Input.TextArea autoSize maxLength={500} /></Form.Item>
      <Form.Item name="tile_attribution" label={t('gis.tileCredit')}><Input maxLength={200} /></Form.Item>
    </FormDrawer>
  )
}
