import { useState } from 'react'
import { Button, Card, Form, Input, InputNumber, Select, Space, Switch, Table, Tabs, Tag, Tooltip, Typography } from 'antd'
import { DeleteOutlined, EditOutlined, PlusOutlined, WarningOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { useAction } from '@/hooks/useAction'
import { useCustomerOptions } from '@/hooks/useCustomerOptions'
import { money } from '@/utils/money'
import { InvDrawer, Qty } from './shared'
import { DEVICE_TYPES, UNITS, useInventoryOptions } from './utils'

function ProductDrawer({ product, onClose }) {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  return (
    <InvDrawer
      title={product?.id ? t('inv.editProduct') : t('inv.newProduct')}
      initialValues={product?.id ? product : { unit: 'pcs', track_serial: false, is_active: true, min_stock: 0 }}
      onClose={onClose}
      onSubmit={(values) => (product?.id ? api.put(`/studio/inventory/products/${product.id}`, values) : api.post('/studio/inventory/products', values))}
    >
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true }]}>
        <Input maxLength={150} placeholder="XPON ONU / Drop cable 2 core" />
      </Form.Item>
      <Space.Compact block>
        <Form.Item name="sku" label={t('inv.sku')} style={{ width: '50%' }}>
          <Input maxLength={50} />
        </Form.Item>
        <Form.Item name="category_id" label={t('inv.category')} style={{ width: '50%' }}>
          <Select allowClear options={(options?.categories ?? []).map((c) => ({ value: c.id, label: c.name }))} />
        </Form.Item>
      </Space.Compact>
      <Form.Item name="track_serial" label={t('inv.trackSerial')} valuePropName="checked" extra={t('inv.trackSerialHelp')}>
        <Switch />
      </Form.Item>
      <Form.Item noStyle dependencies={['track_serial']}>
        {({ getFieldValue }) => (
          <Space.Compact block>
            <Form.Item name="unit" label={t('inv.unit')} style={{ width: '50%' }}>
              <Select disabled={getFieldValue('track_serial')} options={UNITS.map((u) => ({ value: u, label: t(`inv.units.${u}`) }))} />
            </Form.Item>
            <Form.Item name="device_type" label={t('inv.deviceType')} style={{ width: '50%' }}>
              <Select allowClear options={DEVICE_TYPES.map((d) => ({ value: d, label: t(`inv.deviceTypes.${d}`) }))} />
            </Form.Item>
          </Space.Compact>
        )}
      </Form.Item>
      <Space.Compact block>
        <Form.Item name="purchase_price" label={t('inv.purchasePrice')} style={{ width: '50%' }}>
          <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
        </Form.Item>
        <Form.Item name="sale_price" label={t('inv.salePrice')} rules={[{ required: true }]} style={{ width: '50%' }}>
          <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
        </Form.Item>
      </Space.Compact>
      <Form.Item name="min_stock" label={t('inv.minStock')} extra={t('inv.minStockHelp')}>
        <InputNumber min={0} style={{ width: '100%' }} />
      </Form.Item>
      {product?.id && (
        <Form.Item name="is_active" label={t('common.status')} valuePropName="checked">
          <Switch checkedChildren={t('status.active')} unCheckedChildren={t('status.inactive')} />
        </Form.Item>
      )}
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </InvDrawer>
  )
}

function ProductsTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const { data: options } = useInventoryOptions()
  const [filters, setFilters] = useState({})
  const [editing, setEditing] = useState(null)
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const manage = can('inventory.manage')

  const columns = [
    {
      title: t('inv.product'),
      dataIndex: 'name',
      render: (v, r) => (
        <>
          <Space size={4}>
            {v}
            {r.track_serial && <Tag color="blue">{t('inv.serialTag')}</Tag>}
            {!r.is_active && <StatusTag status="inactive" />}
          </Space>
          <div style={{ fontSize: 12, color: '#607D8B' }}>{[r.sku, r.category, r.device_type && t(`inv.deviceTypes.${r.device_type}`)].filter(Boolean).join(' · ')}</div>
        </>
      ),
    },
    {
      title: t('inv.inStore'),
      dataIndex: 'store_qty',
      align: 'right',
      render: (v, r) => (
        <Space size={4}>
          {r.low && (
            <Tooltip title={t('inv.lowHelp', { min: r.min_stock })}>
              <WarningOutlined style={{ color: '#FA8C16' }} />
            </Tooltip>
          )}
          <Qty value={v} unit={r.unit} />
        </Space>
      ),
    },
    { title: t('inv.withTechnicians'), dataIndex: 'technician_qty', align: 'right', render: (v, r) => <Qty value={v} unit={r.unit} /> },
    { title: t('inv.avgCost'), dataIndex: 'avg_cost', align: 'right', render: (v) => money(v) },
    { title: t('inv.salePrice'), dataIndex: 'sale_price', align: 'right', render: (v) => money(v) },
    manage && {
      title: '',
      key: 'actions',
      align: 'right',
      render: (_, r) => (
        <Space size={0}>
          <Button type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setEditing(r)} />
          <Button
            type="text"
            danger
            icon={<DeleteOutlined />}
            aria-label={t('common.delete')}
            onClick={() => confirm({ title: t('inv.deleteProduct', { name: r.name }), request: () => api.delete(`/studio/inventory/products/${r.id}`) })}
          />
        </Space>
      ),
    },
  ].filter(Boolean)

  return (
    <>
      <DataTable
        url="/studio/inventory/products"
        queryKey={['studio', 'inventory-products']}
        filters={filters}
        columns={columns}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('inv.searchProduct')} style={{ width: 240 }} onSearch={(v) => set({ search: v.trim() })} />
            <Select
              allowClear
              placeholder={t('inv.category')}
              style={{ width: 170 }}
              onChange={(category_id) => set({ category_id })}
              options={(options?.categories ?? []).map((c) => ({ value: c.id, label: c.name }))}
            />
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 140 }}
              onChange={(status) => set({ status })}
              options={['active', 'inactive'].map((value) => ({ value, label: t(`status.${value}`) }))}
            />
            <Switch checkedChildren={t('inv.lowOnly')} unCheckedChildren={t('inv.lowOnly')} onChange={(low) => set({ low: low ? 1 : undefined })} />
            <div style={{ flex: 1 }} />
            {manage && (
              <Button type="primary" icon={<PlusOutlined />} onClick={() => setEditing({})}>
                {t('inv.newProduct')}
              </Button>
            )}
          </>
        }
      />
      {editing && <ProductDrawer product={editing} onClose={() => setEditing(null)} />}
    </>
  )
}

function CategoriesTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { confirm } = useAction()
  const [editing, setEditing] = useState(null)
  const { data, isFetching } = useQuery({
    queryKey: ['studio', 'inventory-categories'],
    queryFn: async () => (await api.get('/studio/inventory/categories')).data.data,
  })
  const manage = can('inventory.manage')
  return (
    <Card styles={{ body: { padding: 16 } }}>
      {manage && (
        <div style={{ textAlign: 'right', marginBottom: 16 }}>
          <Button type="primary" icon={<PlusOutlined />} onClick={() => setEditing({})}>
            {t('inv.newCategory')}
          </Button>
        </div>
      )}
      <Table
        rowKey="id"
        size="middle"
        loading={isFetching}
        dataSource={data}
        pagination={false}
        columns={[
          { title: t('common.name'), dataIndex: 'name' },
          { title: t('inv.productCount'), dataIndex: 'products_count', align: 'right' },
          manage && {
            title: '',
            key: 'a',
            align: 'right',
            render: (_, r) => (
              <Space size={0}>
                <Button type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setEditing(r)} />
                <Button
                  type="text"
                  danger
                  icon={<DeleteOutlined />}
                  aria-label={t('common.delete')}
                  onClick={() => confirm({ title: t('inv.deleteCategory', { name: r.name }), request: () => api.delete(`/studio/inventory/categories/${r.id}`) })}
                />
              </Space>
            ),
          },
        ].filter(Boolean)}
      />
      {editing && (
        <InvDrawer
          title={editing.id ? t('inv.editCategory') : t('inv.newCategory')}
          initialValues={editing}
          onClose={() => setEditing(null)}
          onSubmit={(v) => (editing.id ? api.put(`/studio/inventory/categories/${editing.id}`, v) : api.post('/studio/inventory/categories', v))}
        >
          <Form.Item name="name" label={t('common.name')} rules={[{ required: true }]}>
            <Input maxLength={100} placeholder={t('inv.categoryHint')} />
          </Form.Item>
        </InvDrawer>
      )}
    </Card>
  )
}

