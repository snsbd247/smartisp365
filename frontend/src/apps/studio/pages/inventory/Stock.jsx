import { useState } from 'react'
import { Button, DatePicker, Input, Select, Space, Tabs, Tag } from 'antd'
import { AuditOutlined, ExportOutlined, HddOutlined, HomeOutlined, ImportOutlined, ShopOutlined, ShoppingCartOutlined, StopOutlined, ToolOutlined, WarningOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import CustomerCell from '../billing/CustomerCell'
import { useFilters } from '@/hooks/useFilters'
import Tiles from '@/components/Tiles'
import { money } from '@/utils/money'
import { rangeOf } from '@/utils/range'
import { AdjustDrawer, DamageDrawer, InstallDrawer, OpeningDrawer, TransferDrawer } from './StockDrawers'
import { Qty, WarehouseName } from './shared'
import { MOVEMENT_TYPES, SERIAL_COLORS, SERIAL_STATUSES, useInventoryOptions, warehouseOptions } from './utils'

export function InventorySummary() {
  const { t } = useTranslation()
  const { data } = useQuery({
    queryKey: ['studio', 'inventory-summary'],
    queryFn: async () => (await api.get('/studio/inventory/summary')).data.data,
  })
  return (
    <Tiles
      min={180}
      items={[
        { label: t('inv.storeValue'), value: data && money(data.store_value), icon: HomeOutlined, color: 'blue' },
        { label: t('inv.technicianValue'), value: data && money(data.technician_value), icon: ToolOutlined, color: 'purple' },
        { label: t('inv.lowCount'), value: data?.low_count, tone: data?.low_count > 0 ? 'bad' : '', icon: WarningOutlined, color: 'red' },
        { label: t('inv.monthSales'), value: data && money(data.month_sales), hint: data && `${t('inv.profit')}: ${money(data.month_profit)}`, icon: ShoppingCartOutlined, color: 'green' },
        { label: t('inv.payable'), value: data && money(data.payable), icon: ShopOutlined, color: 'orange' },
        { label: t('inv.devicesInstalled'), value: data?.devices_installed, hint: data?.devices_with_left ? t('inv.devicesWithLeft', { n: data.devices_with_left }) : null, icon: HddOutlined, color: 'grey' },
      ]}
    />
  )
}

function BalancesTab() {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  const [filters, setFilters, view] = useFilters('stock')
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  return (
    <DataTable
      title={t('inv.balances')}
      url="/studio/inventory/stock"
      queryKey={['studio', 'inventory-stock']}
      filters={filters}
      view={view}
      columns={[
        {
          title: t('inv.product'),
          dataIndex: 'product',
          render: (p) => (
            <>
              {p.name}
              {p.category && <div style={{ fontSize: 12, color: '#607D8B' }}>{p.category}</div>}
            </>
          ),
        },
        { title: t('inv.warehouse'), dataIndex: 'warehouse', render: (w) => <WarehouseName warehouse={w} /> },
        { title: t('inv.quantity'), dataIndex: 'quantity', align: 'right', render: (v, r) => <Qty value={v} unit={r.product.unit} /> },
        { title: t('inv.avgCost'), dataIndex: ['product', 'avg_cost'], align: 'right', render: (v) => money(v) },
        { title: t('inv.stockValue'), dataIndex: 'value', align: 'right', render: (v) => money(v) },
      ]}
      toolbar={
        <>
          <Input.Search allowClear placeholder={t('inv.searchProduct')} style={{ width: 220 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
          <Select
            allowClear
            showSearch={{ optionFilterProp: 'label' }}
            placeholder={t('inv.warehouse')}
            style={{ width: 200 }}
            value={filters.warehouse_id}
            onChange={(warehouse_id) => set({ warehouse_id })}
            options={warehouseOptions(options?.warehouses)}
          />
          <Select
            allowClear
            placeholder={t('common.type')}
            style={{ width: 160 }}
            value={filters.type}
            onChange={(type) => set({ type })}
            options={['store', 'technician'].map((value) => ({ value, label: t(`inv.warehouseTypes.${value}`) }))}
          />
          <Select
            allowClear
            placeholder={t('inv.category')}
            style={{ width: 160 }}
            value={filters.category_id}
            onChange={(category_id) => set({ category_id })}
            options={(options?.categories ?? []).map((c) => ({ value: c.id, label: c.name }))}
          />
        </>
      }
    />
  )
}

export function MovementsTab({ customerId }) {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  const [filters, setFilters, view] = useFilters(customerId ? null : 'movements', customerId ? { customer_id: customerId } : {})
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  return (
    <DataTable
      title={t('inv.movementsTab')}
      url="/studio/inventory/movements"
      queryKey={['studio', 'inventory-movements']}
      filters={filters}
      view={view}
      columns={[
        { title: t('inv.when'), dataIndex: 'created_at', render: (v, r) => <><DateText value={v} />{r.by && <div style={{ fontSize: 12, color: '#607D8B' }}>{r.by}</div>}</> },
        { title: t('common.type'), dataIndex: 'type', render: (v) => <Tag>{t(`inv.movements.${v}`, v)}</Tag> },
        {
          title: t('inv.product'),
          dataIndex: 'product',
          render: (p, r) => (
            <>
              {p?.name}
              {r.serial && <div style={{ fontSize: 12, color: '#607D8B' }}>{[r.serial.serial, r.serial.mac].filter(Boolean).join(' · ')}</div>}
            </>
          ),
        },
        {
          title: t('inv.warehouse'),
          dataIndex: 'warehouse',
          render: (w, r) => (
            <>
              <WarehouseName warehouse={w} />
              {r.counterpart && (
                <div style={{ fontSize: 12, color: '#607D8B' }}>
                  {r.quantity < 0 ? '→' : '←'} {r.counterpart.name}
                </div>
              )}
            </>
          ),
        },
        {
          title: t('inv.quantity'),
          dataIndex: 'quantity',
          align: 'right',
          render: (v, r) => (
            <span style={{ color: v < 0 ? '#D32F2F' : '#2E7D32' }}>
              {v > 0 ? '+' : ''}
              <Qty value={v} unit={r.product?.unit} />
            </span>
          ),
        },
        { title: t('inv.balanceAfter'), dataIndex: 'balance_after', align: 'right', render: (v, r) => <Qty value={v} unit={r.product?.unit} /> },
        { title: t('menu.customers'), dataIndex: 'customer', render: (c) => (c ? <CustomerCell customer={c} /> : '—') },
        { title: t('inv.note'), dataIndex: 'note', render: (v) => v || '—' },
      ]}
      toolbar={
        <>
          <Input.Search allowClear placeholder={t('inv.searchMovement')} style={{ width: 220 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
          <Select
            allowClear
            placeholder={t('common.type')}
            style={{ width: 170 }}
            value={filters.type}
            onChange={(type) => set({ type })}
            options={MOVEMENT_TYPES.map((value) => ({ value, label: t(`inv.movements.${value}`) }))}
          />
          <Select
            allowClear
            showSearch={{ optionFilterProp: 'label' }}
            placeholder={t('inv.product')}
            style={{ width: 200 }}
            value={filters.product_id}
            onChange={(product_id) => set({ product_id })}
            options={(options?.products ?? []).map((p) => ({ value: p.id, label: p.name }))}
          />
          <Select
            allowClear
            showSearch={{ optionFilterProp: 'label' }}
            placeholder={t('inv.warehouse')}
            style={{ width: 200 }}
            value={filters.warehouse_id}
            onChange={(warehouse_id) => set({ warehouse_id })}
            options={warehouseOptions(options?.warehouses)}
          />
          <DatePicker.RangePicker
            format="DD-MM-YYYY"
            value={rangeOf(filters)}
            onChange={(range) => set({ from: range?.[0]?.format('YYYY-MM-DD'), to: range?.[1]?.format('YYYY-MM-DD') })}
          />
        </>
      }
    />
  )
}

function SerialsTab() {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  const [filters, setFilters, view] = useFilters('serials')
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  return (
    <DataTable
      title={t('inv.serials')}
      url="/studio/inventory/serials"
      queryKey={['studio', 'inventory-serials']}
      filters={filters}
      view={view}
      columns={[
        { title: t('inv.serial'), dataIndex: 'serial', render: (v, r) => <><strong>{v}</strong>{r.mac && <div style={{ fontSize: 12, color: '#607D8B' }}>{r.mac}</div>}</> },
        { title: t('inv.product'), dataIndex: ['product', 'name'] },
        { title: t('common.status'), dataIndex: 'status', render: (v) => <Tag color={SERIAL_COLORS[v]}>{t(`inv.serialStatus.${v}`)}</Tag> },
        { title: t('inv.where'), key: 'where', render: (_, r) => (r.customer ? <CustomerCell customer={r.customer} /> : <WarehouseName warehouse={r.warehouse} />) },
        { title: t('inv.unitCost'), dataIndex: 'unit_cost', align: 'right', render: (v) => (v == null ? '—' : money(v)) },
        { title: t('inv.added'), dataIndex: 'created_at', render: (v) => <DateText value={v} withTime={false} /> },
      ]}
      toolbar={
        <>
          <Input.Search allowClear placeholder={t('inv.searchSerial')} style={{ width: 240 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
          <Select
            allowClear
            placeholder={t('common.status')}
            style={{ width: 150 }}
            value={filters.status}
            onChange={(status) => set({ status })}
            options={SERIAL_STATUSES.map((value) => ({ value, label: t(`inv.serialStatus.${value}`) }))}
          />
          <Select
            allowClear
            showSearch={{ optionFilterProp: 'label' }}
            placeholder={t('inv.product')}
            style={{ width: 200 }}
            value={filters.product_id}
            onChange={(product_id) => set({ product_id })}
            options={(options?.products ?? []).filter((p) => p.track_serial).map((p) => ({ value: p.id, label: p.name }))}
          />
          <Select
            allowClear
            showSearch={{ optionFilterProp: 'label' }}
            placeholder={t('inv.warehouse')}
            style={{ width: 200 }}
            value={filters.warehouse_id}
            onChange={(warehouse_id) => set({ warehouse_id })}
            options={warehouseOptions(options?.warehouses)}
          />
        </>
      }
    />
  )
}

// Studio → ইনভেন্টরি → স্টক: কোথায় কত, মুভমেন্ট, সিরিয়াল; শুরুর স্টক, টেকনিশিয়ানকে দেওয়া, নষ্ট, গুনে মেলানো, লাইনে খরচ
export default function Stock() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [drawer, setDrawer] = useState(null)
  const close = () => setDrawer(null)
  return (
    <>
      <PageHeader
        title={t('menu.invStock')}
        extra={
          can('inventory.manage') && (
            <Space wrap>
              <Button icon={<ImportOutlined />} onClick={() => setDrawer('opening')}>
                {t('inv.opening')}
              </Button>
              <Button type="primary" icon={<ExportOutlined />} onClick={() => setDrawer('transfer')}>
                {t('inv.transfer')}
              </Button>
              <Button icon={<ToolOutlined />} onClick={() => setDrawer('install')}>
                {t('inv.install')}
              </Button>
              <Button icon={<AuditOutlined />} onClick={() => setDrawer('adjust')}>
                {t('inv.adjust')}
              </Button>
              <Button danger icon={<StopOutlined />} onClick={() => setDrawer('damage')}>
                {t('inv.damage')}
              </Button>
            </Space>
          )
        }
      />
      <InventorySummary />
      <Tabs
        destroyOnHidden
        items={[
          { key: 'balances', label: t('inv.balances'), children: <BalancesTab /> },
          { key: 'movements', label: t('inv.movementsTab'), children: <MovementsTab /> },
          { key: 'serials', label: t('inv.serials'), children: <SerialsTab /> },
        ]}
      />
      {drawer === 'opening' && <OpeningDrawer onClose={close} />}
      {drawer === 'transfer' && <TransferDrawer onClose={close} />}
      {drawer === 'install' && <InstallDrawer onClose={close} />}
      {drawer === 'adjust' && <AdjustDrawer onClose={close} />}
      {drawer === 'damage' && <DamageDrawer onClose={close} />}
    </>
  )
}
