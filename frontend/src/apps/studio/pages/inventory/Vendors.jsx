import { useState } from 'react'
import { Alert, Button, Card, Dropdown, Form, Input, InputNumber, Modal, Select, Space, Switch, Table, Typography } from 'antd'
import { BookOutlined, CalendarOutlined, DollarOutlined, EditOutlined, FileAddOutlined, MoreOutlined, PlusOutlined } from '@ant-design/icons'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import MoneyAccountField from '@/components/MoneyAccountField'
import StatusTag from '@/components/StatusTag'
import { money } from '@/utils/money'
import ReasonDrawer from '../billing/ReasonDrawer'
import { InvDrawer } from './shared'
import { PAY_METHODS } from './utils'

const VENDOR_TYPES = ['equipment', 'bandwidth', 'service', 'other']

// base = '/studio/inventory' বা '/studio/accounts' (একই কাজ, আলাদা অনুমতি)
export function PayDrawer({ vendor, order, base = '/studio/inventory', onClose }) {
  const { t } = useTranslation()
  return (
    <InvDrawer
      title={t('inv.payVendor', { name: vendor.name })}
      initialValues={{ date: dayjs().format('YYYY-MM-DD'), method: 'cash', amount: order ? Math.max(0, order.received_total - order.paid) || undefined : vendor.balance > 0 ? vendor.balance : undefined }}
      onClose={onClose}
      submitText={t('inv.paySubmit')}
      onSubmit={(v) => api.post(`${base}/vendors/${vendor.id}/payments`, { ...v, purchase_order_id: order?.id })}
    >
      <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('inv.vendorBalance', { amount: money(vendor.balance) })} />
      <Form.Item name="amount" label={t('bill.amount')} rules={[{ required: true }]}>
        <InputNumber min={1} prefix="৳" style={{ width: '100%' }} />
      </Form.Item>
      <Space.Compact block>
        <Form.Item name="method" label={t('bill.method')} style={{ width: '50%' }}>
          <Select options={PAY_METHODS.map((m) => ({ value: m, label: t(`inv.methods.${m}`) }))} />
        </Form.Item>
        <MoneyAccountField label={t('acc.fromAccount')} style={{ width: '50%' }} />
      </Space.Compact>
      <DateField name="date" label={t('inv.date')} rules={[{ required: true }]} allowClear={false} disabledDate={(d) => d.isAfter(dayjs(), 'day')} />
      <Form.Item name="reference" label={t('inv.reference')}>
        <Input maxLength={100} placeholder={t('inv.referenceHint')} />
      </Form.Item>
      <Form.Item name="note" label={t('inv.note')}>
        <Input.TextArea rows={2} maxLength={500} />
      </Form.Item>
    </InvDrawer>
  )
}

