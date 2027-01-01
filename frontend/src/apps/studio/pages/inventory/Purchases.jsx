import { useState } from 'react'
import { Button, Card, Checkbox, DatePicker, Descriptions, Drawer, Form, Input, InputNumber, Select, Space, Table, Tabs, Tag, Typography } from 'antd'
import { CloseCircleOutlined, DollarOutlined, EditOutlined, InboxOutlined, PlusOutlined, PrinterOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import PrintDoc from '@/components/PrintDoc'
import RowActions from '@/components/RowActions'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import { rangeOf } from '@/utils/range'
import ReasonDrawer from '../billing/ReasonDrawer'
import { InvDrawer, LinesTotal, ProductLines, Qty, WarehouseField } from './shared'
import { linesPayload, parseSerials, useInventoryOptions } from './utils'
import { PayDrawer, VendorsTab } from './Vendors'

const PO_STATUSES = ['ordered', 'partial', 'received', 'cancelled']
const PO_COLORS = { ordered: 'gold', partial: 'processing', received: 'success', cancelled: 'default' }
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
      <Space.Compact block>
        <Form.Item name="vendor_bill_no" label={t('inv.vendorBillNo')} style={{ width: '50%' }}>
          <Input maxLength={50} />
        </Form.Item>
        <Form.Item name="supplier_challan_no" label={t('acc.supplierChallan')} style={{ width: '50%' }}>
          <Input maxLength={40} />
        </Form.Item>
      </Space.Compact>
      <Form.Item name="vat_amount" label={t('acc.vatAmount')} extra={t('acc.vatAmountHelp')}>
        <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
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

function OrderView({ id, start = null, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [action, setAction] = useState(start) // print / edit / receive / pay / cancel; start = তালিকা থেকে সরাসরি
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
        o && (
          <Space wrap>
            <Button icon={<PrinterOutlined />} onClick={() => setAction('print')}>{t('common.print')}</Button>
            {manage && o.status === 'ordered' && <Button icon={<EditOutlined />} onClick={() => setAction('edit')}>{t('common.edit')}</Button>}
            {manage && open && <Button type="primary" icon={<InboxOutlined />} onClick={() => setAction('receive')}>{t('inv.receive')}</Button>}
            {manage && o.received_total > o.paid && <Button icon={<DollarOutlined />} onClick={() => setAction('pay')}>{t('inv.pay')}</Button>}
            {manage && open && <Button danger icon={<CloseCircleOutlined />} onClick={() => setAction('cancel')}>{t(o.status === 'ordered' ? 'inv.cancelOrder' : 'inv.closeOrder')}</Button>}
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
      {o && action === 'edit' && <OrderDrawer order={o} onClose={() => setAction(null)} />}
      {o && action === 'receive' && <ReceiveDrawer order={o} onClose={() => setAction(null)} />}
      {o && action === 'pay' && <PayDrawer vendor={{ ...o.vendor, balance: o.received_total - o.paid }} order={o} onClose={() => setAction(null)} />}
      {action === 'print' && <OrderPrint id={id} onClose={() => setAction(null)} />}
      {o && action === 'cancel' && (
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

function OrderPrint({ id, onClose }) {
  const { t } = useTranslation()
  return (
    <PrintDoc
      title={t('inv.orderTitle')}
      url={`/studio/inventory/purchases/${id}`}
      onClose={onClose}
      signs={[t('inv.vendorSign'), t('cust.companySign')]}
      build={(o) => ({
        rows: [
          [t('inv.poNo'), o.po_no, true],
          [t('inv.date'), <DateText key="d" value={o.date} withTime={false} />],
          [t('inv.vendor'), o.vendor?.name],
          [t('login.mobile'), o.vendor?.mobile],
          [t('inv.vendorBillNo'), o.vendor_bill_no],
          [t('inv.warehouse'), o.warehouse?.name],
          [t('common.status'), t(`inv.poStatus.${o.status}`)],
        ],
        columns: [
          { title: '#', render: (_, i) => i + 1 },
          { title: t('inv.product'), render: (i) => i.product?.name },
          { title: t('inv.ordered'), num: true, render: (i) => <Qty value={i.quantity} unit={i.product?.unit} /> },
          { title: t('inv.received'), num: true, render: (i) => <Qty value={i.received_qty} unit={i.product?.unit} /> },
          { title: t('inv.unitCost'), num: true, render: (i) => money(i.unit_price) },
          { title: t('bill.amount'), num: true, render: (i) => money(i.amount) },
        ],
        lines: o.items,
        totals: [[t('inv.orderTotal'), money(o.total), true], o.paid > 0 && [t('inv.paidValue'), money(o.paid)]],
        note: o.note,
      })}
    />
  )
}

function OrdersTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const { data: options } = useInventoryOptions()
  const [filters, setFilters, view] = useFilters('purchases')
  const [viewing, setViewing] = useState(null)
  const [creating, setCreating] = useState(false)
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  return (
    <>
      <DataTable
        url="/studio/inventory/purchases"
        queryKey={['studio', 'inventory-purchases']}
        filters={filters}
        view={view}
        onRow={(r) => ({ onClick: () => setViewing({ id: r.id }), style: { cursor: 'pointer' } })}
        columns={[
          { title: t('inv.poNo'), dataIndex: 'po_no', render: (v, r) => <><strong>{v}</strong><div style={{ fontSize: 12, color: '#607D8B' }}><DateText value={r.date} withTime={false} /></div></> },
          { title: t('inv.vendor'), dataIndex: ['vendor', 'name'], render: (v, r) => <>{v}{r.vendor_bill_no && <div style={{ fontSize: 12, color: '#607D8B' }}>{t('inv.billNoShort')}: {r.vendor_bill_no}</div>}</> },
          { title: t('common.status'), dataIndex: 'status', render: (v) => <Tag color={PO_COLORS[v]}>{t(`inv.poStatus.${v}`)}</Tag> },
          { title: t('inv.orderTotal'), dataIndex: 'total', align: 'right', render: (v) => money(v) },
          { title: t('inv.receivedValue'), dataIndex: 'received_total', align: 'right', render: (v) => money(v) },
          { title: t('inv.paidValue'), dataIndex: 'paid', align: 'right', render: (v) => money(v) },
          { title: t('inv.warehouse'), dataIndex: ['warehouse', 'name'] },
          actionsColumn(t, (r) => {
            const manage = can('inventory.manage')
            const open = ['ordered', 'partial'].includes(r.status)
            const go = (start) => () => setViewing({ id: r.id, start })
            return (
              <RowActions
                onView={go(null)}
                onEdit={manage && r.status === 'ordered' && go('edit')}
                onPrint={go('print')}
                more={[
                  manage && open && { key: 'receive', label: t('inv.receive'), onClick: go('receive') },
                  manage && r.received_total > r.paid && { key: 'pay', label: t('inv.pay'), onClick: go('pay') },
                  manage && open && { key: 'cancel', label: t(r.status === 'ordered' ? 'inv.cancelOrder' : 'inv.closeOrder'), danger: true, onClick: go('cancel') },
                ]}
              />
            )
          }),
        ]}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('inv.searchOrder')} style={{ width: 220 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 150 }}
              value={filters.status}
              onChange={(status) => set({ status })}
              options={PO_STATUSES.map((value) => ({ value, label: t(`inv.poStatus.${value}`) }))}
            />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('inv.vendor')}
              style={{ width: 200 }}
              value={filters.vendor_id}
              onChange={(vendor_id) => set({ vendor_id })}
              options={(options?.vendors ?? []).map((v) => ({ value: v.id, label: v.name }))}
            />
            <DatePicker.RangePicker format="DD-MM-YYYY" value={rangeOf(filters)} onChange={(r) => set({ from: day(r?.[0]), to: day(r?.[1]) })} />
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
      {viewing && <OrderView {...viewing} onClose={() => setViewing(null)} />}
    </>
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
