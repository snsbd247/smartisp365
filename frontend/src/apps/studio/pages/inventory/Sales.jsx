import { useState } from 'react'
import { Alert, Button, DatePicker, Descriptions, Drawer, Form, Input, InputNumber, Radio, Select, Space, Table, Tag, Typography } from 'antd'
import { CloseCircleOutlined, PlusOutlined, PrinterOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import CustomerSearchSelect from '@/components/CustomerSearchSelect'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import MoneyAccountField from '@/components/MoneyAccountField'
import PageHeader from '@/components/PageHeader'
import PrintDoc from '@/components/PrintDoc'
import RowActions from '@/components/RowActions'
import StatusTag from '@/components/StatusTag'
import { useFilters } from '@/hooks/useFilters'
import { actionsColumn } from '@/utils/actionsColumn'
import { money } from '@/utils/money'
import { rangeOf } from '@/utils/range'
import CustomerCell from '../billing/CustomerCell'
import ReasonDrawer from '../billing/ReasonDrawer'
import { InvDrawer, LinesTotal, ProductLines, Qty, ServiceField, WarehouseField } from './shared'
import { linesPayload, PAY_METHODS, useInventoryOptions } from './utils'

const day = (d) => d?.format('YYYY-MM-DD')

export function SaleDrawer({ customer, onClose }) {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  return (
    <InvDrawer
      title={t('inv.newSale')}
      size={600}
      submitText={t('inv.saleSubmit')}
      initialValues={{ buyer: 'customer', customer_service_id: customer?.services?.length === 1 ? customer.services[0].id : undefined, date: dayjs(), method: 'cash', discount: 0, items: [{}] }}
      onClose={onClose}
      onSubmit={({ buyer, ...v }) =>
        api.post('/studio/inventory/sales', {
          ...v,
          customer_id: customer ? customer.id : buyer === 'customer' ? v.customer_id : undefined,
          buyer_name: buyer === 'walk_in' ? v.buyer_name : undefined,
          buyer_mobile: buyer === 'walk_in' ? v.buyer_mobile : undefined,
          date: day(v.date),
          paid: v.paid ?? 0,
          items: linesPayload(v.items, options?.products, 'pick'),
        })
      }
    >
      <SaleFields customer={customer} />
    </InvDrawer>
  )
}

function SaleFields({ customer }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const { data: options } = useInventoryOptions()
  const [picked, setPicked] = useState(null)
  const buyer = Form.useWatch('buyer', form)
  const warehouseId = Form.useWatch('warehouse_id', form)
  const discount = Form.useWatch('discount', form)
  const items = Form.useWatch('items', form) ?? []
  const total = linesPayload(items, options?.products, 'pick').reduce((s, r) => s + Number(r.quantity || 0) * Number(r.unit_price || 0), 0) - Number(discount || 0)
  const paid = Form.useWatch('paid', form)
  const due = Math.max(0, total - Number(paid || 0))
  return (
    <>
      {!customer && (
        <Form.Item name="buyer" label={t('inv.buyer')}>
          <Radio.Group
            optionType="button"
            options={[
              { value: 'customer', label: t('inv.buyerCustomer') },
              { value: 'walk_in', label: t('inv.buyerWalkIn') },
            ]}
          />
        </Form.Item>
      )}
      {!customer && buyer === 'customer' && (
        <Form.Item name="customer_id" label={t('ticket.customer')} rules={[{ required: true }]}>
          <CustomerSearchSelect
            onChange={(id, c) => {
              setPicked(c)
              form.setFieldValue('customer_service_id', c?.services?.length === 1 ? c.services[0].id : undefined)
            }}
          />
        </Form.Item>
      )}
      {(customer || buyer === 'customer') && <ServiceField services={(customer ?? picked)?.services} />}
      {buyer === 'walk_in' && (
        <Space.Compact block>
          <Form.Item name="buyer_name" label={t('common.name')} rules={[{ required: true }]} style={{ width: '50%' }}>
            <Input maxLength={100} />
          </Form.Item>
          <Form.Item name="buyer_mobile" label={t('login.mobile')} style={{ width: '50%' }}>
            <Input maxLength={20} />
          </Form.Item>
        </Space.Compact>
      )}
      <Space.Compact block>
        <WarehouseField
          style={{ width: '50%' }}
          onChange={() => form.setFieldValue('items', (form.getFieldValue('items') ?? []).map((r) => ({ ...r, serial_ids: undefined })))}
        />
        <Form.Item name="date" label={t('inv.date')} rules={[{ required: true }]} style={{ width: '50%' }}>
          <DatePicker format="DD-MM-YYYY" style={{ width: '100%' }} disabledDate={(d) => d.isAfter(dayjs(), 'day')} />
        </Form.Item>
      </Space.Compact>
      <ProductLines products={options?.products} price="unit_price" priceLabel="sale" serialMode="pick" warehouseId={warehouseId} />
      <Space.Compact block>
        <Form.Item name="discount" label={t('inv.discount')} style={{ width: '33%' }}>
          <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
        </Form.Item>
        <Form.Item name="paid" label={t('inv.paidNow')} style={{ width: '34%' }}>
          <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
        </Form.Item>
        <Form.Item name="method" label={t('bill.method')} style={{ width: '33%' }}>
          <Select options={PAY_METHODS.map((m) => ({ value: m, label: t(`inv.methods.${m}`) }))} />
        </Form.Item>
      </Space.Compact>
      {paid > 0 && <MoneyAccountField label={t('acc.toAccount')} />}
      <LinesTotal products={options?.products} serialMode="pick" discount={discount} />
      {due > 0 && (
        <Alert
          type={buyer === 'walk_in' ? 'error' : 'info'}
          showIcon
          style={{ marginBottom: 16 }}
          title={buyer === 'walk_in' ? t('inv.walkInMustPay') : t('inv.dueToBill', { amount: money(due) })}
        />
      )}
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </>
  )
}

function SaleView({ id, start = false, onClose }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [cancelling, setCancelling] = useState(start) // start = তালিকা থেকে সরাসরি বাতিল
  const { data: s } = useQuery({ queryKey: ['studio', 'inventory-sale', id], queryFn: async () => (await api.get(`/studio/inventory/sales/${id}`)).data.data })
  const [printing, setPrinting] = useState(false)
  return (
    <Drawer
      open
      size={640}
      title={s?.sale_no ?? t('inv.sale')}
      onClose={onClose}
      extra={
        s && (
          <Space>
            <Button icon={<PrinterOutlined />} onClick={() => setPrinting(true)}>
              {t('common.print')}
            </Button>
            {can('inventory.manage') && s.status === 'completed' && (
              <Button danger icon={<CloseCircleOutlined />} onClick={() => setCancelling(true)}>
                {t('inv.cancelSale')}
              </Button>
            )}
          </Space>
        )
      }
    >
      {s && (
        <>
          {s.status === 'cancelled' && <Alert type="warning" showIcon style={{ marginBottom: 16 }} title={t('inv.saleCancelled', { reason: s.cancel_reason })} />}
          <Descriptions
            size="small"
            column={{ xs: 1, md: 2 }}
            style={{ marginBottom: 16 }}
            items={[
              { key: 'b', label: t('inv.buyer'), children: s.customer ? <CustomerCell customer={s.customer} /> : [s.buyer_name, s.buyer_mobile].filter(Boolean).join(' · ') },
              { key: 'd', label: t('inv.date'), children: <DateText value={s.date} withTime={false} /> },
              { key: 'w', label: t('inv.warehouse'), children: s.warehouse?.name },
              { key: 'by', label: t('inv.by'), children: s.by || '—' },
              { key: 'st', label: t('inv.subtotal'), children: money(s.subtotal) },
              { key: 'dc', label: t('inv.discount'), children: money(s.discount) },
              { key: 't', label: t('inv.total'), children: <strong>{money(s.total)}</strong> },
              { key: 'p', label: t('inv.paidNow'), children: `${money(s.paid)}${s.method ? ` · ${t(`inv.methods.${s.method}`)}` : ''}` },
              { key: 'du', label: t('inv.dueOnBill'), children: s.invoice ? <Space size={4}>{money(s.due)}<Tag>{s.invoice.number}</Tag><StatusTag status={s.invoice.status} /></Space> : money(s.due) },
              { key: 'pr', label: t('inv.profit'), children: money(s.profit) },
              s.note && { key: 'n', label: t('inv.note'), children: s.note },
            ].filter(Boolean)}
          />
          <Table
            rowKey="id"
            size="small"
            pagination={false}
            dataSource={s.items}
            columns={[
              { title: t('inv.product'), dataIndex: ['product', 'name'], render: (v, r) => <>{v}{r.serial && <div style={{ fontSize: 12, color: '#607D8B' }}>{[r.serial.serial, r.serial.mac].filter(Boolean).join(' · ')}</div>}</> },
              { title: t('inv.quantity'), dataIndex: 'quantity', align: 'right', render: (v, r) => <Qty value={v} unit={r.product?.unit} /> },
              { title: t('inv.salePrice'), dataIndex: 'unit_price', align: 'right', render: (v) => money(v) },
              { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => money(v) },
            ]}
          />
        </>
      )}
      {printing && <SaleMemo id={id} onClose={() => setPrinting(false)} />}
      {s && cancelling && (
        <ReasonDrawer
          title={t('inv.cancelSale')}
          help={t('inv.cancelSaleHelp')}
          request={(v) => api.post(`/studio/inventory/sales/${s.id}/cancel`, v)}
          onClose={() => setCancelling(false)}
        />
      )}
    </Drawer>
  )
}

// ক্যাশ মেমো
function SaleMemo({ id, onClose }) {
  const { t } = useTranslation()
  return (
    <PrintDoc
      title={t('inv.saleMemo')}
      url={`/studio/inventory/sales/${id}`}
      onClose={onClose}
      build={(s) => ({
        rows: [
          [t('inv.saleNo'), s.sale_no, true],
          [t('inv.date'), <DateText key="d" value={s.date} withTime={false} />],
          [t('inv.buyer'), s.customer ? `${s.customer.name} (${s.customer.code})` : s.buyer_name],
          [t('login.mobile'), s.customer?.mobile ?? s.buyer_mobile],
          s.status === 'cancelled' && [t('common.status'), t('inv.saleStatus.cancelled'), true],
        ],
        columns: [
          { title: '#', render: (_, i) => i + 1 },
          { title: t('inv.product'), render: (i) => <>{i.product?.name}{i.serial && <div style={{ fontSize: 12 }}>{[i.serial.serial, i.serial.mac].filter(Boolean).join(' · ')}</div>}</> },
          { title: t('inv.quantity'), num: true, render: (i) => <Qty value={i.quantity} unit={i.product?.unit} /> },
          { title: t('inv.salePrice'), num: true, render: (i) => money(i.unit_price) },
          { title: t('bill.amount'), num: true, render: (i) => money(i.amount) },
        ],
        lines: s.items,
        totals: [s.discount > 0 && [t('inv.discount'), `− ${money(s.discount)}`], [t('inv.total'), money(s.total), true], [t('inv.paidNow'), money(s.paid)], s.due > 0 && [t('bill.due'), money(s.due), true]],
        note: s.note,
      })}
    />
  )
}

export function SalesTable({ customerId, toolbarExtra }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [printing, setPrinting] = useState(null)
  const [filters, setFilters, view] = useFilters(customerId ? null : 'sales', customerId ? { customer_id: customerId } : {})
  const [viewing, setViewing] = useState(null)
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  return (
    <>
      <DataTable
        url="/studio/inventory/sales"
        queryKey={['studio', 'inventory-sales']}
        filters={filters}
        view={view}
        onRow={(r) => ({ onClick: () => setViewing({ id: r.id }), style: { cursor: 'pointer' } })}
        columns={[
          { title: t('inv.saleNo'), dataIndex: 'sale_no', render: (v, r) => <><strong>{v}</strong><div style={{ fontSize: 12, color: '#607D8B' }}><DateText value={r.date} withTime={false} /></div></> },
          !customerId && {
            title: t('inv.buyer'),
            key: 'buyer',
            render: (_, r) => (r.customer ? <CustomerCell customer={r.customer} /> : <>{r.buyer_name}<div style={{ fontSize: 12 }}>{r.buyer_mobile}</div></>),
          },
          {
            title: t('inv.products'),
            dataIndex: 'items',
            render: (items) => (
              <Typography.Paragraph ellipsis={{ rows: 2 }} style={{ margin: 0, maxWidth: 260 }}>
                {items.map((i) => i.product?.name).join(', ')}
              </Typography.Paragraph>
            ),
          },
          { title: t('inv.total'), dataIndex: 'total', align: 'right', render: (v) => money(v) },
          { title: t('inv.paidNow'), dataIndex: 'paid', align: 'right', render: (v) => money(v) },
          { title: t('inv.dueOnBill'), dataIndex: 'due', align: 'right', render: (v) => (v > 0 ? money(v) : '—') },
          { title: t('inv.profit'), dataIndex: 'profit', align: 'right', render: (v) => money(v) },
          { title: t('common.status'), dataIndex: 'status', render: (v) => <StatusTag status={v === 'completed' ? 'paid' : 'cancelled'} label={t(`inv.saleStatus.${v}`)} /> },
          actionsColumn(t, (r) => (
            <RowActions
              onView={() => setViewing({ id: r.id })}
              onPrint={() => setPrinting(r.id)}
              more={[can('inventory.manage') && r.status === 'completed' && { key: 'cancel', label: t('inv.cancelSale'), danger: true, onClick: () => setViewing({ id: r.id, start: true }) }]}
            />
          )),
        ].filter(Boolean)}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('inv.searchSale')} style={{ width: 220 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 150 }}
              value={filters.status}
              onChange={(status) => set({ status })}
              options={['completed', 'cancelled'].map((value) => ({ value, label: t(`inv.saleStatus.${value}`) }))}
            />
            <DatePicker.RangePicker format="DD-MM-YYYY" value={rangeOf(filters)} onChange={(r) => set({ from: day(r?.[0]), to: day(r?.[1]) })} />
            <div style={{ flex: 1 }} />
            {toolbarExtra}
          </>
        }
      />
      {printing && <SaleMemo id={printing} onClose={() => setPrinting(null)} />}
      {viewing && <SaleView {...viewing} onClose={() => setViewing(null)} />}
    </>
  )
}

// Studio → ইনভেন্টরি → বিক্রি: কাস্টমার বা বাইরের ক্রেতার কাছে মাল বিক্রি, বাকি টাকা কাস্টমারের বিলে
export default function Sales() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [creating, setCreating] = useState(false)
  return (
    <>
      <PageHeader title={t('menu.invSales')} />
      <SalesTable
        toolbarExtra={
          can('inventory.manage') && (
            <Button type="primary" icon={<PlusOutlined />} onClick={() => setCreating(true)}>
              {t('inv.newSale')}
            </Button>
          )
        }
      />
      {creating && <SaleDrawer onClose={() => setCreating(false)} />}
    </>
  )
}