function VendorDrawer({ vendor, base, defaultType, onClose }) {
  const { t } = useTranslation()
  const editing = !!vendor?.id
  return (
    <InvDrawer
      title={editing ? t('inv.editVendor') : t('inv.newVendor')}
      initialValues={editing ? vendor : { type: defaultType, opening_balance: 0 }}
      onClose={onClose}
      onSubmit={(v) => (editing ? api.put(`${base}/vendors/${vendor.id}`, v) : api.post(`${base}/vendors`, v))}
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

function LedgerModal({ vendor, base, cancellable, onClose }) {
  const { t } = useTranslation()
  const [cancelling, setCancelling] = useState(null)
  const isPayment = cancelling?.type === 'payment'
  return (
    <Modal open width={900} title={t('inv.ledgerTitle', { name: vendor.name })} footer={null} onCancel={onClose}>
      <DataTable
        url={`${base}/vendors/${vendor.id}/ledger`}
        queryKey={['studio', 'vendor-ledger', vendor.id]}
        summaryFor={(meta) => <Typography.Text strong>{t('inv.vendorBalance', { amount: money(meta.vendor?.balance) })}</Typography.Text>}
        columns={[
          { title: t('inv.date'), dataIndex: 'date', render: (v) => <DateText value={v} withTime={false} /> },
          { title: t('common.type'), dataIndex: 'type', render: (v) => t(`inv.ledgerTypes.${v}`, v) },
          { title: t('inv.note'), dataIndex: 'note', render: (v) => v || '—' },
          { title: t('inv.debit'), dataIndex: 'debit', align: 'right', render: (v) => (v ? money(v) : '') },
          { title: t('inv.credit'), dataIndex: 'credit', align: 'right', render: (v) => (v ? money(v) : '') },
          { title: t('inv.balance'), dataIndex: 'balance_after', align: 'right', render: (v) => money(v) },
          cancellable && {
            title: '',
            key: 'a',
            align: 'right',
            render: (_, r) =>
              r.can_cancel && (
                <Button size="small" type="text" danger onClick={() => setCancelling(r)}>
                  {t('acc.cancelRow')}
                </Button>
              ),
          },
        ].filter(Boolean)}
      />
      {cancelling && (
        <ReasonDrawer
          title={t(isPayment ? 'acc.voidVendorPayment' : 'acc.cancelBill')}
          help={t(isPayment ? 'acc.voidVendorPaymentHelp' : 'acc.cancelBillHelp', { amount: money(cancelling.debit || cancelling.credit) })}
          request={(v) => api.post(isPayment ? `${base}/vendor-payments/${cancelling.ref_id}/void` : `${base}/vendor-bills/${cancelling.ref_id}/cancel`, v)}
          onClose={() => setCancelling(null)}
        />
      )}
    </Modal>
  )
}

/**
 * সাপ্লায়ার/ভেন্ডরের তালিকা, পাওনা, লেজার ও পেমেন্ট।
 * ইনভেন্টরি → পারচেজ এ সাধারণ রূপ; অ্যাকাউন্টস → ভেন্ডর এ billing দিলে বিল লেখা, মাসিক বিল আর ভুল লেনদেন বাতিলও থাকে।
 * billing = { onBill(vendor), onMonthly(vendor) }
 */
export function VendorsTab({ base = '/studio/inventory', perm = 'inventory.manage', defaultType = 'equipment', billing }) {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [search, setSearch] = useState('')
  const [action, setAction] = useState(null)
  const { data, isFetching } = useQuery({
    queryKey: ['studio', 'inventory-vendors', base, search],
    queryFn: async () => (await api.get(`${base}/vendors`, { params: { filter: { search } } })).data.data,
  })
  const manage = can(perm)
  const totalDue = (data ?? []).reduce((sum, v) => sum + Math.max(0, v.balance), 0)
  return (
    <Card styles={{ body: { padding: 16 } }}>
      <div style={{ display: 'flex', gap: 8, marginBottom: 16, flexWrap: 'wrap', alignItems: 'center' }}>
        <Input.Search allowClear placeholder={t('inv.searchVendor')} style={{ width: 240 }} onSearch={(v) => setSearch(v.trim())} />
        {billing && (
          <span>
            {t('acc.payable')}: <strong>{money(totalDue)}</strong>
          </span>
        )}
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
          billing
            ? { title: t('acc.monthlyBill'), dataIndex: 'monthly_bill', align: 'right', render: (v) => (v > 0 ? money(v) : '—') }
            : { title: t('inv.orders'), dataIndex: 'orders_count', align: 'right' },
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
                {manage && billing && (
                  <Button type="text" icon={<FileAddOutlined />} onClick={() => billing.onBill(r)}>
                    {t('acc.writeBill')}
                  </Button>
                )}
                {manage && (
                  <Button type="text" icon={<DollarOutlined />} onClick={() => setAction({ type: 'pay', vendor: r })}>
                    {t('inv.pay')}
                  </Button>
                )}
                {manage && !billing && <Button type="text" icon={<EditOutlined />} aria-label={t('common.edit')} onClick={() => setAction({ type: 'edit', vendor: r })} />}
                {manage && billing && (
                  <Dropdown
                    trigger={['click']}
                    menu={{
                      items: [
                        { key: 'monthly', icon: <CalendarOutlined />, label: t('acc.setMonthly'), onClick: () => billing.onMonthly(r) },
                        { key: 'edit', icon: <EditOutlined />, label: t('common.edit'), onClick: () => setAction({ type: 'edit', vendor: r }) },
                      ],
                    }}
                  >
                    <Button type="text" icon={<MoreOutlined />} aria-label={t('common.actions')} />
                  </Dropdown>
                )}
              </Space>
            ),
          },
        ]}
      />
      {action?.type === 'edit' && <VendorDrawer vendor={action.vendor} base={base} defaultType={defaultType} onClose={() => setAction(null)} />}
      {action?.type === 'pay' && <PayDrawer vendor={action.vendor} base={base} onClose={() => setAction(null)} />}
      {action?.type === 'ledger' && <LedgerModal vendor={action.vendor} base={base} cancellable={manage && !!billing} onClose={() => setAction(null)} />}
    </Card>
  )
}
