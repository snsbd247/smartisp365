import { useState } from 'react'
import { Alert, Button, Card, Checkbox, DatePicker, Descriptions, Drawer, Form, Input, InputNumber, Modal, Select, Space, Switch, Table, Tabs, Tag, Typography } from 'antd'
import { BookOutlined, CloseCircleOutlined, DollarOutlined, EditOutlined, InboxOutlined, PlusOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'
import ReasonDrawer from '../billing/ReasonDrawer'
import { InvDrawer, LinesTotal, ProductLines, Qty, WarehouseField } from './shared'
import { linesPayload, parseSerials, PAY_METHODS, useInventoryOptions } from './utils'

const PO_STATUSES = ['ordered', 'partial', 'received', 'cancelled']
const PO_COLORS = { ordered: 'gold', partial: 'processing', received: 'success', cancelled: 'default' }
const VENDOR_TYPES = ['equipment', 'bandwidth', 'service', 'other']
const day = (d) => d?.format('YYYY-MM-DD')

function OrderDrawer({ order, onClose }) {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  const editing = !!order?.id
  return (
    <InvDrawer
      title={editing ? t('inv.editOrder', { no: order.po_no }) : t('inv.newOrder')}
      size={600}
      initialValues={
        editing
          ? { ...order, vendor_id: order.vendor?.id, warehouse_id: order.warehouse?.id, date: dayjs(order.date), items: order.items.map((i) => ({ product_id: i.product.id, quantity: i.quantity, unit_price: i.unit_price })) }
          : { date: dayjs(), receive_now: true, items: [{}] }
      }
      onClose={onClose}
      onSubmit={(v) => {
        const body = { ...v, date: day(v.date), items: linesPayload(v.items, options?.products, v.receive_now ? 'enter' : null) }
        return editing ? api.put(`/studio/inventory/purchases/${order.id}`, body) : api.post('/studio/inventory/purchases', body)
      }}
    >
      <OrderFields editing={editing} />
    </InvDrawer>
  )
}

function OrderFields({ editing }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const { data: options } = useInventoryOptions()
  const receiveNow = Form.useWatch('receive_now', form)
  return (
    <>
      <Form.Item name="vendor_id" label={t('inv.vendor')} rules={[{ required: true }]}>
        <Select showSearch={{ optionFilterProp: 'label' }} options={(options?.vendors ?? []).map((v) => ({ value: v.id, label: v.name }))} />
      </Form.Item>
      <Space.Compact block>
        <WarehouseField type="store" style={{ width: '50%' }} />
        <Form.Item name="date" label={t('inv.date')} rules={[{ required: true }]} style={{ width: '50%' }}>
          <DatePicker format="DD-MM-YYYY" style={{ width: '100%' }} disabledDate={(d) => d.isAfter(dayjs(), 'day')} />
        </Form.Item>
      </Space.Compact>
      <Form.Item name="vendor_bill_no" label={t('inv.vendorBillNo')}>
        <Input maxLength={50} />
      </Form.Item>
      {!editing && (
        <Form.Item name="receive_now" valuePropName="checked" extra={t('inv.receiveNowHelp')}>
          <Checkbox>{t('inv.receiveNow')}</Checkbox>
        </Form.Item>
      )}
      <ProductLines products={options?.products} price="unit_price" serialMode={receiveNow && !editing ? 'enter' : null} />
      <LinesTotal products={options?.products} serialMode={receiveNow && !editing ? 'enter' : null} />
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </>
  )
}

function ReceiveDrawer({ order, onClose }) {
  const { t } = useTranslation()
  const open = order.items.filter((i) => i.remaining > 0)
  return (
    <InvDrawer
      title={t('inv.receiveTitle', { no: order.po_no })}
      size={560}
      submitText={t('inv.receiveSubmit')}
      initialValues={{ date: dayjs(), items: open.map((i) => ({ item_id: i.id, quantity: i.product?.track_serial ? undefined : i.remaining })) }}
      onClose={onClose}
      onSubmit={(v) =>
        api.post(`/studio/inventory/purchases/${order.id}/receive`, {
          date: day(v.date),
          items: v.items
            .map((row, k) => {
              if (!open[k].product?.track_serial) return { item_id: row.item_id, quantity: row.quantity || 0 }
              const serials = parseSerials(row.serials_text)
              return { item_id: row.item_id, quantity: serials.length, serials }
            })
            .filter((row) => row.quantity > 0),
        })
      }
    >
      <Form.Item name="date" label={t('inv.receiveDate')} rules={[{ required: true }]}>
        <DatePicker format="DD-MM-YYYY" style={{ width: '100%' }} disabledDate={(d) => d.isAfter(dayjs(), 'day')} />
      </Form.Item>
      <Form.List name="items">
        {(fields) =>
          fields.map((field, k) => {
            const item = open[k]
            return (
              <Card key={field.key} size="small" style={{ marginBottom: 12 }} title={item.product?.name}>
                <Form.Item name={[field.name, 'item_id']} hidden>
                  <Input />
                </Form.Item>
                <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
                  {t('inv.remaining')}: <Qty value={item.remaining} unit={item.product?.unit} />
                </Typography.Paragraph>
                {item.product?.track_serial ? (
                  <Form.Item name={[field.name, 'serials_text']} extra={t('inv.serialsHelp')} style={{ marginBottom: 0 }}>
                    <Input.TextArea rows={3} placeholder="ZTEG1A2B3C4D, AA:BB:CC:DD:EE:01" />
                  </Form.Item>
                ) : (
                  <Form.Item name={[field.name, 'quantity']} label={t('inv.receivedNow')} style={{ marginBottom: 0 }}>
                    <InputNumber min={0} max={item.remaining} style={{ width: '100%' }} />
                  </Form.Item>
                )}
              </Card>
            )
          })
        }
      </Form.List>
    </InvDrawer>
  )
}

function PayDrawer({ vendor, order, onClose }) {
  const { t } = useTranslation()
  return (
    <InvDrawer
      title={t('inv.payVendor', { name: vendor.name })}
      initialValues={{ date: dayjs(), method: 'cash', amount: order ? Math.max(0, order.received_total - order.paid) || undefined : vendor.balance > 0 ? vendor.balance : undefined }}
      onClose={onClose}
      submitText={t('inv.paySubmit')}
      onSubmit={(v) => api.post(`/studio/inventory/vendors/${vendor.id}/payments`, { ...v, date: day(v.date), purchase_order_id: order?.id })}
    >
      <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('inv.vendorBalance', { amount: money(vendor.balance) })} />
      <Form.Item name="amount" label={t('bill.amount')} rules={[{ required: true }]}>
        <InputNumber min={1} prefix="৳" style={{ width: '100%' }} />
      </Form.Item>
      <Space.Compact block>
        <Form.Item name="method" label={t('bill.method')} style={{ width: '50%' }}>
          <Select options={PAY_METHODS.map((m) => ({ value: m, label: t(`inv.methods.${m}`) }))} />
        </Form.Item>
        <Form.Item name="date" label={t('inv.date')} rules={[{ required: true }]} style={{ width: '50%' }}>
          <DatePicker format="DD-MM-YYYY" style={{ width: '100%' }} disabledDate={(d) => d.isAfter(dayjs(), 'day')} />
        </Form.Item>
      </Space.Compact>
      <Form.Item name="reference" label={t('inv.reference')}>
        <Input maxLength={100} placeholder={t('inv.referenceHint')} />
      </Form.Item>
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </InvDrawer>
  )
}