function WarehousesTab() {
  const { t } = useTranslation()
  const { can, user } = useAuth()
  const { data: customerOptions } = useCustomerOptions()
  const [editing, setEditing] = useState(null)
  const { data, isFetching } = useQuery({
    queryKey: ['studio', 'inventory-warehouses'],
    queryFn: async () => (await api.get('/studio/inventory/warehouses')).data.data,
  })
  const manage = can('inventory.manage')
  const branches = customerOptions?.branches ?? []
  return (
    <Card styles={{ body: { padding: 16 } }}>
      <div style={{ display: 'flex', justifyContent: 'space-between', gap: 12, marginBottom: 16, flexWrap: 'wrap' }}>
        <Typography.Text type="secondary">{t('inv.warehouseHelp')}</Typography.Text>
        {manage && (
          <Button type="primary" icon={<PlusOutlined />} onClick={() => setEditing({ is_active: true })}>
            {t('inv.newWarehouse')}
          </Button>
        )}
      </div>
      <Table
        rowKey="id"
        size="middle"
        loading={isFetching}
        dataSource={data}
        pagination={false}
        scroll={{ x: 'max-content' }}
        columns={[
          {
            title: t('common.name'),
            dataIndex: 'name',
            render: (v, r) => (
              <>
                <Space size={4}>
                  {v}
                  {!r.is_active && <StatusTag status="inactive" />}
                </Space>
                {r.address && <div style={{ fontSize: 12, color: '#607D8B' }}>{r.address}</div>}
              </>
            ),
          },
          { title: t('common.type'), dataIndex: 'type', render: (v) => <Tag color={v === 'store' ? 'blue' : 'cyan'}>{t(`inv.warehouseTypes.${v}`)}</Tag> },
          { title: t('profile.branch'), dataIndex: 'branch', render: (v) => v || t('common.allBranches') },
          { title: t('inv.itemCount'), dataIndex: 'items', align: 'right' },
          { title: t('inv.stockValue'), dataIndex: 'value', align: 'right', render: (v) => money(v) },
          manage && {
            title: '',
            key: 'a',
            align: 'right',
            render: (_, r) => <Button type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setEditing(r)} />,
          },
        ].filter(Boolean)}
      />
      {editing && (
        <InvDrawer
          title={editing.id ? t('inv.editWarehouse') : t('inv.newWarehouse')}
          initialValues={editing}
          onClose={() => setEditing(null)}
          onSubmit={(v) => (editing.id ? api.put(`/studio/inventory/warehouses/${editing.id}`, { ...editing, ...v }) : api.post('/studio/inventory/warehouses', v))}
        >
          <Form.Item name="name" label={t('common.name')} rules={[{ required: true }]}>
            <Input maxLength={100} disabled={editing.type === 'technician'} />
          </Form.Item>
          {!user?.branch_id && editing.type !== 'technician' && (
            <Form.Item name="branch_id" label={t('profile.branch')} extra={t('inv.branchHelp')}>
              <Select allowClear options={branches.map((b) => ({ value: b.id, label: b.name }))} />
            </Form.Item>
          )}
          {editing.type !== 'technician' && (
            <Form.Item name="address" label={t('inv.address')}>
              <Input maxLength={255} />
            </Form.Item>
          )}
          {editing.id && (
            <Form.Item name="is_active" label={t('common.status')} valuePropName="checked">
              <Switch checkedChildren={t('status.active')} unCheckedChildren={t('status.inactive')} />
            </Form.Item>
          )}
        </InvDrawer>
      )}
    </Card>
  )
}

// Studio → ইনভেন্টরি → প্রোডাক্ট: প্রোডাক্ট, ক্যাটাগরি ও গুদাম
export default function Products() {
  const { t } = useTranslation()
  const [tab, setTab] = useState('products')
  return (
    <>
      <PageHeader title={t('menu.invProducts')} />
      <Tabs
        activeKey={tab}
        onChange={setTab}
        destroyOnHidden
        items={[
          { key: 'products', label: t('inv.products'), children: <ProductsTab /> },
          { key: 'categories', label: t('inv.categories'), children: <CategoriesTab /> },
          { key: 'warehouses', label: t('inv.warehouses'), children: <WarehousesTab /> },
        ]}
      />
    </>
  )
}
