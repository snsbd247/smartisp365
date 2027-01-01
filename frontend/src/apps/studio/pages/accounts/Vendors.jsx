import { useState } from 'react'
import { Alert, Button, Col, DatePicker, Form, Input, InputNumber, Row, Select, Space, Tabs, Tag, Typography } from 'antd'
import dayjs from 'dayjs'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateField from '@/components/DateField'
import DateText from '@/components/DateText'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import { useFilters } from '@/hooks/useFilters'
import { money } from '@/utils/money'
import { rangeOf } from '@/utils/range'
import ReasonDrawer from '../billing/ReasonDrawer'
import { VendorsTab } from '../inventory/Vendors'
import { AccDrawer, AmountField, NoteField, Sub } from './shared'
import { accountGroups, DAY, noFuture, rangePresets, today, useAccountOptions } from './utils'

const BASE = '/studio/accounts'
const monthText = (m) => (m ? dayjs(`${m}-01`).format('MM-YYYY') : null)

function CategoryField({ name, ...item }) {
  const { t } = useTranslation()
  const { data } = useAccountOptions()
  return (
    <Form.Item name={name} label={t('acc.category')} {...item}>
      <Select allowClear showSearch={{ optionFilterProp: 'label' }} placeholder={t('acc.bandwidthDefault')} options={accountGroups(data?.accounts, t, { types: ['expense', 'asset'] })} />
    </Form.Item>
  )
}

// মাল ছাড়া বিল: Upstream ব্যান্ডউইথ, ভাড়া, সার্ভিস
function BillDrawer({ vendor, onClose }) {
  const { t } = useTranslation()
  return (
    <AccDrawer
      title={t('acc.billFrom', { name: vendor.name })}
      initialValues={{ date: today(), month: dayjs().format('YYYY-MM'), amount: vendor.monthly_bill || undefined, account_id: vendor.monthly_account_id ?? undefined }}
      onClose={onClose}
      onSubmit={(v) => api.post(`${BASE}/vendors/${vendor.id}/bills`, v)}
    >
      <Alert type="info" showIcon style={{ marginBottom: 16 }} title={t('inv.vendorBalance', { amount: money(vendor.balance) })} />
      <AmountField large />
      <CategoryField name="account_id" />
      <Row gutter={12}>
        <Col span={12}>
          <DateField name="date" label={t('acc.billDate')} allowClear={false} disabledDate={noFuture} rules={[{ required: true, message: t('login.required') }]} />
        </Col>
        <Col span={12}>
          <Form.Item
            name="month"
            label={t('acc.forMonth')}
            getValueProps={(value) => ({ value: value ? dayjs(`${value}-01`) : null })}
            normalize={(value) => value?.format('YYYY-MM') ?? null}
          >
            <DatePicker picker="month" format="MM-YYYY" style={{ width: '100%' }} />
          </Form.Item>
        </Col>
      </Row>
      <Row gutter={12}>
        <Col span={12}>
          <Form.Item name="bill_no" label={t('acc.vendorBillNo')}>
            <Input maxLength={50} />
          </Form.Item>
        </Col>
        <Col span={12}>
          <Form.Item name="supplier_challan_no" label={t('acc.supplierChallan')}>
            <Input maxLength={40} />
          </Form.Item>
        </Col>
      </Row>
      <Form.Item name="vat_amount" label={t('acc.vatAmount')} extra={t('acc.vatAmountHelp')}>
        <InputNumber min={0} prefix="৳" style={{ width: '100%' }} />
      </Form.Item>
      <NoteField />
    </AccDrawer>
  )
}

function MonthlyDrawer({ vendor, onClose }) {
  const { t } = useTranslation()
  return (
    <AccDrawer
      title={t('acc.monthlyFrom', { name: vendor.name })}
      initialValues={{ monthly_bill: vendor.monthly_bill, monthly_account_id: vendor.monthly_account_id ?? undefined }}
      onClose={onClose}
      onSubmit={(v) => api.put(`${BASE}/vendors/${vendor.id}/monthly`, { ...v, monthly_bill: v.monthly_bill ?? 0 })}
    >
      <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
        {t('acc.monthlyHelp')}
      </Typography.Paragraph>
      <Form.Item name="monthly_bill" label={t('acc.monthlyBill')} extra={t('acc.monthlyZero')}>
        <InputNumber min={0} precision={2} prefix="৳" style={{ width: '100%' }} />
      </Form.Item>
      <CategoryField name="monthly_account_id" />
    </AccDrawer>
  )
}

function BillsTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [filters, setFilters, view] = useFilters('vendor-bills')
  const [cancelling, setCancelling] = useState(null)
  const { data: vendors } = useQuery({ queryKey: ['studio', 'inventory-vendors', BASE, ''], queryFn: async () => (await api.get(`${BASE}/vendors`)).data.data })
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  return (
    <>
      <DataTable
        url={`${BASE}/vendor-bills`}
        queryKey={['studio', 'vendor-bills']}
        filters={filters}
        view={view}
        summaryFor={(meta) => (
          <Typography.Text>
            {t('acc.billTotal')}: <strong>{money(meta.amount)}</strong>
          </Typography.Text>
        )}
        toolbar={
          <>
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('inv.vendor')}
              style={{ width: 200 }}
              value={filters.vendor_id}
              onChange={(vendor_id) => set({ vendor_id })}
              options={(vendors ?? []).map((v) => ({ value: v.id, label: v.name }))}
            />
            <Select allowClear placeholder={t('common.status')} style={{ width: 140 }} value={filters.status} onChange={(status) => set({ status })} options={['active', 'cancelled'].map((value) => ({ value, label: t(`acc.billStatus.${value}`) }))} />
            <DatePicker.RangePicker format="DD-MM-YYYY" presets={rangePresets(t)} value={rangeOf(filters)} onChange={(r) => set({ from: r?.[0]?.format(DAY), to: r?.[1]?.format(DAY) })} />
          </>
        }
        columns={[
          { title: t('acc.billDate'), dataIndex: 'date', render: (v) => <DateText value={v} withTime={false} /> },
          { title: t('inv.vendor'), dataIndex: ['vendor', 'name'], render: (v, r) => <>{v}<Sub>{r.bill_no}</Sub></> },
          { title: t('acc.forMonth'), dataIndex: 'month', render: (v) => monthText(v) ?? '—' },
          { title: t('acc.category'), dataIndex: 'account', render: (v, r) => <>{v}<Sub>{r.note}</Sub></> },
          { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => <strong>{money(v)}</strong> },
          {
            title: t('common.status'),
            dataIndex: 'status',
            render: (v, r) => (
              <>
                <Space size={4}>
                  <StatusTag status={v} label={t(`acc.billStatus.${v}`)} />
                  {r.is_auto && <Tag>{t('acc.auto')}</Tag>}
                </Space>
                <Sub>{r.cancel_reason}</Sub>
              </>
            ),
          },
          { title: t('acc.preparedBy'), dataIndex: 'by', render: (v) => v || '—' },
          {
            title: '',
            key: 'a',
            align: 'right',
            render: (_, r) =>
              can('accounts.manage') &&
              r.status === 'active' && (
                <Button size="small" type="text" danger onClick={() => setCancelling(r)}>
                  {t('acc.cancelRow')}
                </Button>
              ),
          },
        ]}
      />
      {cancelling && (
        <ReasonDrawer
          title={t('acc.cancelBill')}
          help={t('acc.cancelBillHelp', { amount: money(cancelling.amount) })}
          request={(v) => api.post(`${BASE}/vendor-bills/${cancelling.id}/cancel`, v)}
          onClose={() => setCancelling(null)}
        />
      )}
    </>
  )
}

// Studio → অ্যাকাউন্টস → ভেন্ডর ও Upstream বিল
export default function Vendors() {
  const { t } = useTranslation()
  const [action, setAction] = useState(null) // { type, vendor }
  return (
    <>
      <PageHeader title={t('menu.vendors')} />
      <Tabs
        destroyOnHidden
        items={[
          {
            key: 'vendors',
            label: t('inv.vendors'),
            children: (
              <VendorsTab
                base={BASE}
                perm="accounts.manage"
                defaultType="bandwidth"
                billing={{ onBill: (vendor) => setAction({ type: 'bill', vendor }), onMonthly: (vendor) => setAction({ type: 'monthly', vendor }) }}
              />
            ),
          },
          { key: 'bills', label: t('acc.bills'), children: <BillsTab /> },
        ]}
      />
      {action?.type === 'bill' && <BillDrawer vendor={action.vendor} onClose={() => setAction(null)} />}
      {action?.type === 'monthly' && <MonthlyDrawer vendor={action.vendor} onClose={() => setAction(null)} />}
    </>
  )
}
