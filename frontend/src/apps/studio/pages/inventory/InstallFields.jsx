import { Checkbox, Col, Form, Input, InputNumber, Radio, Row } from 'antd'
import { useTranslation } from 'react-i18next'
import { ProductLines, ServiceField } from './shared'

// কাস্টমারের লাইনে খরচ ও ডিভাইস বসানো — Studio (গুদাম থেকে) ও স্টাফ অ্যাপ (নিজের হাতের মাল থেকে) দুই জায়গায়
export default function InstallFields({ services = [], products = [], warehouseId, serialOptions }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const items = Form.useWatch('items', form) ?? []
  const hasDevice = items.some((row) => products.find((p) => p.id === row?.product_id)?.track_serial)
  const ownership = Form.useWatch('ownership', form)
  const deposit = Form.useWatch('deposit', form)
  return (
    <>
      <ServiceField services={services} />
      <ProductLines products={products} serialMode="pick" warehouseId={warehouseId} serialOptions={serialOptions} />
      {hasDevice && (
        <>
          <Form.Item name="ownership" label={t('inv.deviceOwnership')} extra={t('inv.ownershipHelp')}>
            <Radio.Group optionType="button" options={['free', 'rent'].map((value) => ({ value, label: t(`inv.ownerships.${value}`) }))} />
          </Form.Item>
          <Row gutter={8}>
            {ownership === 'rent' && (
              <Col span={12}>
                <Form.Item name="monthly_rent" label={t('inv.monthlyRent')} rules={[{ required: true }]}>
                  <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
                </Form.Item>
              </Col>
            )}
            <Col span={ownership === 'rent' ? 12 : 24}>
              <Form.Item name="deposit" label={t('inv.deposit')}>
                <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
              </Form.Item>
            </Col>
          </Row>
        </>
      )}
      {hasDevice && deposit > 0 && (
        <Form.Item name="deposit_to_bill" valuePropName="checked">
          <Checkbox>{t('inv.depositToBill')}</Checkbox>
        </Form.Item>
      )}
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </>
  )
}
