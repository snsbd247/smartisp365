import { useEffect } from 'react'
import { Button, Col, Form, Input, InputNumber, Row, Select, Space, Tag, Typography } from 'antd'
import { DeleteOutlined, PlusOutlined } from '@ant-design/icons'
import { useQuery, useQueryClient } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import FormDrawer from '@/components/FormDrawer'
import { linesPayload, parseSerials, useInventoryOptions, warehouseOptions } from './utils'

// ১২.৫ মিটার, ৩ পিস
export function Qty({ value, unit }) {
  const { t } = useTranslation()
  const n = Number(value || 0)
  return (
    <span style={{ whiteSpace: 'nowrap' }}>
      {n.toLocaleString('en-IN', { maximumFractionDigits: 2 })} {unit ? t(`inv.units.${unit}`, unit) : ''}
    </span>
  )
}

export function WarehouseName({ warehouse }) {
  const { t } = useTranslation()
  if (!warehouse) return '—'
  return (
    <Space size={4}>
      {warehouse.name}
      {warehouse.type === 'technician' && <Tag style={{ marginInlineEnd: 0 }}>{t('inv.technicianTag')}</Tag>}
    </Space>
  )
}

// গুদামে থাকা সিরিয়াল (studio) — options দিলে সেটাই (স্টাফ অ্যাপ)
function SerialPick({ warehouseId, productId, options, ...props }) {
  const { t } = useTranslation()
  const { data, isFetching } = useQuery({
    queryKey: ['studio', 'inventory-serial-pick', warehouseId, productId],
    queryFn: async () =>
      (await api.get('/studio/inventory/serials', { params: { per_page: 100, filter: { warehouse_id: warehouseId, product_id: productId, status: 'in_stock' } } }))
        .data.data,
    enabled: !options && !!warehouseId && !!productId,
  })
  const list = options ?? data ?? []
  return (
    <Select
      mode="multiple"
      allowClear
      loading={isFetching}
      placeholder={warehouseId || options ? t('inv.pickSerials') : t('inv.pickWarehouseFirst')}
      showSearch={{ optionFilterProp: 'label' }}
      options={list.map((s) => ({ value: s.id, label: s.mac ? `${s.serial} · ${s.mac}` : s.serial }))}
      {...props}
    />
  )
}

function LineRow({ field, remove, products, price, serialMode, warehouseId, serialOptions, priceLabel, canRemove }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const productId = Form.useWatch(['items', field.name, 'product_id'], form)
  const product = products.find((p) => p.id === productId)
  const serial = product?.track_serial && serialMode
  const serialText = Form.useWatch(['items', field.name, 'serials_text'], form)
  const picked = Form.useWatch(['items', field.name, 'serial_ids'], form)
  const count = serialMode === 'enter' ? parseSerials(serialText).length : (picked?.length ?? 0)

  return (
    <div style={{ border: '1px solid rgba(128,128,128,0.25)', borderRadius: 8, padding: '12px 12px 0', marginBottom: 12 }}>
      <Row gutter={8} wrap={false} align="top">
        <Col flex="auto">
          <Form.Item name={[field.name, 'product_id']} rules={[{ required: true, message: t('inv.pickProduct') }]} style={{ marginBottom: 12 }}>
            <Select
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('inv.product')}
              options={products.map((p) => ({ value: p.id, label: p.sku ? `${p.name} (${p.sku})` : p.name }))}
              onChange={(id) => {
                const p = products.find((x) => x.id === id)
                if (price && p) form.setFieldValue(['items', field.name, price], priceLabel === 'sale' ? p.sale_price : p.purchase_price || p.avg_cost)
              }}
            />
          </Form.Item>
        </Col>
        {canRemove && (
          <Col flex="none">
            <Button type="text" danger icon={<DeleteOutlined />} aria-label={t('common.delete')} onClick={() => remove(field.name)} />
          </Col>
        )}
      </Row>
      <Row gutter={8}>
        {!serial && (
          <Col span={price ? 12 : 24}>
            <Form.Item
              name={[field.name, 'quantity']}
              rules={[{ required: true, message: t('inv.qtyRequired') }]}
              style={{ marginBottom: 12 }}
            >
              <InputNumber min={0.01} step={1} style={{ width: '100%' }} placeholder={t('inv.quantity')} suffix={product ? t(`inv.units.${product.unit}`) : undefined} />
            </Form.Item>
          </Col>
        )}
        {serial && (
          <Col span={price ? 12 : 24}>
            <div style={{ paddingTop: 5, marginBottom: 12 }}>
              <Typography.Text type="secondary">{t('inv.serialCount', { n: count })}</Typography.Text>
            </div>
          </Col>
        )}
        {price && (
          <Col span={12}>
            <Form.Item name={[field.name, price]} rules={[{ required: true, message: t('inv.priceRequired') }]} style={{ marginBottom: 12 }}>
              <InputNumber min={0} style={{ width: '100%' }} prefix="৳" placeholder={t(priceLabel === 'sale' ? 'inv.salePrice' : 'inv.unitCost')} />
            </Form.Item>
          </Col>
        )}
      </Row>
      {serial && serialMode === 'enter' && (
        <Form.Item name={[field.name, 'serials_text']} rules={[{ required: true, message: t('inv.serialsRequired') }]} extra={t('inv.serialsHelp')} style={{ marginBottom: 12 }}>
          <Input.TextArea rows={3} placeholder={'ZTEG1A2B3C4D, AA:BB:CC:DD:EE:01'} />
        </Form.Item>
      )}
      {serial && serialMode === 'pick' && (
        <Form.Item name={[field.name, 'serial_ids']} rules={[{ required: true, message: t('inv.pickSerials') }]} style={{ marginBottom: 12 }}>
          <SerialPick warehouseId={warehouseId} productId={productId} options={serialOptions?.(productId)} />
        </Form.Item>
      )}
    </div>
  )
}

