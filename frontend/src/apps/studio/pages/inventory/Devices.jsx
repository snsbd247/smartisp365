import { useState } from 'react'
import { Alert, Button, Checkbox, Dropdown, Form, Input, InputNumber, Radio, Select, Space, Switch, Tag, Typography } from 'antd'
import { DollarOutlined, EditOutlined, MoreOutlined, RollbackOutlined, WarningOutlined } from '@ant-design/icons'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import MoneyAccountField from '@/components/MoneyAccountField'
import PageHeader from '@/components/PageHeader'
import { useFilters } from '@/hooks/useFilters'
import { money } from '@/utils/money'
import CustomerCell from '../billing/CustomerCell'
import { InvDrawer, ServiceField, WarehouseField } from './shared'
import { DEVICE_COLORS, OWNERSHIP_COLORS, useInventoryOptions } from './utils'
import { term } from '@/utils/bangla'

export function DeviceCell({ device }) {
  return (
    <>
      {device.product?.name}
      {device.serial && <div style={{ fontSize: 12, color: '#607D8B' }}>{[device.serial.serial, device.serial.mac].filter(Boolean).join(' · ')}</div>}
    </>
  )
}

export function OwnershipTag({ device }) {
  const { t } = useTranslation()
  return (
    <Tag color={OWNERSHIP_COLORS[device.ownership]}>
      {t(`inv.ownerships.${device.ownership}`)}
      {device.ownership === 'rent' && ` · ${money(device.monthly_rent)}`}
    </Tag>
  )
}

// জামানতের টাকা: নগদ ফেরত, বকেয়ার সাথে সমন্বয়, নাকি কেটে রাখা। later = এখন না, পরে ঠিক করা হবে
function DepositFields({ device, later }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const to = Form.useWatch('refund_to', form)
  return (
    <>
      <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('inv.depositHeldAmount', { amount: money(device.deposit) })} />
      <Form.Item name="refund_to" label={t('inv.depositWhat')} rules={later ? [] : [{ required: true, message: t('login.required') }]} extra={to && to !== 'later' && t(`inv.refundToHelp.${to}`)}>
        <Radio.Group
          style={{ display: 'flex', flexDirection: 'column', gap: 8 }}
          options={['cash', 'balance', 'forfeit', later && 'later'].filter(Boolean).map((value) => ({ value, label: t(`inv.refundTo.${value}`) }))}
        />
      </Form.Item>
      {to === 'cash' && <MoneyAccountField required name="refund_account_id" label={t('acc.fromAccount')} />}
    </>
  )
}

// ডিভাইস আগেই ফেরত বা হারানো, জামানতের হিসাব পরে শেষ করা
function DepositDrawer({ device, onClose }) {
  const { t } = useTranslation()
  return (
    <InvDrawer title={t('inv.settleDeposit')} onClose={onClose} onSubmit={(v) => api.post(`/studio/inventory/devices/${device.id}/deposit`, v)}>
      <div style={{ marginBottom: 16 }}>
        <DeviceCell device={device} />
      </div>
      <DepositFields device={device} />
    </InvDrawer>
  )
}

const depositHeld = (device) => device.deposit > 0 && !device.deposit_refunded

function ReturnDrawer({ device, onClose }) {
  const { t } = useTranslation()
  return (
    <InvDrawer
      title={t('inv.returnDevice')}
      submitText={t('inv.returnSubmit')}
      initialValues={{ damaged: false, refund_to: depositHeld(device) ? 'balance' : undefined }}
      onClose={onClose}
      onSubmit={(v) => api.post(`/studio/inventory/devices/${device.id}/return`, { ...v, refund_to: v.refund_to === 'later' ? null : v.refund_to })}
    >
      <div style={{ marginBottom: 16 }}>
        <DeviceCell device={device} />
      </div>
      <WarehouseField label={t('inv.returnTo')} />
      <Form.Item name="damaged" label={t('inv.condition')}>
        <Radio.Group
          optionType="button"
          options={[
            { value: false, label: t('inv.good') },
            { value: true, label: t('inv.damaged') },
          ]}
        />
      </Form.Item>
      {depositHeld(device) && <DepositFields device={device} later />}
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </InvDrawer>
  )
}

function EditDrawer({ device, services = [], onClose }) {
  const { t } = useTranslation()
  return (
    <InvDrawer
      title={t('inv.editDevice')}
      initialValues={{ ...device, deposit: device.deposit || undefined, deposit_source: 'cash' }}
      onClose={onClose}
      onSubmit={(v) => api.put(`/studio/inventory/devices/${device.id}`, v)}
    >
      <OwnershipFields services={services} held={device.deposit} />
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </InvDrawer>
  )
}