function OrderView({ id, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [action, setAction] = useState(null)
  const { data: o } = useQuery({ queryKey: ['studio', 'inventory-order', id], queryFn: async () => (await api.get(`/studio/inventory/purchases/${id}`)).data.data })
  const manage = can('inventory.manage')
  const open = o && ['ordered', 'partial'].includes(o.status)
  return (
    <Drawer
      open
      size={720}
      title={o ? `${o.po_no} · ${o.vendor?.name}` : t('inv.order')}
      onClose={onClose}
      extra={
        manage &&
        o && (
          <Space wrap>
            {o.status === 'ordered' && <Button icon={<EditOutlined />} onClick={() => setAction('edit')}>{t('common.edit')}</Button>}
            {open && <Button type="primary" icon={<InboxOutlined />} onClick={() => setAction('receive')}>{t('inv.receive')}</Button>}
            {o.received_total > o.paid && <Button icon={<DollarOutlined />} onClick={() => setAction('pay')}>{t('inv.pay')}</Button>}
            {open && <Button danger icon={<CloseCircleOutlined />} onClick={() => setAction('cancel')}>{t(o.status === 'ordered' ? 'inv.cancelOrder' : 'inv.closeOrder')}</Button>}
          </Space>
        )
      }
    >
      {o && (
        <>
          <Descriptions
            size="small"
            column={{ xs: 1, md: 2 }}
            style={{ marginBottom: 16 }}
            items={[
              { key: 's', label: t('common.status'), children: <Tag color={PO_COLORS[o.status]}>{t(`inv.poStatus.${o.status}`)}</Tag> },
              { key: 'd', label: t('inv.date'), children: <DateText value={o.date} withTime={false} /> },
              { key: 'w', label: t('inv.warehouse'), children: o.warehouse?.name },
              { key: 'b', label: t('inv.vendorBillNo'), children: o.vendor_bill_no || '—' },
              { key: 't', label: t('inv.orderTotal'), children: money(o.total) },
              { key: 'r', label: t('inv.receivedValue'), children: money(o.received_total) },
              { key: 'p', label: t('inv.paidValue'), children: money(o.paid) },
              { key: 'by', label: t('inv.by'), children: o.by || '—' },
              o.note && { key: 'n', label: t('inv.note'), children: o.note },
            ].filter(Boolean)}
          />
          <Table
            rowKey="id"
            size="small"
            pagination={false}
            dataSource={o.items}
            scroll={{ x: 'max-content' }}
            columns={[
              { title: t('inv.product'), dataIndex: ['product', 'name'] },
              { title: t('inv.ordered'), dataIndex: 'quantity', align: 'right', render: (v, r) => <Qty value={v} unit={r.product?.unit} /> },
              { title: t('inv.received'), dataIndex: 'received_qty', align: 'right', render: (v, r) => <Qty value={v} unit={r.product?.unit} /> },
              { title: t('inv.unitCost'), dataIndex: 'unit_price', align: 'right', render: (v) => money(v) },
              { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => money(v) },
            ]}
          />
          {o.payments.length > 0 && (
            <>
              <Typography.Title level={5} style={{ marginTop: 24 }}>
                {t('inv.payments')}
              </Typography.Title>
              <Table
                rowKey="id"
                size="small"
                pagination={false}
                dataSource={o.payments}
                columns={[
                  { title: t('inv.date'), dataIndex: 'date', render: (v) => <DateText value={v} withTime={false} /> },
                  { title: t('bill.method'), dataIndex: 'method', render: (v) => t(`inv.methods.${v}`, v) },
                  { title: t('inv.reference'), dataIndex: 'reference', render: (v) => v || '—' },
                  { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => money(v) },
                ]}
              />
            </>
          )}
        </>
      )}
      {action === 'edit' && <OrderDrawer order={o} onClose={() => setAction(null)} />}
      {action === 'receive' && <ReceiveDrawer order={o} onClose={() => setAction(null)} />}
      {action === 'pay' && <PayDrawer vendor={{ ...o.vendor, balance: o.received_total - o.paid }} order={o} onClose={() => setAction(null)} />}
      {action === 'cancel' && (
        <ReasonDrawer
          title={t(o.status === 'ordered' ? 'inv.cancelOrder' : 'inv.closeOrder')}
          help={t(o.status === 'ordered' ? 'inv.cancelHelp' : 'inv.closeHelp')}
          request={(v) => api.post(`/studio/inventory/purchases/${o.id}/cancel`, v)}
          onClose={() => setAction(null)}
        />
      )}
    </Drawer>
  )
}

function OrdersTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data: options } = useInventoryOptions()
  const [filters, setFilters] = useState({})
  const [viewing, setViewing] = useState(null)
  const [creating, setCreating] = useState(false)
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  return (
    <>
      <DataTable
        url="/studio/inventory/purchases"
        queryKey={['studio', 'inventory-purchases']}
        filters={filters}
        onRow={(r) => ({ onClick: () => setViewing(r.id), style: { cursor: 'pointer' } })}
        columns={[
          { title: t('inv.poNo'), dataIndex: 'po_no', render: (v, r) => <><strong>{v}</strong><div style={{ fontSize: 12, color: '#607D8B' }}><DateText value={r.date} withTime={false} /></div></> },
          { title: t('inv.vendor'), dataIndex: ['vendor', 'name'], render: (v, r) => <>{v}{r.vendor_bill_no && <div style={{ fontSize: 12, color: '#607D8B' }}>{t('inv.billNoShort')}: {r.vendor_bill_no}</div>}</> },
          { title: t('common.status'), dataIndex: 'status', render: (v) => <Tag color={PO_COLORS[v]}>{t(`inv.poStatus.${v}`)}</Tag> },
          { title: t('inv.orderTotal'), dataIndex: 'total', align: 'right', render: (v) => money(v) },
          { title: t('inv.receivedValue'), dataIndex: 'received_total', align: 'right', render: (v) => money(v) },
          { title: t('inv.paidValue'), dataIndex: 'paid', align: 'right', render: (v) => money(v) },
          { title: t('inv.warehouse'), dataIndex: ['warehouse', 'name'] },
        ]}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('inv.searchOrder')} style={{ width: 220 }} onSearch={(v) => set({ search: v.trim() })} />
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 150 }}
              onChange={(status) => set({ status })}
              options={PO_STATUSES.map((value) => ({ value, label: t(`inv.poStatus.${value}`) }))}
            />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('inv.vendor')}
              style={{ width: 200 }}
              onChange={(vendor_id) => set({ vendor_id })}
              options={(options?.vendors ?? []).map((v) => ({ value: v.id, label: v.name }))}
            />
            <DatePicker.RangePicker format="DD-MM-YYYY" onChange={(r) => set({ from: day(r?.[0]), to: day(r?.[1]) })} />
            <div style={{ flex: 1 }} />
            {can('inventory.manage') && (
              <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreating(true)}>
                {t('inv.newOrder')}
              </Button>
            )}
          </>
        }
      />
      {creating && <OrderDrawer onClose={() => setCreating(false)} />}
      {viewing && <OrderView id={viewing} onClose={() => setViewing(null)} />}
    </>
  )
}

