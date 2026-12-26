import { useState } from 'react'
import { useSearchParams } from 'react-router-dom'
import { Badge, Button, Card, DatePicker, Descriptions, Input, Result, Select, Space, Tabs, Typography } from 'antd'
import { BookOutlined, CheckOutlined, CloseOutlined, DollarOutlined } from '@ant-design/icons'
import { useQuery } from '@tanstack/react-query'
import { useTranslation } from 'react-i18next'
import api, { apiErrorMessage } from '@/api/client'
import { useAuth } from '@/auth/AuthContext'
import DataTable from '@/components/DataTable'
import DateText from '@/components/DateText'
import MoneyAccountField from '@/components/MoneyAccountField'
import PageHeader from '@/components/PageHeader'
import StatusTag from '@/components/StatusTag'
import ListTable from '@/components/table/ListTable'
import { useFilters } from '@/hooks/useFilters'
import { money } from '@/utils/money'
import { rangeOf } from '@/utils/range'
import { AccDrawer, AmountField, NoteField, Sub } from './shared'
import { DAY, rangePresets, useAccountOptions } from './utils'
import WalletStatement from './WalletStatement'

const settlementLabel = { approved: 'acc.received' }

// স্টাফ অফিসে এসে টাকা দিলে সরাসরি বুঝে নেওয়া
function ReceiveDrawer({ wallet, onClose }) {
  const { t } = useTranslation()
  const { data: options } = useAccountOptions()
  return (
    <AccDrawer
      title={t('acc.receiveFrom', { name: wallet.name })}
      submitText={t('acc.receiveSubmit')}
      initialValues={{ amount: wallet.balance - wallet.pending > 0 ? Math.round((wallet.balance - wallet.pending) * 100) / 100 : undefined }}
      onClose={onClose}
      onSubmit={(v) => api.post(`/studio/accounts/wallets/${wallet.id}/receive`, v)}
    >
      <Descriptions
        size="small"
        column={1}
        style={{ marginBottom: 16 }}
        items={[
          { key: 'b', label: t('acc.inHand'), children: <strong>{money(wallet.balance)}</strong> },
          wallet.pending > 0 && { key: 'p', label: t('acc.waitingSettlement'), children: money(wallet.pending) },
        ].filter(Boolean)}
      />
      <AmountField label={t('acc.receivedAmount')} large />
      <MoneyAccountField required accounts={options?.money} label={t('acc.toAccount')} />
      <NoteField />
    </AccDrawer>
  )
}

// স্টাফ অ্যাপ থেকে আসা জমা: টাকা গুনে গ্রহণ। গুনে কম-বেশি হলে অঙ্ক ঠিক করা যায়
function ApproveDrawer({ settlement: s, onClose }) {
  const { t } = useTranslation()
  const { data: options } = useAccountOptions()
  return (
    <AccDrawer
      title={t('acc.receiveFrom', { name: s.user?.name })}
      submitText={t('acc.receiveSubmit')}
      initialValues={{ amount: s.amount }}
      onClose={onClose}
      onSubmit={(v) => api.post(`/studio/accounts/settlements/${s.id}/approve`, v)}
    >
      <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
        {t('acc.approveHelp')}
      </Typography.Paragraph>
      <Descriptions
        size="small"
        column={1}
        style={{ marginBottom: 16 }}
        items={[
          { key: 'n', label: t('acc.settlementNo'), children: s.settlement_no },
          { key: 'a', label: t('acc.claimedAmount'), children: <strong>{money(s.amount)}</strong> },
          s.note && { key: 'nt', label: t('inv.note'), children: s.note },
        ].filter(Boolean)}
      />
      <AmountField label={t('acc.receivedAmount')} large />
      <MoneyAccountField required accounts={options?.money} label={t('acc.toAccount')} />
      <NoteField />
    </AccDrawer>
  )
}

function RejectDrawer({ settlement: s, onClose }) {
  const { t } = useTranslation()
  return (
    <AccDrawer title={t('acc.rejectSettlement')} onClose={onClose} onSubmit={(v) => api.post(`/studio/accounts/settlements/${s.id}/reject`, v)}>
      <Typography.Paragraph>{t('acc.rejectHelp', { name: s.user?.name, amount: money(s.amount) })}</Typography.Paragraph>
      <NoteField label={t('approval.rejectReason')} required />
    </AccDrawer>
  )
}

function WalletsTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [search, setSearch] = useState('')
  const [action, setAction] = useState(null) // { type, wallet }
  const { data, error, isFetching } = useQuery({ queryKey: ['studio', 'wallets'], queryFn: async () => (await api.get('/studio/accounts/wallets')).data })
  const rows = (data?.data ?? []).filter((w) => !search || `${w.name} ${w.mobile ?? ''}`.toLowerCase().includes(search.toLowerCase()))
  const close = () => setAction(null)

  if (error) return <Result status="warning" title={apiErrorMessage(error)} />
  return (
    <Card styles={{ body: { padding: 16 } }}>
      <Typography.Paragraph type="secondary" style={{ marginTop: 0 }}>
        {t('acc.walletsHelp')}
      </Typography.Paragraph>
      <div style={{ display: 'flex', flexWrap: 'wrap', gap: 16, alignItems: 'center', marginBottom: 16 }}>
        <Input.Search allowClear placeholder={t('acc.searchStaff')} style={{ width: 220 }} onSearch={(v) => setSearch(v.trim())} />
        <span>
          {t('acc.totalInHand')}: <strong>{money(data?.meta.total)}</strong>
        </span>
        {data?.meta.pending > 0 && (
          <span>
            {t('acc.waitingSettlement')}: <strong>{money(data.meta.pending)}</strong>
          </span>
        )}
      </div>
      <ListTable
        title={t('acc.whoHasHow')}
        name="wallets"
        rowKey="id"
        size="middle"
        loading={isFetching}
        dataSource={rows}
        pagination={{ pageSize: 50, hideOnSinglePage: true }}
        scroll={{ x: 'max-content' }}
        columns={[
          { title: t('common.name'), dataIndex: 'name', render: (v, w) => <><strong>{v}</strong><Sub>{[w.mobile, w.role && t(`roles.${w.role}`, w.role)].filter(Boolean).join(' · ')}</Sub></> },
          { title: t('profile.branch'), dataIndex: 'branch', render: (v) => v || t('common.allBranches') },
          { title: t('acc.todayTaken'), dataIndex: 'today', align: 'right', render: money },
          {
            title: t('acc.inHand'),
            dataIndex: 'balance',
            align: 'right',
            sorter: (a, b) => a.balance - b.balance,
            render: (v) => <Typography.Text strong type={v < 0 ? 'danger' : undefined}>{money(v)}</Typography.Text>,
          },
          { title: t('acc.waitingSettlement'), dataIndex: 'pending', align: 'right', render: (v) => (v ? money(v) : '—') },
          { title: t('acc.lastSettled'), dataIndex: 'last_settled_at', render: (v) => <DateText value={v} /> },
          {
            title: '',
            key: 'a',
            align: 'right',
            render: (_, wallet) => (
              <Space size={0}>
                {can('accounts.manage') && wallet.balance > 0 && (
                  <Button type="text" icon={<DollarOutlined />} onClick={() => setAction({ type: 'receive', wallet })}>
                    {t('acc.receive')}
                  </Button>
                )}
                <Button type="text" icon={<BookOutlined />} onClick={() => setAction({ type: 'statement', wallet })}>
                  {t('acc.statement')}
                </Button>
              </Space>
            ),
          },
        ]}
      />
      {action?.type === 'receive' && <ReceiveDrawer wallet={action.wallet} onClose={close} />}
      {action?.type === 'statement' && <WalletStatement url={`/studio/accounts/wallets/${action.wallet.id}/statement`} name={action.wallet.name} onClose={close} />}
    </Card>
  )
}

