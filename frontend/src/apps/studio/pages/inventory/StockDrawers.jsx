import { useState } from 'react'
import { Alert, Button, Col, Form, Input, InputNumber, Radio, Row, Select } from 'antd'
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import CustomerSearchSelect from '@/components/CustomerSearchSelect'
import InstallFields from './InstallFields'
import { InvDrawer, ProductLines, WarehouseField } from './shared'
import { linesPayload, useInventoryOptions } from './utils'

const WIDE = 560

// গুদাম বদলালে আগের বাছা সিরিয়াল মুছে
function clearSerials(form) {
  form.setFieldValue('items', (form.getFieldValue('items') ?? []).map((row) => ({ ...row, serial_ids: undefined })))
}

function OutLines({ warehouseField = 'warehouse_id' }) {
  const form = Form.useFormInstance()
  const { data: options } = useInventoryOptions()
  const warehouseId = Form.useWatch(warehouseField, form)
  return <ProductLines products={options?.products} serialMode="pick" warehouseId={warehouseId} />
}

// শুরুর স্টক: সফটওয়্যারে প্রথমবার তোলার সময় গুদামে যা আছে
export function OpeningDrawer({ onClose }) {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  return (
    <InvDrawer
      title={t('inv.opening')}
      size={WIDE}
      initialValues={{ items: [{}] }}
      onClose={onClose}
      onSubmit={(v) => api.post('/studio/inventory/stock/opening', { ...v, items: linesPayload(v.items, options?.products, 'enter') })}
    >
      <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('inv.openingHelp')} />
      <WarehouseField type="store" />
      <ProductLines products={options?.products} price="unit_cost" serialMode="enter" />
    </InvDrawer>
  )
}

// টেকনিশিয়ানকে দেওয়া, টেকনিশিয়ানের থেকে ফেরত, এক গুদাম থেকে আরেকটায়
export function TransferDrawer({ onClose }) {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  const [to, setTo] = useState('user')
  return (
    <InvDrawer
      title={t('inv.transfer')}
      size={WIDE}
      initialValues={{ items: [{}] }}
      onClose={onClose}
      onSubmit={(v) =>
        api.post('/studio/inventory/stock/transfer', {
          ...v,
          to_user_id: to === 'user' ? v.to_user_id : undefined,
          to_warehouse_id: to === 'warehouse' ? v.to_warehouse_id : undefined,
          items: linesPayload(v.items, options?.products, 'pick'),
        })
      }
    >
      <TransferFields to={to} setTo={setTo} />
    </InvDrawer>
  )
}

function TransferFields({ to, setTo }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const { data: options } = useInventoryOptions()
  return (
    <>
      <WarehouseField name="from_warehouse_id" label={t('inv.from')} onChange={() => clearSerials(form)} />
      <Form.Item label={t('inv.to')}>
        <Radio.Group
          optionType="button"
          value={to}
          onChange={(e) => setTo(e.target.value)}
          options={[
            { value: 'user', label: t('inv.toTechnician') },
            { value: 'warehouse', label: t('inv.toWarehouse') },
          ]}
        />
      </Form.Item>
      {to === 'user' ? (
        <Form.Item name="to_user_id" label={t('inv.technician')} rules={[{ required: true }]} extra={t('inv.toTechnicianHelp')}>
          <Select
            showSearch={{ optionFilterProp: 'label' }}
            options={(options?.technicians ?? []).map((u) => ({ value: u.id, label: u.role ? `${u.name} (${u.role})` : u.name }))}
          />
        </Form.Item>
      ) : (
        <WarehouseField name="to_warehouse_id" label={t('inv.toWarehouse')} autoPick={false} />
      )}
      <OutLines warehouseField="from_warehouse_id" />
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </>
  )
}

export function DamageDrawer({ onClose }) {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  return (
    <InvDrawer
      title={t('inv.damage')}
      size={WIDE}
      initialValues={{ items: [{}] }}
      onClose={onClose}
      submitText={t('inv.damageSubmit')}
      onSubmit={(v) => api.post('/studio/inventory/stock/damage', { ...v, items: linesPayload(v.items, options?.products, 'pick') })}
    >
      <DamageFields />
    </InvDrawer>
  )
}