function VendorDrawer({ vendor, onClose }) {
  const { t } = useTranslation()
  const editing = !!vendor?.id
  return (
    <InvDrawer
      title={editing ? t('inv.editVendor') : t('inv.newVendor')}
      initialValues={editing ? vendor : { type: 'equipment', opening_balance: 0 }}
      onClose={onClose}
      onSubmit={(v) => (editing ? api.put(`/studio/inventory/vendors/${vendor.id}`, v) : api.post('/studio/inventory/vendors', v))}
    >
      <Form.Item name="name" label={t('common.name')} rules={[{ required: true }]}>
        <Input maxLength={150} />
      </Form.Item>
      <Space.Compact block>
        <Form.Item name="mobile" label={t('login.mobile')} style={{ width: '50%' }}>
          <Input maxLength={20} />
        </Form.Item>
        <Form.Item name="type" label={t('common.type')} style={{ width: '50%' }}>
          <Select options={VENDOR_TYPES.map((v) => ({ value: v, label: t(`inv.vendorTypes.${v}`) }))} />
        </Form.Item>
      </Space.Compact>
      <Form.Item name="address" label={t('inv.address')}>
        <Input maxLength={255} />
      </Form.Item>
      {!editing && (
        <Form.Item name="opening_balance" label={t('inv.openingBalance')} extra={t('inv.openingBalanceHelp')}>
          <InputNumber prefix="৳" style={{ width: '100%' }} />
        </Form.Item>
      )}
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
      {editing && (
        <Form.Item name="is_active" label={t('common.status')} valuePropName="checked">
          <Switch checkedChildren={t('status.active')} unCheckedChildren={t('status.inactive')} />
        </Form.Item>
      )}
    </InvDrawer>
  )
}