// held = আগে থেকে হিসাবে ওঠা জামানত (আর বদলানো যায় না); askSource = টাকা এখন নেওয়া হলো নাকি আগে থেকে জমা
function OwnershipFields({ services, held = 0, askSource = true }) {
  const { t } = useTranslation()
  const form = Form.useFormInstance()
  const ownership = Form.useWatch('ownership', form)
  const deposit = Form.useWatch('deposit', form)
  return (
    <>
      <Form.Item name="ownership" label={t('inv.deviceOwnership')}>
        <Radio.Group optionType="button" options={['free', 'rent'].map((value) => ({ value, label: t(`inv.ownerships.${value}`) }))} />
      </Form.Item>
      {ownership === 'rent' && (
        <Form.Item name="monthly_rent" label={t('inv.monthlyRent')} rules={[{ required: true }]} extra={t('inv.rentHelp')}>
          <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
        </Form.Item>
      )}
      {held > 0 ? (
        <Form.Item label={t('inv.deposit')} extra={t('inv.depositLocked')}>
          <Typography.Text strong>{money(held)}</Typography.Text>
        </Form.Item>
      ) : (
        <Form.Item name="deposit" label={t('inv.deposit')}>
          <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
        </Form.Item>
      )}
      {!held && askSource && deposit > 0 && (
        <Form.Item name="deposit_source" label={t('inv.depositSource')} extra={t('inv.depositSourceHelp')}>
          <Radio.Group optionType="button" options={['cash', 'old'].map((value) => ({ value, label: t(`inv.depositSources.${value}`) }))} />
        </Form.Item>
      )}
      <ServiceField services={services} />
    </>
  )
}

// আগে থেকে কাস্টমারের কাছে থাকা ডিভাইস (স্টক থেকে নয়) লিখে রাখা
export function RecordDeviceDrawer({ customer, onClose }) {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  return (
    <InvDrawer
      title={t('inv.recordDevice')}
      initialValues={{ ownership: 'free', customer_service_id: customer.services?.length === 1 ? customer.services[0].id : undefined }}
      onClose={onClose}
      onSubmit={(v) => api.post(`/studio/customers/${customer.id}/devices`, v)}
    >
      <p style={{ marginTop: 0 }}>{t('inv.recordHelp')}</p>
      <Form.Item name="product_id" label={t('inv.product')} rules={[{ required: true }]}>
        <Select
          showSearch={{ optionFilterProp: 'label' }}
          options={(options?.products ?? []).filter((p) => p.track_serial).map((p) => ({ value: p.id, label: p.name }))}
        />
      </Form.Item>
      <Space.Compact block>
        <Form.Item name="serial" label={t('inv.serial')} rules={[{ required: true }]} style={{ width: '55%' }}>
          <Input maxLength={100} />
        </Form.Item>
        <Form.Item name="mac" label={term('MAC')} style={{ width: '45%' }}>
          <Input maxLength={20} placeholder="AA:BB:CC:DD:EE:FF" />
        </Form.Item>
      </Space.Compact>
      <OwnershipFields services={customer.services ?? []} askSource={false} />
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </InvDrawer>
  )
}

// ফেরত, হারানো, বদলানো — সব ডিভাইসের তালিকা ও প্রোফাইলের ট্যাবে
export function DeviceActions({ device, services }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [action, setAction] = useState(null)
  if (!can('inventory.manage') || device.ownership === 'sold') return null
  if (device.status !== 'installed') {
    if (!depositHeld(device)) return null
    return (
      <>
        <Button type="text" icon={<DollarOutlined />} onClick={() => setAction('deposit')}>
          {t('inv.settleDeposit')}
        </Button>
        {action === 'deposit' && <DepositDrawer device={device} onClose={() => setAction(null)} />}
      </>
    )
  }
  return (
    <>
      <Space size={0}>
        <Button type="text" icon={<RollbackOutlined />} onClick={() => setAction('return')}>
          {t('inv.return')}
        </Button>
        <Dropdown
          trigger={['click']}
          menu={{
            items: [
              { key: 'edit', icon: <EditOutlined />, label: t('common.edit'), onClick: () => setAction('edit') },
              { key: 'lost', icon: <WarningOutlined />, danger: true, label: t('inv.markLost'), onClick: () => setAction('lost') },
            ],
          }}
        >
          <Button type="text" icon={<MoreOutlined />} aria-label={t('common.actions')} />
        </Dropdown>
      </Space>
      {action === 'return' && <ReturnDrawer device={device} onClose={() => setAction(null)} />}
      {action === 'edit' && <EditDrawer device={device} services={services} onClose={() => setAction(null)} />}
      {action === 'lost' && (
        <InvDrawer
          title={t('inv.markLost')}
          submitText={t('inv.markLost')}
          initialValues={{ keep_deposit: true }}
          onClose={() => setAction(null)}
          onSubmit={(v) => api.post(`/studio/inventory/devices/${device.id}/lost`, v)}
        >
          <p>{t('inv.lostHelp')}</p>
          <Form.Item name="note" label={t('inv.reason')} rules={[{ required: true }]}>
            <Input.TextArea rows={2} maxLength={500} />
          </Form.Item>
          {depositHeld(device) && (
            <Form.Item name="keep_deposit" valuePropName="checked" extra={t('inv.keepDepositHelp')}>
              <Checkbox>{t('inv.keepDeposit', { amount: money(device.deposit) })}</Checkbox>
            </Form.Item>
          )}
        </InvDrawer>
      )}
    </>
  )
}