function DamageFields() {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  return (
    <>
      <WarehouseField onChange={() => clearSerials(form)} />
      <OutLines />
      <Form.Item name="note" label={t('inv.reason')} rules={[{ required: true }]}>
        <Input.TextArea rows={2} maxLength={500} placeholder={t('inv.damageHint')} />
      </Form.Item>
    </>
  )
}

// গুনে মেলানো (শুধু সিরিয়াল ছাড়া মাল)
export function AdjustDrawer({ onClose }) {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  const products = (options?.products ?? []).filter((p) => !p.track_serial)
  return (
    <InvDrawer
      title={t('inv.adjust')}
      size={WIDE}
      initialValues={{ items: [{}] }}
      onClose={onClose}
      onSubmit={(v) => api.post('/studio/inventory/stock/adjust', { ...v, items: v.items.filter((r) => r?.product_id) })}
    >
      <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('inv.adjustHelp')} />
      <WarehouseField />
      <Form.List name="items">
        {(fields, { add, remove }) => (
          <>
            {fields.map((field) => (
              <Row key={field.key} gutter={8} wrap={false}>
                <Col flex="auto">
                  <Form.Item name={[field.name, 'product_id']} rules={[{ required: true, message: t('inv.pickProduct') }]}>
                    <Select
                      showSearch={{ optionFilterProp: 'label' }}
                      placeholder={t('inv.product')}
                      options={products.map((p) => ({ value: p.id, label: `${p.name} (${t(`inv.units.${p.unit}`)})` }))}
                    />
                  </Form.Item>
                </Col>
                <Col flex="140px">
                  <Form.Item name={[field.name, 'counted']} rules={[{ required: true, message: t('inv.qtyRequired') }]}>
                    <InputNumber min={0} style={{ width: '100%' }} placeholder={t('inv.counted')} />
                  </Form.Item>
                </Col>
                {fields.length > 1 && (
                  <Col flex="none">
                    <Button type="text" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => remove(field.name)} />
                  </Col>
                )}
              </Row>
            ))}
            <Button type="dashed" block icon={<PlusOutlined />} onClick={() => add({})} style={{ marginBottom: 16 }}>
              {t('inv.addLine')}
            </Button>
          </>
        )}
      </Form.List>
      <Form.Item name="note" label={t('inv.reason')} rules={[{ required: true }]}>
        <Input.TextArea rows={2} maxLength={500} placeholder={t('inv.adjustHint')} />
      </Form.Item>
    </InvDrawer>
  )
}

// কাস্টমারের লাইনে খরচ ও ডিভাইস বসানো (গুদাম থেকে)
export function InstallDrawer({ customer, onClose }) {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  return (
    <InvDrawer
      title={t('inv.install')}
      size={WIDE}
      initialValues={{
        customer_service_id: customer?.services?.length === 1 ? customer.services[0].id : undefined,
        ownership: 'free',
        items: [{}],
      }}
      onClose={onClose}
      submitText={t('inv.installSubmit')}
      onSubmit={(v) => api.post('/studio/inventory/stock/install', { ...v, customer_id: customer?.id ?? v.customer_id, items: linesPayload(v.items, options?.products, 'pick') })}
    >
      <InstallStudioFields customer={customer} />
    </InvDrawer>
  )
}

function InstallStudioFields({ customer }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const { data: options } = useInventoryOptions()
  const [picked, setPicked] = useState(customer ?? null)
  const warehouseId = Form.useWatch('warehouse_id', form)
  return (
    <>
      {!customer && (
        <Form.Item name="customer_id" label={t('ticket.customer')} rules={[{ required: true }]}>
          <CustomerSearchSelect
            onChange={(id, c) => {
              setPicked(c)
              form.setFieldValue('customer_service_id', c?.services?.length === 1 ? c.services[0].id : undefined)
            }}
          />
        </Form.Item>
      )}
      <WarehouseField onChange={() => clearSerials(form)} />
      <InstallFields services={picked?.services ?? []} products={options?.products} warehouseId={warehouseId} />
    </>
  )
}