function LedgerModal({ vendor, onClose }) {
  const { t } = useTranslation()
  return (
    <Modal open width={820} title={t('inv.ledgerTitle', { name: vendor.name })} footer={null} onCancel={onClose}>
      <DataTable
        url={`/studio/inventory/vendors/${vendor.id}/ledger`}
        queryKey={['studio', 'vendor-ledger', vendor.id]}
        summaryFor={(meta) => <Typography.Text strong>{t('inv.vendorBalance', { amount: money(meta.vendor?.balance) })}</Typography.Text>}
        columns={[
          { title: t('inv.date'), dataIndex: 'date', render: (v) => <DateText value={v} withTime={false} /> },
          { title: t('common.type'), dataIndex: 'type', render: (v) => t(`inv.ledgerTypes.${v}`, v) },
          { title: t('inv.note'), dataIndex: 'note', render: (v) => v || '—' },
          { title: t('inv.debit'), dataIndex: 'debit', align: 'right', render: (v) => (v ? money(v) : '') },
          { title: t('inv.credit'), dataIndex: 'credit', align: 'right', render: (v) => (v ? money(v) : '') },
          { title: t('inv.balance'), dataIndex: 'balance_after', align: 'right', render: (v) => money(v) },
        ]}
      />
    </Modal>
  )
}

function VendorsTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [search, setSearch] = useState('')
  const [action, setAction] = useState(null)
  const { data, isFetching } = useQuery({
    queryKey: ['studio', 'inventory-vendors', search],
    queryFn: async () => (await api.get('/studio/inventory/vendors', { params: { filter: { search } } })).data.data,
  })
  const manage = can('inventory.manage')
  return (
    <Card styles={{ body: { padding: 16 } }}>
      <div style={{ display: 'flex', gap: 8, marginBottom: 16, flexWrap: 'wrap' }}>
        <Input.Search allowClear placeholder={t('inv.searchVendor')} style={{ width: 240 }} onSearch={(v) => setSearch(v.trim())} />
        <div style={{ flex: 1 }} />
        {manage && (
          <Button type="primary" icon={<PlusOutlined />} onClick={() => setAction({ type: 'edit', vendor: {} })}>
            {t('inv.newVendor')}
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
                <div style={{ fontSize: 12, color: '#607D8B' }}>{[r.mobile, t(`inv.vendorTypes.${r.type}`)].filter(Boolean).join(' · ')}</div>
              </>
            ),
          },
          { title: t('inv.orders'), dataIndex: 'orders_count', align: 'right' },
          {
            title: t('inv.payableNow'),
            dataIndex: 'balance',
            align: 'right',
            render: (v) => <Typography.Text type={v > 0 ? 'danger' : v < 0 ? 'success' : undefined}>{money(v)}</Typography.Text>,
          },
          {
            title: '',
            key: 'a',
            align: 'right',
            render: (_, r) => (
              <Space size={0}>
                <Button type="text" icon={<BookOutlined />} onClick={() => setAction({ type: 'ledger', vendor: r })}>
                  {t('inv.ledger')}
                </Button>
                {manage && (
                  <>
                    <Button type="text" icon={<DollarOutlined />} onClick={() => setAction({ type: 'pay', vendor: r })}>
                      {t('inv.pay')}
                    </Button>
                    <Button type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setAction({ type: 'edit', vendor: r })} />
                  </>
                )}
              </Space>
            ),
          },
        ]}
      />
      {action?.type === 'edit' && <VendorDrawer vendor={action.vendor} onClose={() => setAction(null)} />}
      {action?.type === 'pay' && <PayDrawer vendor={action.vendor} onClose={() => setAction(null)} />}
      {action?.type === 'ledger' && <LedgerModal vendor={action.vendor} onClose={() => setAction(null)} />}
    </Card>
  )
}

// Studio → ইনভেন্টরি → পারচেজ: অর্ডার, মাল গ্রহণ, সাপ্লায়ার, পাওনা ও পেমেন্ট
export default function Purchases() {
  const { t } = useTranslation()
  return (
    <>
      <PageHeader title={t('menu.invPurchases')} />
      <Tabs
        destroyOnHidden
        items={[
          { key: 'orders', label: t('inv.orders'), children: <OrdersTab /> },
          { key: 'vendors', label: t('inv.vendors'), children: <VendorsTab /> },
        ]}
      />
    </>
  )
}