function SettlementsTab() {
  const { t } = useTranslation()
  const { can } = useAuth()
  const [filters, setFilters, view] = useFilters('settlements')
  const [action, setAction] = useState(null) // { type, settlement }
  const set = (changes) => setFilters((f) => ({ ...f, ...changes }))
  const { data: wallets } = useQuery({ queryKey: ['studio', 'wallets'], queryFn: async () => (await api.get('/studio/accounts/wallets')).data })
  const close = () => setAction(null)
  return (
    <>
      <DataTable
        url="/studio/accounts/settlements"
        queryKey={['studio', 'settlements']}
        filters={filters}
        view={view}
        summaryFor={(meta) => (
          <Typography.Text>
            {t('acc.receivedTotal')}: <strong>{money(meta.amount)}</strong>
          </Typography.Text>
        )}
        toolbar={
          <>
            <Select
              allowClear
              placeholder={t('common.status')}
              style={{ width: 160 }}
              value={filters.status}
              onChange={(status) => set({ status })}
              options={['pending', 'approved', 'rejected', 'cancelled'].map((value) => ({ value, label: t(settlementLabel[value] ?? `status.${value}`) }))}
            />
            <Select
              allowClear
              showSearch={{ optionFilterProp: 'label' }}
              placeholder={t('acc.staff')}
              style={{ width: 180 }}
              value={filters.user_id}
              onChange={(user_id) => set({ user_id })}
              options={(wallets?.data ?? []).map((w) => ({ value: w.id, label: w.name }))}
            />
            <DatePicker.RangePicker format="DD-MM-YYYY" presets={rangePresets(t)} value={rangeOf(filters)} onChange={(r) => set({ from: r?.[0]?.format(DAY), to: r?.[1]?.format(DAY) })} />
          </>
        }
        columns={[
          { title: t('acc.settlementNo'), dataIndex: 'settlement_no', render: (v, r) => <><strong>{v}</strong><Sub><DateText value={r.created_at} /></Sub></> },
          { title: t('acc.staff'), dataIndex: ['user', 'name'] },
          { title: t('bill.amount'), dataIndex: 'amount', align: 'right', render: (v) => <strong>{money(v)}</strong> },
          { title: t('acc.toAccount'), dataIndex: 'money', render: (v) => v || '—' },
          { title: t('inv.note'), key: 'note', render: (_, r) => <>{r.note || '—'}<Sub>{r.decision_note}</Sub></> },
          {
            title: t('common.status'),
            dataIndex: 'status',
            render: (v, r) => (
              <>
                <StatusTag status={v} label={settlementLabel[v] && t(settlementLabel[v])} />
                {r.decided_by && <Sub>{r.decided_by} · <DateText value={r.decided_at} /></Sub>}
              </>
            ),
          },
          {
            title: '',
            key: 'a',
            align: 'right',
            render: (_, settlement) =>
              can('accounts.manage') &&
              settlement.status === 'pending' && (
                <Space>
                  <Button size="small" type="primary" icon={<CheckOutlined />} onClick={() => setAction({ type: 'approve', settlement })}>
                    {t('acc.receive')}
                  </Button>
                  <Button size="small" danger icon={<CloseOutlined />} onClick={() => setAction({ type: 'reject', settlement })}>
                    {t('acc.reject')}
                  </Button>
                </Space>
              ),
          },
        ]}
      />
      {action?.type === 'approve' && <ApproveDrawer settlement={action.settlement} onClose={close} />}
      {action?.type === 'reject' && <RejectDrawer settlement={action.settlement} onClose={close} />}
    </>
  )
}

// Studio → অ্যাকাউন্টস → স্টাফের হাতের টাকা: কার হাতে কত নগদ, অফিসে জমা বুঝে নেওয়া
export default function Wallets() {
  const { t } = useTranslation()
  const [params, setParams] = useSearchParams()
  const { data } = useQuery({ queryKey: ['studio', 'account-summary'], queryFn: async () => (await api.get('/studio/accounts/summary')).data.data })
  return (
    <>
      <PageHeader title={t('menu.wallets')} />
      <Tabs
        activeKey={params.get('tab') || 'wallets'}
        onChange={(key) => setParams(key === 'wallets' ? {} : { tab: key }, { replace: true })}
        destroyOnHidden
        items={[
          { key: 'wallets', label: t('acc.whoHasHow'), children: <WalletsTab /> },
          {
            key: 'settlements',
            label: (
              <Space size={6}>
                {t('acc.settlements')}
                <Badge count={data?.pending_settlements} size="small" />
              </Space>
            ),
            children: <SettlementsTab />,
          },
        ]}
      />
    </>
  )
}