/**
 * প্রোডাক্টের লাইন (Form.List name="items")
 * price: 'unit_price' | 'unit_cost' | null; priceLabel: 'sale' হলে বিক্রির দাম বসে
 */
export function ProductLines({ products = [], price = null, priceLabel, serialMode = null, warehouseId, serialOptions }) {
  const { t } = useTranslation()
  return (
    <Form.List name="items">
      {(fields, { add, remove }) => (
        <>
          {fields.map((field) => (
            <LineRow
              key={field.key}
              field={field}
              remove={remove}
              products={products}
              price={price}
              priceLabel={priceLabel}
              serialMode={serialMode}
              warehouseId={warehouseId}
              serialOptions={serialOptions}
              canRemove={fields.length > 1}
            />
          ))}
          <Button type="dashed" block icon={<PlusOutlined />} onClick={() => add({})} style={{ marginBottom: 16 }}>
            {t('inv.addLine')}
          </Button>
        </>
      )}
    </Form.List>
  )
}

// গুদাম বাছাই। তালিকা পরে এলেও প্রথম গুদামটা নিজে বসে (ফর্ম তালিকা আসার আগেই খুলতে পারে)
export function WarehouseField({ name = 'warehouse_id', label, type, autoPick = true, onChange, style }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const { data: options } = useInventoryOptions()
  const first = options?.warehouses?.find((w) => w.type === 'store')?.id
  useEffect(() => {
    if (autoPick && first && !form.getFieldValue(name)) form.setFieldValue(name, first)
  }, [autoPick, first, form, name])
  return (
    <Form.Item name={name} label={label || t('inv.warehouse')} rules={[{ required: true, message: t('inv.pickWarehouse') }]} style={style}>
      <Select showSearch={{ optionFilterProp: 'label' }} options={warehouseOptions(options?.warehouses, { type })} onChange={onChange} />
    </Form.Item>
  )
}

// কোন কানেকশনে: একটাই থাকলে লুকানো ঘরে রাখা হয়, যাতে মানটা ফর্মের সাথে যায়
export function ServiceField({ services = [] }) {
  const { t } = useTranslation()
  if (services.length <= 1) {
    return (
      <Form.Item name="customer_service_id" hidden>
        <Input />
      </Form.Item>
    )
  }
  return (
    <Form.Item name="customer_service_id" label={t('ticket.service')}>
      <Select allowClear options={services.map((s) => ({ value: s.id, label: [s.package, s.username].filter(Boolean).join(' · ') }))} />
    </Form.Item>
  )
}

// লাইনের মোট দাম (কেনা/বিক্রির ফর্মে)
export function LinesTotal({ products = [], price = 'unit_price', serialMode, discount = 0 }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const items = Form.useWatch('items', form) ?? []
  const total = linesPayload(items, products, serialMode).reduce((sum, row) => sum + Number(row.quantity || 0) * Number(row[price] || 0), 0)
  return (
    <div style={{ textAlign: 'right', marginBottom: 16 }}>
      <Typography.Text type="secondary">{t('inv.linesTotal')}: </Typography.Text>
      <Typography.Text strong>৳ {(total - Number(discount || 0)).toLocaleString('en-IN', { maximumFractionDigits: 2 })}</Typography.Text>
    </div>
  )
}

// FormDrawer, সফল হলে খোলা পেজের সব ডাটা নতুন করে আনে
export function InvDrawer({ onSubmit, ...props }) {
  const queryClient = useQueryClient()
  return (
    <FormDrawer
      {...props}
      onSubmit={async (values) => {
        const res = await onSubmit(values)
        queryClient.invalidateQueries()
        return res
      }}
    />
  )
}