// জামানতের ঘর: কত, আর শেষ হয়ে গেলে কীভাবে
export function DepositCell({ device }) {
  const { t } = useTranslation()
  if (!device.deposit) return '—'
  return (
    <>
      {money(device.deposit)}
      {device.deposit_refunded && <div style={{ fontSize: 12, color: '#607D8B' }}>{t(device.refund_to ? `inv.refundDone.${device.refund_to}` : 'inv.refunded')}</div>}
    </>
  )
}

export function DeviceStatus({ device }) {
  const { t } = useTranslation()
  return <Tag color={DEVICE_COLORS[device.status]}>{t(`inv.deviceStatus.${device.status}`)}</Tag>
}

// Studio → ইনভেন্টরি → কাস্টমারের ডিভাইস: কার কাছে কোন ONU/রাউটার, ভাড়া, জামানত; বন্ধ কাস্টমারের কাছে ফেরত বাকি
export default function Devices() {
  const { t } = useTranslation()
  const { data: options } = useInventoryOptions()
  const [filters, setFilters, view] = useFilters('devices', { status: 'installed' })
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  return (
    <>
      <PageHeader title={t('menu.invDevices')} />
      <DataTable
        url="/studio/inventory/devices"
        queryKey={['studio', 'inventory-devices']}
        filters={filters}
        view={view}
        columns={[
          { title: t('menu.customers'), dataIndex: 'customer', render: (c) => <><CustomerCell customer={c} />{c?.status === 'left' && <Tag color="red">{t('status.left')}</Tag>}</> },
          { title: t('inv.device'), key: 'device', render: (_, d) => <DeviceCell device={d} /> },
          { title: t('inv.terms'), key: 'own', render: (_, d) => <OwnershipTag device={d} /> },
          { title: t('inv.deposit'), key: 'deposit', align: 'right', render: (_, d) => <DepositCell device={d} /> },
          { title: t('common.status'), key: 'status', render: (_, d) => <DeviceStatus device={d} /> },
          { title: t('inv.installedAt'), dataIndex: 'installed_at', render: (v, d) => <><DateText value={v} withTime={false} />{d.installed_by && <div style={{ fontSize: 12, color: '#607D8B' }}>{d.installed_by}</div>}</> },
          { title: '', key: 'a', align: 'right', render: (_, d) => <DeviceActions device={d} /> },
        ]}
        toolbar={
          <>
            <Input.Search allowClear placeholder={t('inv.searchDevice')} style={{ width: 240 }} defaultValue={filters.search} onSearch={(v) => set({ search: v.trim() })} />
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 150 }}
              value={filters.status}
              onChange={(status) => set({ status })}
              options={['installed', 'returned', 'lost'].map((value) => ({ value, label: t(`inv.deviceStatus.${value}`) }))}
            />
            <Select
              allowClear
              placeholder={t('inv.terms')}
              style={{ width: 150 }}
              value={filters.ownership}
              onChange={(ownership) => set({ ownership })}
              options={['free', 'rent', 'sold'].map((value) => ({ value, label: t(`inv.ownerships.${value}`) }))}
            />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('inv.product')}
              style={{ width: 190 }}
              value={filters.product_id}
              onChange={(product_id) => set({ product_id })}
              options={(options?.products ?? []).filter((p) => p.track_serial).map((p) => ({ value: p.id, label: p.name }))}
            />
            <Space>
              <Switch size="small" onChange={(left) => set({ left: left ? 1 : undefined })} />
              {t('inv.leftOnly')}
            </Space>
          </>
        }
      />
    </>
  )
}
